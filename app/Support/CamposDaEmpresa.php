<?php

namespace App\Support;

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Models\CompanyChange;

/**
 * Rótulos e formatação dos campos da empresa para o painel (histórico de
 * alterações e detalhe), somente leitura.
 */
final class CamposDaEmpresa
{
    private const ROTULOS = [
        'cnpj' => 'CNPJ',
        'legal_name' => 'Razão social',
        'trade_name' => 'Nome fantasia',
        'bank_code' => 'Código do banco',
        'bank_ispb' => 'ISPB do banco',
        'bank_name' => 'Banco',
        'agency' => 'Agência',
        'account' => 'Conta',
        'account_type' => 'Tipo de conta',
        'pix_key_type' => 'Tipo de chave Pix',
        'pix_key' => 'Chave Pix',
    ];

    public static function rotulo(string $campo): string
    {
        return self::ROTULOS[$campo] ?? $campo;
    }

    public static function valor(string $campo, mixed $valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }

        if (! is_scalar($valor)) {
            return (string) json_encode($valor, JSON_UNESCAPED_UNICODE);
        }

        $valor = (string) $valor;

        return match ($campo) {
            'cnpj' => Cnpj::formatar($valor),
            'account_type' => AccountType::tryFrom($valor)?->rotulo() ?? $valor,
            'pix_key_type' => PixKeyType::tryFrom($valor)?->rotulo() ?? $valor,
            default => $valor,
        };
    }

    public static function trocouCnpj(CompanyChange $mudanca): bool
    {
        return in_array('cnpj', $mudanca->changed_fields, true);
    }

    /**
     * Uma linha por campo alterado: "Campo: antes → depois".
     *
     * @return list<string>
     */
    public static function linhas(CompanyChange $mudanca): array
    {
        return array_map(
            fn (string $campo): string => sprintf(
                '%s: %s → %s',
                self::rotulo($campo),
                self::valor($campo, $mudanca->before[$campo] ?? null),
                self::valor($campo, $mudanca->after[$campo] ?? null),
            ),
            $mudanca->changed_fields,
        );
    }
}
