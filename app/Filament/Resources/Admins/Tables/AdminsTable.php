<?php

namespace App\Filament\Resources\Admins\Tables;

use App\Filament\Resources\Admins\Schemas\AdminForm;
use App\Models\Admin;
use App\Services\AdminAccounts;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class AdminsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable()
                    ->sortable(),
                IconColumn::make('active')
                    ->label('Ativo')
                    ->boolean(),
                IconColumn::make('mfa')
                    ->label('MFA')
                    ->state(fn (Admin $record): bool => $record->hasMultiFactorAuthentication())
                    ->boolean(),
                TextColumn::make('last_login_at')
                    ->label('Último login')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Nunca')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('active')
                    ->label('Ativo'),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    self::resetPasswordAction(),
                    self::resetMfaAction(),
                    self::deactivateAction(),
                    self::reactivateAction(),
                ]),
            ]);
    }

    public static function resetPasswordAction(): Action
    {
        return Action::make('resetPassword')
            ->label('Redefinir senha')
            ->icon(Heroicon::OutlinedKey)
            ->modalDescription('As outras sessões deste admin serão encerradas. Passe a nova senha por um canal seguro.')
            ->schema(AdminForm::passwordFields())
            ->action(function (Admin $record, array $data): void {
                app(AdminAccounts::class)->resetPassword($record, $data['password'], self::actor());

                Notification::make()->title('Senha redefinida.')->success()->send();
            });
    }

    public static function resetMfaAction(): Action
    {
        return Action::make('resetMfa')
            ->label('Redefinir MFA')
            ->icon(Heroicon::OutlinedDevicePhoneMobile)
            ->color('warning')
            ->requiresConfirmation()
            ->modalDescription('O admin terá de configurar o app autenticador de novo no próximo acesso.')
            ->visible(fn (Admin $record): bool => ! $record->is(self::actor()) && $record->hasMultiFactorAuthentication())
            ->action(function (Admin $record): void {
                app(AdminAccounts::class)->resetMfa($record, self::actor());

                Notification::make()->title('MFA redefinido.')->success()->send();
            });
    }

    public static function deactivateAction(): Action
    {
        return Action::make('deactivate')
            ->label('Desativar')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription('O admin perde o acesso imediatamente, inclusive a sessão aberta.')
            ->visible(fn (Admin $record): bool => $record->active && ! $record->is(self::actor()))
            ->action(function (Admin $record): void {
                app(AdminAccounts::class)->deactivate($record, self::actor());

                Notification::make()->title('Admin desativado.')->success()->send();
            });
    }

    public static function reactivateAction(): Action
    {
        return Action::make('reactivate')
            ->label('Reativar')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (Admin $record): bool => ! $record->active)
            ->action(function (Admin $record): void {
                app(AdminAccounts::class)->reactivate($record, self::actor());

                Notification::make()->title('Admin reativado.')->success()->send();
            });
    }

    private static function actor(): Admin
    {
        $admin = Filament::auth()->user();

        abort_unless($admin instanceof Admin, 403);

        return $admin;
    }
}
