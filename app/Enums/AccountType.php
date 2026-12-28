<?php

namespace App\Enums;

/**
 * Tipo de conta bancária (Q5).
 */
enum AccountType: string
{
    case Corrente = 'corrente';
    case Poupanca = 'poupanca';
    case Pagamento = 'pagamento';

    public function rotulo(): string
    {
        return match ($this) {
            self::Corrente => 'Conta corrente',
            self::Poupanca => 'Conta poupança',
            self::Pagamento => 'Conta de pagamento',
        };
    }
}
