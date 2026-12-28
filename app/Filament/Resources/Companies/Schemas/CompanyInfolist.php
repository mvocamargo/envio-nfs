<?php

namespace App\Filament\Resources\Companies\Schemas;

use App\Filament\Resources\Companies\Tables\CompaniesTable;
use App\Models\Company;
use App\Models\CompanyChange;
use App\Support\CamposDaEmpresa;
use App\Support\Cnpj;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CompanyInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Callout::make('Esta empresa trocou de CNPJ')
                    ->danger()
                    ->description(fn (Company $record): ?string => self::resumoTrocasDeCnpj($record))
                    ->visible(fn (Company $record): bool => self::resumoTrocasDeCnpj($record) !== null)
                    ->columnSpanFull(),

                Section::make('Empresa')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('legal_name')->label('Razão social'),
                        TextEntry::make('trade_name')->label('Nome fantasia')->placeholder('—'),
                        TextEntry::make('cnpj')
                            ->label('CNPJ')
                            ->formatStateUsing(fn (string $state): string => Cnpj::formatar($state))
                            ->copyable(),
                        TextEntry::make('created_at')->label('Cadastrada em')->dateTime('d/m/Y H:i'),
                        TextEntry::make('user.name')->label('Usuário'),
                        TextEntry::make('user.email')->label('E-mail do usuário'),
                    ]),

                Section::make('Dados bancários')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('banco')
                            ->label('Banco')
                            ->state(fn (Company $record): string => $record->bancoRotulo()),
                        TextEntry::make('account_type')
                            ->label('Tipo de conta')
                            ->formatStateUsing(fn (Company $record): string => $record->account_type->rotulo()),
                        TextEntry::make('agency')->label('Agência'),
                        TextEntry::make('account')->label('Conta'),
                        TextEntry::make('pix_key_type')
                            ->label('Tipo de chave Pix')
                            ->formatStateUsing(fn (Company $record): string => $record->pix_key_type->rotulo()),
                        TextEntry::make('pix_key')->label('Chave Pix')->copyable(),
                    ]),

                Section::make('Declaração de titularidade')
                    ->description('O fornecedor declara que a conta e a chave Pix são da empresa (A16).')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('bank_holder_declared_at')
                            ->label('Declarada em')
                            ->dateTime('d/m/Y H:i')
                            ->placeholder('Não declarada'),
                        TextEntry::make('bank_holder_declaration_version')
                            ->label('Versão do texto')
                            ->placeholder('—'),
                    ]),

                Section::make('Aviso de privacidade')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('user.privacy_notice_accepted_at')
                            ->label('Aceito em')
                            ->dateTime('d/m/Y H:i')
                            ->placeholder('Não aceito'),
                        TextEntry::make('user.privacy_notice_version')
                            ->label('Versão aceita')
                            ->placeholder('—'),
                        IconEntry::make('aviso_atual')
                            ->label('Aceitou a versão atual')
                            ->state(fn (Company $record): bool => $record->user->aceitouAvisoPrivacidade())
                            ->boolean(),
                    ]),
            ]);
    }

    /**
     * "2 trocas. Última em 10/01/2027 10:00: 12.345.678/0001-95 → AB.CDE.FGH/0001-23."
     */
    public static function resumoTrocasDeCnpj(Company $empresa): ?string
    {
        $trocas = CompaniesTable::soTrocasDeCnpj($empresa->historico()->getQuery())
            ->latest('id')
            ->get();

        $ultima = $trocas->first();

        if (! $ultima instanceof CompanyChange) {
            return null;
        }

        return sprintf(
            '%d %s. Última em %s: %s → %s. Confira o histórico de alterações abaixo.',
            $trocas->count(),
            $trocas->count() === 1 ? 'troca' : 'trocas',
            $ultima->created_at?->format('d/m/Y H:i') ?? '—',
            CamposDaEmpresa::valor('cnpj', $ultima->before['cnpj'] ?? null),
            CamposDaEmpresa::valor('cnpj', $ultima->after['cnpj'] ?? null),
        );
    }
}
