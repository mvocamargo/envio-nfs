<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Filament\Resources\Companies\Tables\CompaniesTable;
use App\Models\Admin;
use App\Models\CompanyChange;
use App\Models\User;
use App\Support\CamposDaEmpresa;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Histórico de alterações da empresa (company_changes), somente leitura.
 * As trocas de CNPJ aparecem destacadas (Q2).
 */
class HistoricoRelationManager extends RelationManager
{
    protected static string $relationship = 'historico';

    protected static ?string $title = 'Histórico de alterações';

    protected static ?string $modelLabel = 'alteração';

    protected static ?string $pluralModelLabel = 'alterações';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('actor'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quando')
                    ->dateTime('d/m/Y H:i:s'),
                TextColumn::make('tipo')
                    ->label('Tipo')
                    ->badge()
                    ->state(fn (CompanyChange $record): string => CamposDaEmpresa::trocouCnpj($record) ? 'Troca de CNPJ' : 'Alteração')
                    ->color(fn (string $state): string => $state === 'Troca de CNPJ' ? 'danger' : 'gray')
                    ->icon(fn (string $state): ?string => $state === 'Troca de CNPJ' ? 'heroicon-o-exclamation-triangle' : null),
                TextColumn::make('cnpj')
                    ->label('CNPJ anterior → novo')
                    ->state(fn (CompanyChange $record): ?string => CamposDaEmpresa::trocouCnpj($record)
                        ? CamposDaEmpresa::valor('cnpj', $record->before['cnpj'] ?? null).' → '.CamposDaEmpresa::valor('cnpj', $record->after['cnpj'] ?? null)
                        : null)
                    ->color('danger')
                    ->weight('bold')
                    ->placeholder('—'),
                TextColumn::make('alteracoes')
                    ->label('Alterações (antes → depois)')
                    ->state(fn (CompanyChange $record): array => CamposDaEmpresa::linhas($record))
                    ->listWithLineBreaks()
                    ->wrap(),
                TextColumn::make('actor')
                    ->label('Quem')
                    ->state(fn (CompanyChange $record): string => self::ator($record))
                    ->description(fn (CompanyChange $record): ?string => $record->ip_address),
            ])
            ->filters([
                Filter::make('trocou_cnpj')
                    ->label('Só trocas de CNPJ')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => CompaniesTable::soTrocasDeCnpj($query)),
            ])
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function ator(CompanyChange $mudanca): string
    {
        $ator = $mudanca->actor;

        return match (true) {
            $ator instanceof User => 'Fornecedor · '.$ator->email,
            $ator instanceof Admin => 'Admin · '.$ator->email,
            default => 'Sistema',
        };
    }
}
