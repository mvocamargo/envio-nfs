<?php

namespace App\Filament\Resources\AuditLogs\Tables;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\User;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class AuditLogsTable
{
    /** Valor do filtro de ator para registros sem ator (CLI, tarefas, falhas de login). */
    public const SEM_ATOR = 'sistema';

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['actor', 'subject']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quando')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),
                TextColumn::make('action')
                    ->label('Ação')
                    ->badge()
                    ->color(fn (string $state): string => match (true) {
                        str_contains($state, 'cnpj') => 'danger',
                        str_contains($state, 'failed'), str_contains($state, 'recusado'), str_contains($state, 'throttled') => 'warning',
                        default => 'gray',
                    })
                    ->searchable(),
                TextColumn::make('ator')
                    ->label('Ator')
                    ->state(fn (AuditLog $record): string => self::rotuloDoModelo($record->actor, $record->actor_type, $record->actor_id) ?? 'Sistema'),
                TextColumn::make('alvo')
                    ->label('Alvo')
                    ->state(fn (AuditLog $record): ?string => self::rotuloDoModelo($record->subject, $record->subject_type, $record->subject_id))
                    ->placeholder('—'),
                TextColumn::make('metadata')
                    ->label('Detalhes')
                    ->state(fn (AuditLog $record): array => self::detalhes($record))
                    ->listWithLineBreaks()
                    ->limitList(4)
                    ->expandableLimitedList()
                    ->placeholder('—')
                    ->wrap(),
                TextColumn::make('ip_address')
                    ->label('IP')
                    ->tooltip(fn (AuditLog $record): ?string => $record->user_agent)
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label('Ação')
                    ->multiple()
                    ->options(fn (): array => AuditLog::query()
                        ->distinct()
                        ->orderBy('action')
                        ->pluck('action', 'action')
                        ->all()),
                SelectFilter::make('ator')
                    ->label('Ator')
                    ->searchable()
                    ->options(fn (): array => self::opcoesDeAtor())
                    ->query(fn (Builder $query, array $data): Builder => self::filtrarAtor($query, $data['value'] ?? null)),
                self::filtroPeriodo(),
            ], layout: FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(3)
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function filtroPeriodo(): Filter
    {
        return Filter::make('periodo')
            ->schema([
                DatePicker::make('de')->label('De'),
                DatePicker::make('ate')->label('Até'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => $query
                ->when($data['de'] ?? null, fn (Builder $q, string $de) => $q->where('created_at', '>=', Carbon::parse($de)->startOfDay()))
                ->when($data['ate'] ?? null, fn (Builder $q, string $ate) => $q->where('created_at', '<=', Carbon::parse($ate)->endOfDay())))
            ->indicateUsing(function (array $data): array {
                $indicadores = [];

                if ($data['de'] ?? null) {
                    $indicadores[] = Indicator::make('De '.Carbon::parse($data['de'])->format('d/m/Y'))->removeField('de');
                }

                if ($data['ate'] ?? null) {
                    $indicadores[] = Indicator::make('Até '.Carbon::parse($data['ate'])->format('d/m/Y'))->removeField('ate');
                }

                return $indicadores;
            });
    }

    /**
     * Atores que aparecem na auditoria: "App\Models\Admin:1" => "Admin · fulana@…".
     *
     * @return array<string, string>
     */
    public static function opcoesDeAtor(): array
    {
        $opcoes = [self::SEM_ATOR => 'Sistema (sem ator)'];

        $pares = AuditLog::query()
            ->whereNotNull('actor_type')
            ->whereNotNull('actor_id')
            ->distinct()
            ->get(['actor_type', 'actor_id'])
            ->groupBy('actor_type');

        foreach ($pares as $tipo => $registros) {
            $ids = $registros->pluck('actor_id')->all();
            $classe = Model::getActualClassNameForMorph((string) $tipo);

            if (! is_a($classe, Model::class, true)) {
                continue;
            }

            $modelos = $classe::query()->whereKey($ids)->get();

            foreach ($ids as $id) {
                $modelo = $modelos->first(fn (Model $m): bool => $m->getKey() == $id);
                $opcoes[$tipo.':'.$id] = self::rotuloDoModelo($modelo, (string) $tipo, (int) $id) ?? $tipo.' #'.$id;
            }
        }

        asort($opcoes);

        return $opcoes;
    }

    /**
     * @param  Builder<AuditLog>  $query
     * @return Builder<AuditLog>
     */
    public static function filtrarAtor(Builder $query, ?string $valor): Builder
    {
        if ($valor === null || $valor === '') {
            return $query;
        }

        if ($valor === self::SEM_ATOR) {
            return $query->whereNull('actor_id');
        }

        $separador = strrpos($valor, ':');

        if ($separador === false) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->where('actor_type', substr($valor, 0, $separador))
            ->where('actor_id', (int) substr($valor, $separador + 1));
    }

    public static function rotuloDoModelo(?Model $modelo, ?string $tipo, ?int $id): ?string
    {
        return match (true) {
            $modelo instanceof Admin => 'Admin · '.$modelo->email,
            $modelo instanceof User => 'Fornecedor · '.$modelo->email,
            $modelo instanceof Company => 'Empresa · '.$modelo->cnpjFormatado(),
            $modelo instanceof Submission => 'Envio · '.$modelo->protocol,
            $modelo instanceof SubmissionFile => 'Arquivo · '.$modelo->original_name,
            $modelo !== null => class_basename($modelo).' #'.$modelo->getKey(),
            $tipo !== null => class_basename($tipo).' #'.$id.' (removido)',
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function detalhes(AuditLog $registro): array
    {
        $linhas = [];

        foreach ($registro->metadata ?? [] as $chave => $valor) {
            $linhas[] = $chave.': '.(is_string($valor)
                ? $valor
                : json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        return $linhas;
    }
}
