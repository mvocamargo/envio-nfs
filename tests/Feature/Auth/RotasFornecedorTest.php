<?php

use Illuminate\Support\Facades\Artisan;

it('não expõe rotas de senha, cadastro nem reset para o fornecedor', function () {
    Artisan::call('route:list', ['--json' => true]);

    /** @var list<array{uri: string, name: string|null, action: string}> $rotas */
    $rotas = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($rotas)->not->toBeEmpty();

    $proibidas = collect($rotas)->filter(fn (array $rota) => preg_match(
        '/password|senha|register|cadastr|reset|forgot|esqueci|confirm/i',
        $rota['uri'].' '.($rota['name'] ?? '').' '.$rota['action'],
    ) === 1);

    expect($proibidas->all())->toBe([]);
});

it('registra as rotas de login com Google, logout e área do fornecedor', function () {
    Artisan::call('route:list', ['--json' => true]);

    /** @var list<array{uri: string, name: string|null, action: string}> $rotas */
    $rotas = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $nomes = array_column($rotas, 'name');

    expect($nomes)->toContain('login', 'auth.google.redirect', 'auth.google.callback', 'logout', 'fornecedor.inicio');
});
