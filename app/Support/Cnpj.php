<?php

namespace App\Support;

/**
 * CNPJ numérico e alfanumérico (A1).
 *
 * A partir de julho de 2026 a Receita Federal emite CNPJs com as 12 primeiras
 * posições alfanuméricas (0-9 e A-Z) e os 2 dígitos verificadores numéricos.
 * O cálculo do DV é o mesmo módulo 11 de sempre, usando como valor de cada
 * caractere o seu código ASCII menos 48 ("0" = 0 … "9" = 9, "A" = 17 … "Z" = 42).
 * Para CNPJs só com números o resultado é idêntico ao cálculo antigo.
 */
final class Cnpj
{
    private const PESOS_DV1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

    private const PESOS_DV2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

    /**
     * Tira a máscara (pontos, barra, hífen e espaços) e passa para maiúsculas.
     */
    public static function normalizar(string $valor): string
    {
        return strtoupper((string) preg_replace('/[\s.\/-]/', '', trim($valor)));
    }

    public static function valido(string $valor): bool
    {
        $cnpj = self::normalizar($valor);

        if (preg_match('/^[0-9A-Z]{12}[0-9]{2}$/', $cnpj) !== 1) {
            return false;
        }

        // Sequências repetidas (00000000000000, 11111111111111…) passam no DV, mas não existem.
        if (count(array_unique(str_split($cnpj))) === 1) {
            return false;
        }

        return self::digitosVerificadores(substr($cnpj, 0, 12)) === substr($cnpj, 12, 2);
    }

    /**
     * Calcula os dois dígitos verificadores para a base de 12 caracteres.
     */
    public static function digitosVerificadores(string $base): string
    {
        $base = self::normalizar($base);

        $dv1 = self::dv($base, self::PESOS_DV1);
        $dv2 = self::dv($base.$dv1, self::PESOS_DV2);

        return $dv1.$dv2;
    }

    /**
     * Máscara de exibição: 12.ABC.345/01DE-35.
     */
    public static function formatar(string $valor): string
    {
        $cnpj = self::normalizar($valor);

        if (strlen($cnpj) !== 14) {
            return $cnpj;
        }

        return sprintf(
            '%s.%s.%s/%s-%s',
            substr($cnpj, 0, 2),
            substr($cnpj, 2, 3),
            substr($cnpj, 5, 3),
            substr($cnpj, 8, 4),
            substr($cnpj, 12, 2),
        );
    }

    /**
     * @param  list<int>  $pesos
     */
    private static function dv(string $base, array $pesos): int
    {
        $soma = 0;

        foreach ($pesos as $i => $peso) {
            $soma += (ord($base[$i]) - 48) * $peso;
        }

        $resto = $soma % 11;

        return $resto < 2 ? 0 : 11 - $resto;
    }
}
