<?php

use App\Enums\PixKeyType;
use App\Support\Mascara;

it('mascara agência e conta deixando só o final', function () {
    expect(Mascara::agencia('1234'))->toBe('••34')
        ->and(Mascara::agencia('12'))->toBe('••')
        ->and(Mascara::conta('98765-4'))->toBe('••••5-4')
        ->and(Mascara::conta('12'))->toBe('••');
});

it('mascara a chave Pix de cada tipo', function (PixKeyType $tipo, string $chave, string $esperado) {
    expect(Mascara::pix($tipo, $chave))->toBe($esperado)
        ->and(Mascara::pix($tipo, $chave))->not->toContain($chave);
})->with([
    'CPF (padrão do Banco Central)' => [PixKeyType::Cpf, '12345678909', '•••.456.789-••'],
    'CNPJ' => [PixKeyType::Cnpj, '11222333000181', '••••0181'],
    'e-mail' => [PixKeyType::Email, 'financeiro@fornecedora.com.br', 'fi••••@fornecedora.com.br'],
    'e-mail com usuário curto' => [PixKeyType::Email, 'ab@x.com', 'a••••@x.com'],
    'e-mail com usuário de 1 letra' => [PixKeyType::Email, 'a@x.com', '••••@x.com'],
    'telefone' => [PixKeyType::Telefone, '+5511912345678', '••••5678'],
    'chave aleatória' => [PixKeyType::Aleatoria, '123e4567-e89b-42d3-a456-426614174000', '••••4000'],
]);

it('não revela nada de valores curtos demais', function () {
    expect(Mascara::curta('abc'))->toBe('•••')
        ->and(Mascara::final('', 3))->toBe('');
});
