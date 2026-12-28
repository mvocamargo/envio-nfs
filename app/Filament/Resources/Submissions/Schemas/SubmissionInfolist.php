<?php

namespace App\Filament\Resources\Submissions\Schemas;

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Enums\SituacaoEmail;
use App\Filament\Resources\Companies\CompanyResource;
use App\Models\Submission;
use App\Models\SubmissionInvoice;
use App\Support\Cnpj;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

/**
 * Detalhe do envio. Empresa, dados bancários e declaração vêm do snapshot
 * gravado no momento do envio (A4), não do cadastro atual da empresa.
 */
class SubmissionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Callout::make('Envio excluído')
                    ->danger()
                    ->description(fn (Submission $record): string => 'Excluído em '.$record->deleted_at?->format('d/m/Y H:i').'. O motivo está na auditoria.')
                    ->visible(fn (Submission $record): bool => $record->trashed())
                    ->columnSpanFull(),

                Section::make('Envio')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('protocol')->label('Protocolo')->copyable()->weight('bold'),
                        TextEntry::make('reference_month')
                            ->label('Mês de referência')
                            ->formatStateUsing(fn (Submission $record): string => $record->mesReferenciaRotulo()),
                        TextEntry::make('created_at')->label('Enviado em')->dateTime('d/m/Y H:i:s'),
                        TextEntry::make('total_amount')
                            ->label('Total')
                            ->formatStateUsing(fn (Submission $record): string => $record->totalFormatado())
                            ->weight('bold'),
                        TextEntry::make('user.email')->label('Enviado por'),
                        TextEntry::make('ip_address')->label('IP')->placeholder('—'),
                    ]),

                Section::make('E-mail de confirmação')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('situacao_email')
                            ->label('Situação')
                            ->state(fn (Submission $record): string => SituacaoEmail::doEnvio($record)->rotulo())
                            ->badge()
                            ->color(fn (Submission $record): string => SituacaoEmail::doEnvio($record)->cor()),
                        TextEntry::make('email_sent_at')->label('Enviado em')->dateTime('d/m/Y H:i:s')->placeholder('—'),
                        TextEntry::make('email_attempts')->label('Tentativas'),
                        TextEntry::make('email_last_error')
                            ->label('Último erro')
                            ->placeholder('—')
                            ->columnSpanFull()
                            ->visible(fn (Submission $record): bool => SituacaoEmail::doEnvio($record) === SituacaoEmail::Falhou),
                    ]),

                Section::make('Empresa no momento do envio')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('snapshot_legal_name')
                            ->label('Razão social')
                            ->state(fn (Submission $record): string => self::snapshot($record, 'legal_name')),
                        TextEntry::make('snapshot_trade_name')
                            ->label('Nome fantasia')
                            ->state(fn (Submission $record): ?string => self::snapshot($record, 'trade_name') ?: null)
                            ->placeholder('—'),
                        TextEntry::make('snapshot_cnpj')
                            ->label('CNPJ')
                            ->state(fn (Submission $record): string => Cnpj::formatar(self::snapshot($record, 'cnpj')))
                            ->copyable(),
                        TextEntry::make('company.legal_name')
                            ->label('Cadastro atual')
                            ->url(fn (Submission $record): string => CompanyResource::getUrl('view', ['record' => $record->company_id])),
                    ]),

                Section::make('Dados bancários no momento do envio')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('snapshot_banco')
                            ->label('Banco')
                            ->state(fn (Submission $record): string => trim(self::snapshot($record, 'bank_code').' · '.self::snapshot($record, 'bank_name'), ' ·')),
                        TextEntry::make('snapshot_account_type')
                            ->label('Tipo de conta')
                            ->state(fn (Submission $record): string => AccountType::tryFrom(self::snapshot($record, 'account_type'))?->rotulo() ?? '—'),
                        TextEntry::make('snapshot_agency')
                            ->label('Agência')
                            ->state(fn (Submission $record): string => self::snapshot($record, 'agency')),
                        TextEntry::make('snapshot_account')
                            ->label('Conta')
                            ->state(fn (Submission $record): string => self::snapshot($record, 'account')),
                        TextEntry::make('snapshot_pix_key_type')
                            ->label('Tipo de chave Pix')
                            ->state(fn (Submission $record): string => PixKeyType::tryFrom(self::snapshot($record, 'pix_key_type'))?->rotulo() ?? '—'),
                        TextEntry::make('snapshot_pix_key')
                            ->label('Chave Pix')
                            ->state(fn (Submission $record): string => self::snapshot($record, 'pix_key'))
                            ->copyable(),
                    ]),

                Section::make('Declaração de titularidade')
                    ->description('O fornecedor declara que a conta e a chave Pix são da empresa (A16).')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('snapshot_declarada_em')
                            ->label('Declarada em')
                            ->state(fn (Submission $record): ?string => self::dataDoSnapshot($record, 'bank_holder_declared_at'))
                            ->placeholder('Não declarada'),
                        TextEntry::make('snapshot_declaracao_versao')
                            ->label('Versão do texto')
                            ->state(fn (Submission $record): ?string => self::snapshot($record, 'bank_holder_declaration_version') ?: null)
                            ->placeholder('—'),
                    ]),

                Section::make('Notas fiscais')
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('invoices')
                            ->hiddenLabel()
                            ->columns(3)
                            ->schema([
                                TextEntry::make('number')->label('Número da NF')->copyable()->weight('bold'),
                                TextEntry::make('amount')
                                    ->label('Valor')
                                    ->formatStateUsing(fn (SubmissionInvoice $record): string => $record->valorFormatado()),
                                TextEntry::make('arquivos')
                                    ->label('Arquivos')
                                    ->state(fn (SubmissionInvoice $record): array => $record->files
                                        ->map(fn ($arquivo): string => $arquivo->original_name.' ('.$arquivo->tamanhoFormatado().')')
                                        ->all())
                                    ->listWithLineBreaks()
                                    ->helperText('Baixe os PDFs na lista "Arquivos" abaixo.'),
                            ]),
                    ]),
            ]);
    }

    public static function snapshot(Submission $envio, string $campo): string
    {
        $valor = $envio->company_snapshot[$campo] ?? null;

        return is_scalar($valor) ? (string) $valor : '';
    }

    private static function dataDoSnapshot(Submission $envio, string $campo): ?string
    {
        $valor = self::snapshot($envio, $campo);

        return $valor === '' ? null : Carbon::parse($valor)->timezone(config('app.timezone'))->format('d/m/Y H:i');
    }
}
