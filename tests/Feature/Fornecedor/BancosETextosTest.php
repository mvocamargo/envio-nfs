<?php

use App\Support\Bancos;
use App\Support\TextoVersionado;

it('tem a lista de bancos com código COMPE e ISPB válidos e sem repetição', function () {
    $bancos = Bancos::todos();

    expect($bancos)->not->toBeEmpty();

    foreach ($bancos as $banco) {
        expect($banco['compe'])->toMatch('/^\d{3}$/')
            ->and($banco['ispb'])->toMatch('/^\d{8}$/')
            ->and($banco['nome'])->not->toBeEmpty();
    }

    expect(array_unique(array_column($bancos, 'compe')))->toHaveCount(count($bancos));
});

it('resolve o banco escolhido na lista, pelo código ou pelo nome', function (string $entrada) {
    expect(Bancos::resolver($entrada))->toBe([
        'bank_code' => '341',
        'bank_ispb' => '60701190',
        'bank_name' => 'Itaú Unibanco',
    ]);
})->with([
    'opção da lista' => '341 · Itaú Unibanco',
    'só o código' => '341',
    'código com zero' => '0341',
    'código e hífen' => '341 - Itau',
    'nome sem acento' => 'itau unibanco',
]);

it('aceita banco fora da lista como texto livre', function () {
    expect(Bancos::resolver('  Cooperativa   Regional X '))->toBe([
        'bank_code' => null,
        'bank_ispb' => null,
        'bank_name' => 'Cooperativa Regional X',
    ]);

    expect(Bancos::resolver('999 · Banco Inexistente')['bank_code'])->toBeNull();
});

it('lê a versão e o texto dos arquivos legais versionados', function () {
    $aviso = TextoVersionado::avisoPrivacidade();
    $declaracao = TextoVersionado::declaracaoTitularidade();

    expect($aviso->versao)->not->toBeEmpty()
        ->and($aviso->markdown)->toContain('Aviso de privacidade')
        ->and((string) $aviso->html())->toContain('<h1>')
        ->and($declaracao->versao)->not->toBeEmpty()
        ->and($declaracao->markdown)->toContain('CNPJ');
});

it('falha se o arquivo legal não declarar a versão', function () {
    $arquivo = tempnam(sys_get_temp_dir(), 'aviso');
    file_put_contents($arquivo, "# Sem cabeçalho\n");

    expect(fn () => TextoVersionado::carregar($arquivo))->toThrow(RuntimeException::class);

    unlink($arquivo);
});
