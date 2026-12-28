<?php

namespace App\Enums;

use App\Support\Cnpj;

/**
 * Tipos de chave Pix. Cada tipo sabe normalizar e validar a sua chave.
 */
enum PixKeyType: string
{
    case Cpf = 'cpf';
    case Cnpj = 'cnpj';
    case Email = 'email';
    case Telefone = 'telefone';
    case Aleatoria = 'aleatoria';

    public function rotulo(): string
    {
        return match ($this) {
            self::Cpf => 'CPF',
            self::Cnpj => 'CNPJ',
            self::Email => 'E-mail',
            self::Telefone => 'Telefone',
            self::Aleatoria => 'Chave aleatória',
        };
    }

    public function exemplo(): string
    {
        return match ($this) {
            self::Cpf => '000.000.000-00',
            self::Cnpj => '00.000.000/0000-00 ou 12.ABC.345/01DE-35',
            self::Email => 'financeiro@empresa.com.br',
            self::Telefone => '+55 (11) 91234-5678',
            self::Aleatoria => '123e4567-e89b-42d3-a456-426614174000',
        };
    }

    /**
     * Forma canônica gravada no banco: CPF só com dígitos, CNPJ sem máscara e em
     * maiúsculas, e-mail em minúsculas, telefone em E.164 (+55DDDNÚMERO) e
     * chave aleatória (UUID) em minúsculas.
     */
    public function normalizar(string $chave): string
    {
        $chave = trim($chave);

        return match ($this) {
            self::Cpf => (string) preg_replace('/\D/', '', $chave),
            self::Cnpj => Cnpj::normalizar($chave),
            self::Email => mb_strtolower($chave),
            self::Telefone => self::normalizarTelefone($chave),
            self::Aleatoria => strtolower($chave),
        };
    }

    /**
     * Valida a chave já normalizada.
     */
    public function valida(string $chave): bool
    {
        return match ($this) {
            self::Cpf => self::cpfValido($chave),
            self::Cnpj => Cnpj::valido($chave),
            // 77 caracteres é o limite de chave e-mail no DICT.
            self::Email => mb_strlen($chave) <= 77 && filter_var($chave, FILTER_VALIDATE_EMAIL) !== false,
            // +55, DDD (11 a 99, sem zero) e número de 8 dígitos (fixo) ou 9 começando com 9 (celular).
            self::Telefone => preg_match('/^\+55[1-9][1-9](9\d{8}|[2-5]\d{7})$/', $chave) === 1,
            self::Aleatoria => preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $chave) === 1,
        };
    }

    private static function normalizarTelefone(string $chave): string
    {
        $digitos = (string) preg_replace('/\D/', '', $chave);

        // Sem o código do país (DDD + número, 10 ou 11 dígitos), assume +55.
        if (! str_starts_with($chave, '+') && in_array(strlen($digitos), [10, 11], true)) {
            $digitos = '55'.$digitos;
        }

        return '+'.$digitos;
    }

    private static function cpfValido(string $cpf): bool
    {
        if (preg_match('/^\d{11}$/', $cpf) !== 1 || count(array_unique(str_split($cpf))) === 1) {
            return false;
        }

        for ($posicao = 9; $posicao < 11; $posicao++) {
            $soma = 0;

            for ($i = 0; $i < $posicao; $i++) {
                $soma += (int) $cpf[$i] * ($posicao + 1 - $i);
            }

            $dv = ($soma * 10) % 11 % 10;

            if ((int) $cpf[$posicao] !== $dv) {
                return false;
            }
        }

        return true;
    }
}
