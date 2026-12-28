<?php

namespace App\Filament\Resources\Companies\Tables;

use App\Models\Company;
use App\Support\Cnpj;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CompaniesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('user')
                ->withExists(['historico as trocou_cnpj' => fn (Builder $q) => self::soTrocasDeCnpj($q)]))
            ->defaultSort('legal_name')
            // O CNPJ pode vir com máscara e espaços: busca o termo inteiro.
            ->splitSearchTerms(false)
            ->searchPlaceholder('Razão social, nome fantasia ou CNPJ')
            ->columns([
                TextColumn::make('legal_name')
                    ->label('Razão social')
                    ->description(fn (Company $record): ?string => $record->trade_name)
                    ->searchable(['legal_name', 'trade_name'])
                    ->sortable(),
                TextColumn::make('cnpj')
                    ->label('CNPJ')
                    ->formatStateUsing(fn (string $state): string => Cnpj::formatar($state))
                    ->searchable(query: fn (Builder $query, string $search): Builder => self::buscarCnpj($query, $search))
                    ->copyable()
                    ->sortable(),
                IconColumn::make('trocou_cnpj')
                    ->label('Trocou CNPJ')
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->trueColor('danger')
                    ->falseIcon('heroicon-o-minus')
                    ->falseColor('gray'),
                TextColumn::make('user.email')
                    ->label('Usuário')
                    ->searchable(),
                TextColumn::make('updated_at')
                    ->label('Atualizada em')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                Filter::make('trocou_cnpj')
                    ->label('Só empresas que trocaram de CNPJ')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query
                        ->whereHas('historico', fn (Builder $q) => self::soTrocasDeCnpj($q))),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->toolbarActions([]);
    }

    /**
     * Busca por CNPJ com ou sem máscara (inclusive alfanumérico, em qualquer caixa).
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function buscarCnpj(Builder $query, string $search): Builder
    {
        $termo = Cnpj::normalizar($search);

        if ($termo === '' || preg_match('/^[0-9A-Z]+$/', $termo) !== 1) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('cnpj', 'like', '%'.$termo.'%');
    }

    /**
     * Filtra company_changes que alteraram o CNPJ (`changed_fields` é um JSON
     * com a lista de campos; o LIKE funciona igual no MySQL, MariaDB e SQLite).
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function soTrocasDeCnpj(Builder $query): Builder
    {
        return $query->where('changed_fields', 'like', '%"cnpj"%');
    }
}
