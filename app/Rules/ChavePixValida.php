<?php

namespace App\Rules;

use App\Enums\PixKeyType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida a chave Pix (já normalizada) de acordo com o tipo escolhido.
 */
class ChavePixValida implements ValidationRule
{
    public function __construct(
        private readonly ?PixKeyType $tipo,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Sem tipo válido, o erro aparece no campo do tipo.
        if ($this->tipo === null) {
            return;
        }

        if (! is_string($value) || ! $this->tipo->valida($value)) {
            $fail(match ($this->tipo) {
                PixKeyType::Cpf => 'A chave Pix não é um CPF válido.',
                PixKeyType::Cnpj => 'A chave Pix não é um CNPJ válido.',
                PixKeyType::Email => 'A chave Pix não é um e-mail válido.',
                PixKeyType::Telefone => 'A chave Pix deve ser um telefone com DDD, no formato +55 (11) 91234-5678.',
                PixKeyType::Aleatoria => 'A chave Pix aleatória deve estar no formato 123e4567-e89b-42d3-a456-426614174000.',
            });
        }
    }
}
