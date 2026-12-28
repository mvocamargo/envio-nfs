<?php

namespace App\Filament\Resources\Submissions\Tables;

use App\Enums\SituacaoEmail;
use App\Facades\Audit;
use App\Filament\Resources\Companies\Tables\CompaniesTable;
use App\Filament\Resources\Submissions\SubmissionResource;
use App\Jobs\EnviarConfirmacaoDoEnvio;
use App\Models\Submission;
use App\Services\Envios\ExportacaoDeEnvios;
use App\Support\NumeroNota;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubmissionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('company')
                ->withCount('invoices'))
            ->defaultSort('created_at', 'desc')
            // Protocolo e número da NF podem ter hífen, barra e espaços: busca o termo inteiro.
            ->splitSearchTerms(false)
            ->searchPlaceholder('Protocolo ou número da NF')
            ->columns([
                TextColumn::make('protocol')
                    ->label('Protocolo')
                    ->searchable(query: fn (Builder $query, string $search): Builder => self::buscar($query, $search))
                    ->copyable()
                    ->weight('bold'),
                TextColumn::make('reference_month')
                    ->label('Mês de referência')
                    ->formatStateUsing(fn (Submission $record): string => $record->mesReferenciaRotulo())
                    ->sortable(),
                TextColumn::make('company.legal_name')
                    ->label('Empresa')
                    ->description(fn (Submission $record): string => $record->company->cnpjFormatado())
                    ->wrap(),
                TextColumn::make('invoices_count')
                    ->label('NFs')
                    ->numeric()
                    ->alignCenter(),
                TextColumn::make('total_amount')
                    ->label('Total')
                    ->formatStateUsing(fn (Submission $record): string => $record->totalFormatado())
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Enviado em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('situacao_email')
                    ->label('E-mail')
                    ->state(fn (Submission $record): string => SituacaoEmail::doEnvio($record)->value)
                    ->formatStateUsing(fn (string $state): string => SituacaoEmail::from($state)->rotulo())
                    ->badge()
                    ->color(fn (string $state): string => SituacaoEmail::from($state)->cor())
                    ->tooltip(fn (Submission $record): ?string => self::resumoEmail($record)),
                TextColumn::make('deleted_at')
                    ->label('Excluído em')
                    ->dateTime('d/m/Y H:i')
                    ->color('danger')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('reference_month')
                    ->label('Mês de referência')
                    ->options(fn (): array => self::mesesDeReferencia())
                    // whereDate: o cast "date" grava "Y-m-d 00:00:00" em bancos sem tipo DATE (SQLite).
                    ->query(fn (Builder $query, array $data): Builder => blank($data['value'] ?? null)
                        ? $query
                        : $query->whereDate('reference_month', Carbon::parse((string) $data['value'])->toDateString())),
                SelectFilter::make('company_id')
                    ->label('Fornecedor / empresa')
                    ->relationship('company', 'legal_name')
                    ->searchable()
                    ->preload(),
                Filter::make('cnpj')
                    ->schema([
                        TextInput::make('cnpj')->label('CNPJ'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => blank($data['cnpj'] ?? null)
                        ? $query
                        : $query->whereHas('company', fn (Builder $q) => CompaniesTable::buscarCnpj($q, (string) $data['cnpj'])))
                    ->indicateUsing(fn (array $data): ?string => blank($data['cnpj'] ?? null) ? null : 'CNPJ: '.$data['cnpj']),
                Filter::make('enviado_em')
                    ->label('Período de envio')
                    ->schema([
                        DatePicker::make('de')->label('Enviado de'),
                        DatePicker::make('ate')->label('Enviado até'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['de'] ?? null, fn (Builder $q, string $de) => $q->where('created_at', '>=', Carbon::parse($de)->startOfDay()))
                        ->when($data['ate'] ?? null, fn (Builder $q, string $ate) => $q->where('created_at', '<=', Carbon::parse($ate)->endOfDay())))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        filled($data['de'] ?? null) ? Indicator::make('Enviado de '.Carbon::parse($data['de'])->format('d/m/Y')) : null,
                        filled($data['ate'] ?? null) ? Indicator::make('Enviado até '.Carbon::parse($data['ate'])->format('d/m/Y')) : null,
                    ]))),
                SelectFilter::make('situacao_email')
                    ->label('Situação do e-mail')
                    ->options(SituacaoEmail::opcoes())
                    ->query(fn (Builder $query, array $data): Builder => ($situacao = SituacaoEmail::tryFrom((string) ($data['value'] ?? ''))) === null
                        ? $query
                        : $situacao->filtrar($query)),
                TrashedFilter::make()
                    ->label('Envios excluídos'),
            ])
            ->headerActions([
                self::exportar(),
            ])
            ->recordActions([
                ViewAction::make(),
                self::reenviarEmail(),
                self::excluir(),
                self::restaurar(),
            ])
            ->toolbarActions([]);
    }

    /**
     * Busca por protocolo ou pelo número de qualquer NF do envio. O número é
     * comparado normalizado (maiúsculas, sem espaços), como a T3 grava.
     *
     * @param  Builder<Submission>  $query
     * @return Builder<Submission>
     */
    public static function buscar(Builder $query, string $search): Builder
    {
        $termo = trim($search);
        if ($termo === '') {
            return $query;
        }

        $numero = NumeroNota::normalizar($termo);

        // % e _ digitados valem como texto, não como curinga do LIKE.
        $protocolo = self::semCuringa(mb_strtoupper($termo));
        $numero = self::semCuringa($numero);

        return $query->where(fn (Builder $q) => $q
            ->whereRaw("protocol LIKE ? ESCAPE '!'", ['%'.$protocolo.'%'])
            ->orWhereHas('invoices', fn (Builder $nf) => $nf->whereRaw("number_normalized LIKE ? ESCAPE '!'", ['%'.$numero.'%'])));
    }

    private static function semCuringa(string $termo): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $termo);
    }

    /**
     * Meses que têm envio, do mais recente para o mais antigo.
     *
     * @return array<string, string>
     */
    public static function mesesDeReferencia(): array
    {
        return Submission::query()
            ->withTrashed()
            ->select('reference_month')
            ->distinct()
            ->orderByDesc('reference_month')
            ->pluck('reference_month')
            ->mapWithKeys(fn (Carbon $mes): array => [
                $mes->toDateString() => $mes->locale('pt_BR')->translatedFormat('F/Y'),
            ])
            ->all();
    }

    /**
     * Exporta a lista filtrada (filtros, busca e "excluídos"), uma linha por NF.
     */
    public static function exportar(): Action
    {
        return Action::make('exportar')
            ->label('Exportar')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->modalHeading('Exportar envios')
            ->modalDescription('Uma linha por NF, com os filtros e a busca aplicados na lista. O arquivo fica disponível por 24 horas.')
            ->modalSubmitActionLabel('Exportar')
            ->schema([
                Radio::make('formato')
                    ->label('Formato')
                    ->options(['csv' => 'CSV (separado por ponto e vírgula)', 'xlsx' => 'Excel (XLSX)'])
                    ->default('csv')
                    ->required(),
            ])
            ->action(function (array $data, HasTable $livewire, ExportacaoDeEnvios $exportacao): ?StreamedResponse {
                /** @var Builder<Submission>|null $consulta */
                $consulta = $livewire->getFilteredTableQuery();
                if ($consulta === null) {
                    return null;
                }

                $arquivo = $exportacao->gerar($consulta, (string) $data['formato']);

                Audit::log('submission.exported', null, [
                    'formato' => $arquivo->formato,
                    'envios' => $arquivo->envios,
                    'notas' => $arquivo->notas,
                    'arquivo' => $arquivo->path,
                    'filtros' => self::filtrosAtivos($livewire),
                    'busca' => property_exists($livewire, 'tableSearch') ? $livewire->tableSearch : null,
                ], self::admin());

                if ($arquivo->notas === 0) {
                    Notification::make()->title('Nenhuma NF nos filtros atuais. O arquivo saiu só com o cabeçalho.')->warning()->send();
                }

                return Storage::disk($arquivo->disco)->download($arquivo->path, $arquivo->nome);
            });
    }

    /**
     * Reenvia o e-mail de confirmação pelo job da T4 (`reenvio: true`), o
     * mesmo caminho do envio original. Pede confirmação, é auditado com o
     * admin como ator e não existe para envio excluído.
     */
    public static function reenviarEmail(): Action
    {
        return Action::make('reenviarEmail')
            ->label('Reenviar e-mail')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Reenviar e-mail de confirmação')
            ->modalDescription(fn (Submission $record): string => 'O e-mail de confirmação do envio '.$record->protocol.' vai de novo para o fornecedor que fez o envio, mesmo que já tenha saído antes.')
            ->modalSubmitActionLabel('Reenviar')
            ->visible(fn (Submission $record): bool => SubmissionResource::podeReenviarEmail($record))
            ->action(function (Submission $record): void {
                // Relê o envio: ele pode ter sido excluído depois que a página abriu.
                $record->refresh();
                abort_unless(SubmissionResource::podeReenviarEmail($record), 403);

                // Antes do dispatch: numa fila `sync` o job roda na hora e muda a situação.
                $antes = [
                    'protocol' => $record->protocol,
                    'situacao_anterior' => SituacaoEmail::doEnvio($record)->value,
                    'tentativas_anteriores' => $record->email_attempts,
                ];

                Bus::dispatch(new EnviarConfirmacaoDoEnvio($record, reenvio: true));

                Audit::log('submission.email_resent', $record, $antes, self::admin());

                Notification::make()
                    ->title('E-mail de confirmação na fila para reenvio.')
                    ->success()
                    ->send();
            });
    }

    /**
     * Detalhe da situação do e-mail para o tooltip da coluna.
     */
    public static function resumoEmail(Submission $envio): ?string
    {
        $partes = [];
        if ($envio->email_sent_at !== null) {
            $partes[] = 'Enviado em '.$envio->email_sent_at->timezone(config('app.timezone'))->format('d/m/Y H:i');
        }
        if ($envio->email_failed_at !== null) {
            $partes[] = 'Falhou em '.$envio->email_failed_at->timezone(config('app.timezone'))->format('d/m/Y H:i');
        }
        if ($envio->email_attempts > 0) {
            $partes[] = $envio->email_attempts.' '.($envio->email_attempts === 1 ? 'tentativa' : 'tentativas');
        }

        return $partes === [] ? null : implode(' · ', $partes);
    }

    public static function excluir(): DeleteAction
    {
        return DeleteAction::make()
            ->label('Excluir')
            ->modalDescription('O envio sai das listas do painel e do fornecedor, mas o registro, as NFs e os PDFs continuam guardados. Dá para restaurar depois.')
            ->schema([
                Textarea::make('motivo')
                    ->label('Motivo')
                    ->required()
                    ->maxLength(500),
            ])
            ->using(function (Submission $record, array $data): bool {
                $record->delete();

                Audit::log('submission.deleted', $record, [
                    'protocol' => $record->protocol,
                    'motivo' => (string) $data['motivo'],
                ], self::admin());

                return true;
            });
    }

    public static function restaurar(): RestoreAction
    {
        return RestoreAction::make()
            ->using(function (Submission $record): bool {
                $record->restore();

                Audit::log('submission.restored', $record, [
                    'protocol' => $record->protocol,
                ], self::admin());

                return true;
            });
    }

    public static function admin(): ?Model
    {
        $admin = Filament::auth()->user();

        return $admin instanceof Model ? $admin : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function filtrosAtivos(HasTable $livewire): array
    {
        $filtros = property_exists($livewire, 'tableFilters') && is_array($livewire->tableFilters) ? $livewire->tableFilters : [];

        $ativos = [];
        foreach ($filtros as $nome => $valores) {
            if (is_array($valores)) {
                $valores = array_filter($valores, fn (mixed $v): bool => filled($v));
            }
            if (filled($valores)) {
                $ativos[(string) $nome] = $valores;
            }
        }

        return $ativos;
    }
}
