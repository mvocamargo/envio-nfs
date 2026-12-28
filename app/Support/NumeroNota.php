<?php

namespace App\Support;

/**
 * Número da NF. É alfanumérico (pode ter série, barra, ponto ou hífen). Para
 * achar repetidos, compara sem diferenciar maiúsculas e espaços.
 */
final class NumeroNota
{
    public const TAMANHO_MAXIMO = 60;

    /** Letras, números e os separadores - . / e espaço; começa com letra ou número. */
    public const PADRAO = '/^[A-Za-z0-9][A-Za-z0-9 .\/-]*$/';

    /**
     * Como o número é gravado: sem espaços nas pontas e com espaços internos simples.
     */
    public static function limpar(string $numero): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $numero));
    }

    /**
     * Chave de comparação: maiúsculas e sem nenhum espaço.
     */
    public static function normalizar(string $numero): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', $numero));
    }
}
