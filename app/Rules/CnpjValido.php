<?php

namespace App\Rules;

use App\Support\Cnpj;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * CNPJ numérico ou alfanumérico com dígitos verificadores válidos (A1).
 * Aceita o valor com ou sem máscara.
 */
class CnpjValido implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Cnpj::valido($value)) {
            $fail('O :attribute informado não é válido.');
        }
    }
}
