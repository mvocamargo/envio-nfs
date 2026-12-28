<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Texto legal num arquivo Markdown versionado em resources/legal.
 *
 * O arquivo começa com um cabeçalho que declara a versão:
 *
 *     ---
 *     versao: 2027-01-08
 *     ---
 *
 * Trocar o texto exige trocar a versão; é a versão gravada no aceite que diz
 * se o usuário precisa aceitar de novo.
 */
final class TextoVersionado
{
    private function __construct(
        public readonly string $versao,
        public readonly string $markdown,
    ) {}

    public static function avisoPrivacidade(): self
    {
        return self::carregar((string) config('faturamento.aviso_privacidade.arquivo'));
    }

    public static function declaracaoTitularidade(): self
    {
        return self::carregar((string) config('faturamento.declaracao_titularidade.arquivo'));
    }

    public static function carregar(string $caminho): self
    {
        $conteudo = @file_get_contents($caminho);

        if ($conteudo === false) {
            throw new RuntimeException("Texto legal não encontrado: {$caminho}");
        }

        if (preg_match('/\A---\R(.*?)\R---\R(.*)\z/s', $conteudo, $m) !== 1
            || preg_match('/^versao:\s*(\S+)\s*$/m', $m[1], $versao) !== 1) {
            throw new RuntimeException("Texto legal sem cabeçalho de versão: {$caminho}");
        }

        return new self($versao[1], trim($m[2]));
    }

    public function html(): HtmlString
    {
        return new HtmlString(Str::markdown($this->markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]));
    }
}
