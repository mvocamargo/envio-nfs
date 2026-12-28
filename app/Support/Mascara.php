<?php

namespace App\Support;

use App\Enums\PixKeyType;

/**
 * Mascara dados bancários para mostrar fora do portal (e-mail): fica visível
 * só o suficiente para o fornecedor reconhecer a conta e a chave Pix.
 */
final class Mascara
{
    public const PONTO = '•';

    /**
     * Esconde tudo menos os últimos `$visiveis` caracteres. Textos curtos
     * demais ficam inteiros escondidos.
     */
    public static function final(string $valor, int $visiveis): string
    {
        $tamanho = mb_strlen($valor);

        return $tamanho <= $visiveis
            ? str_repeat(self::PONTO, $tamanho)
            : str_repeat(self::PONTO, $tamanho - $visiveis).mb_substr($valor, -$visiveis);
    }

    /** Agência: só os 2 últimos dígitos (ex.: "••34"). */
    public static function agencia(string $agencia): string
    {
        return self::final($agencia, 2);
    }

    /** Conta: só os 3 últimos caracteres (ex.: "•••89-0"). */
    public static function conta(string $conta): string
    {
        return self::final($conta, 3);
    }

    /**
     * Chave Pix já normalizada (ver {@see PixKeyType::normalizar()}).
     */
    public static function pix(PixKeyType $tipo, string $chave): string
    {
        return match ($tipo) {
            // Padrão do Banco Central: ***.456.789-**.
            PixKeyType::Cpf => strlen($chave) === 11
                ? '•••.'.substr($chave, 3, 3).'.'.substr($chave, 6, 3).'-••'
                : self::curta($chave),
            PixKeyType::Email => self::email($chave),
            PixKeyType::Telefone, PixKeyType::Cnpj, PixKeyType::Aleatoria => self::curta($chave),
        };
    }

    /**
     * Quatro pontos e os 4 últimos caracteres, sem revelar o tamanho
     * (ex.: "••••0000" para uma chave aleatória de 36 caracteres).
     */
    public static function curta(string $valor): string
    {
        return mb_strlen($valor) <= 4
            ? str_repeat(self::PONTO, mb_strlen($valor))
            : str_repeat(self::PONTO, 4).mb_substr($valor, -4);
    }

    /** E-mail: 2 primeiros caracteres do usuário e o domínio (ex.: "fi••••@empresa.com.br"). */
    public static function email(string $email): string
    {
        $arroba = mb_strrpos($email, '@');
        if ($arroba === false) {
            return self::curta($email);
        }

        $usuario = mb_substr($email, 0, $arroba);
        $dominio = mb_substr($email, $arroba);
        $visiveis = min(2, max(mb_strlen($usuario) - 1, 0));

        return mb_substr($usuario, 0, $visiveis).str_repeat(self::PONTO, 4).$dominio;
    }
}
