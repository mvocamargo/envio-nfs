<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Models\Company;
use App\Models\User;
use App\Support\Cnpj;
use App\Support\TextoVersionado;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'cnpj' => self::cnpj(),
            'legal_name' => fake()->company().' Ltda',
            'trade_name' => fake()->company(),
            'bank_code' => '341',
            'bank_ispb' => '60701190',
            'bank_name' => 'Itaú Unibanco',
            'agency' => fake()->numerify('####'),
            'account' => fake()->numerify('#####-#'),
            'account_type' => AccountType::Corrente,
            'pix_key_type' => PixKeyType::Aleatoria,
            'pix_key' => (string) Str::uuid(),
            'bank_holder_declared_at' => now(),
            'bank_holder_declaration_version' => TextoVersionado::declaracaoTitularidade()->versao,
        ];
    }

    /**
     * CNPJ válido aleatório; alfanumérico quando pedido.
     */
    public static function cnpj(bool $alfanumerico = false): string
    {
        $caracteres = $alfanumerico ? '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ' : '0123456789';

        do {
            $base = '';
            for ($i = 0; $i < 12; $i++) {
                $base .= $caracteres[random_int(0, strlen($caracteres) - 1)];
            }
            $cnpj = $base.Cnpj::digitosVerificadores($base);
        } while (! Cnpj::valido($cnpj));

        return $cnpj;
    }
}
