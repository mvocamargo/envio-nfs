<?php

namespace Database\Factories;

use App\Models\Admin;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    /**
     * Senha que satisfaz `Password::defaults()`; use nos testes.
     */
    public const PASSWORD = 'Senha-Forte-2027!';

    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make(self::PASSWORD),
            'active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['active' => false]);
    }

    /**
     * Admin com MFA por app já configurado (segredo TOTP + códigos de recuperação).
     *
     * Os códigos de recuperação ficam com hash, como o Filament grava; passe os
     * códigos em texto puro para conseguir usá-los no teste.
     *
     * @param  list<string>  $recoveryCodes
     */
    public function withMfa(?string $secret = null, array $recoveryCodes = []): static
    {
        return $this->state(function () use ($secret, $recoveryCodes): array {
            $mfa = AppAuthentication::make();
            $codes = $recoveryCodes !== [] ? $recoveryCodes : $mfa->generateRecoveryCodes();

            return [
                'app_authentication_secret' => $secret ?? $mfa->generateSecret(),
                'app_authentication_recovery_codes' => array_map(fn (string $code): string => Hash::make($code), $codes),
            ];
        });
    }
}
