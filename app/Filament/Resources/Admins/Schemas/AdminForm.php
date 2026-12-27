<?php

namespace App\Filament\Resources\Admins\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class AdminForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('E-mail')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                ...array_map(
                    fn (TextInput $field): TextInput => $field->visibleOn('create'),
                    self::passwordFields(),
                ),
            ]);
    }

    /**
     * Senha + confirmação com a política de `Password::defaults()`.
     * Também usados na ação "Redefinir senha".
     *
     * @return list<TextInput>
     */
    public static function passwordFields(): array
    {
        return [
            TextInput::make('password')
                ->label('Senha')
                ->password()
                ->revealable()
                ->required()
                ->rule(Password::defaults())
                ->same('passwordConfirmation')
                ->helperText('Mínimo de 12 caracteres, com letras maiúsculas e minúsculas, números e símbolos.'),
            TextInput::make('passwordConfirmation')
                ->label('Confirme a senha')
                ->password()
                ->revealable()
                ->required()
                ->dehydrated(false),
        ];
    }
}
