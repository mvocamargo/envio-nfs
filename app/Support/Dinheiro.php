<?php

namespace App\Support;

/**
 * Valores em reais. As contas são feitas em centavos (inteiros) para não
 * perder precisão; o banco guarda DECIMAL(14,2).
 */
final class Dinheiro
{
    /** Maior valor aceito por NF: R$ 999.999.999,99. */
    public const MAXIMO_CENTAVOS = 99_999_999_999;

    /**
     * Converte o valor digitado com máscara brasileira ("1.234,56", "R$ 10",
     * "0,5") em centavos. Devolve null se o texto não for um valor válido.
     */
    public static function deTexto(mixed $texto): ?int
    {
        if (! is_string($texto) && ! is_int($texto)) {
            return null;
        }

        $limpo = preg_replace('/^R\$\s*/u', '', trim((string) $texto)) ?? '';
        $limpo = trim(str_replace("\u{00A0}", ' ', $limpo));

        // Inteiro com ou sem separador de milhar, e até 2 casas depois da vírgula.
        if (preg_match('/^-?(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/', $limpo) !== 1) {
            return null;
        }

        $negativo = str_starts_with($limpo, '-');
        [$inteiro, $fracao] = array_pad(explode(',', ltrim($limpo, '-')), 2, '');
        $inteiro = str_replace('.', '', $inteiro);

        if (strlen(ltrim($inteiro, '0')) > 12) {
            return null;
        }

        $centavos = (int) $inteiro * 100 + (int) str_pad($fracao, 2, '0');

        return $negativo ? -$centavos : $centavos;
    }

    /**
     * Converte o DECIMAL do banco ("1234.50") em centavos.
     */
    public static function centavos(string|int $decimal): int
    {
        $texto = trim((string) $decimal);
        $sinal = str_starts_with($texto, '-') ? -1 : 1;
        [$inteiro, $fracao] = array_pad(explode('.', ltrim($texto, '-+')), 2, '');

        return $sinal * ((int) $inteiro * 100 + (int) substr(str_pad($fracao, 2, '0'), 0, 2));
    }

    /**
     * Centavos → "1234.56" (para gravar em DECIMAL).
     */
    public static function decimal(int $centavos): string
    {
        $sinal = $centavos < 0 ? '-' : '';
        $centavos = abs($centavos);

        return $sinal.intdiv($centavos, 100).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Centavos → "R$ 1.234,56".
     */
    public static function formatar(int $centavos): string
    {
        $sinal = $centavos < 0 ? '-' : '';
        $centavos = abs($centavos);

        return $sinal.'R$ '.number_format(intdiv($centavos, 100), 0, ',', '.').','.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }
}
