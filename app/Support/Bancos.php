<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Lista versionada de bancos (database/data/bancos.php) com busca.
 *
 * O formulário usa um único campo: o fornecedor escolhe uma opção da lista
 * ("341 · Itaú Unibanco"), digita só o código COMPE ou escreve o nome de um
 * banco que não está na lista (texto livre).
 */
final class Bancos
{
    /** @var list<array{compe: string, ispb: string, nome: string}>|null */
    private static ?array $lista = null;

    /**
     * @return list<array{compe: string, ispb: string, nome: string}>
     */
    public static function todos(): array
    {
        /** @var list<array{compe: string, ispb: string, nome: string}> $lista */
        $lista = self::$lista ??= require database_path('data/bancos.php');

        return $lista;
    }

    /**
     * Texto exibido no campo e na lista de sugestões.
     *
     * @param  array{compe: string, ispb: string, nome: string}  $banco
     */
    public static function rotulo(array $banco): string
    {
        return $banco['compe'].' · '.$banco['nome'];
    }

    /**
     * @return array{compe: string, ispb: string, nome: string}|null
     */
    public static function porCodigo(?string $compe): ?array
    {
        if ($compe === null) {
            return null;
        }

        foreach (self::todos() as $banco) {
            if ($banco['compe'] === $compe) {
                return $banco;
            }
        }

        return null;
    }

    /**
     * Interpreta o valor do campo de banco.
     *
     * @return array{bank_code: string|null, bank_ispb: string|null, bank_name: string}
     */
    public static function resolver(string $valor): array
    {
        $valor = Str::squish($valor);

        // "341 · Itaú Unibanco", "341 - Itaú", "341" ou "0341".
        if (preg_match('/^0?(\d{3})(?:\s*[·\-–]\s*.*)?$/u', $valor, $m) === 1) {
            $banco = self::porCodigo($m[1]);

            if ($banco !== null) {
                return ['bank_code' => $banco['compe'], 'bank_ispb' => $banco['ispb'], 'bank_name' => $banco['nome']];
            }
        }

        // Nome exato de um banco da lista.
        foreach (self::todos() as $banco) {
            if (self::simplificar($banco['nome']) === self::simplificar($valor)) {
                return ['bank_code' => $banco['compe'], 'bank_ispb' => $banco['ispb'], 'bank_name' => $banco['nome']];
            }
        }

        // Texto livre: banco fora da lista.
        return ['bank_code' => null, 'bank_ispb' => null, 'bank_name' => $valor];
    }

    private static function simplificar(string $texto): string
    {
        return Str::lower(Str::ascii(Str::squish($texto)));
    }
}
