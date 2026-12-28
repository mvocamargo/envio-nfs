<?php

use App\Enums\PixKeyType;

it('normaliza e valida chaves válidas de cada tipo', function (PixKeyType $tipo, string $entrada, string $normalizada) {
    expect($tipo->normalizar($entrada))->toBe($normalizada)
        ->and($tipo->valida($normalizada))->toBeTrue();
})->with([
    'CPF com máscara' => [PixKeyType::Cpf, '529.982.247-25', '52998224725'],
    'CNPJ numérico' => [PixKeyType::Cnpj, '11.222.333/0001-81', '11222333000181'],
    'CNPJ alfanumérico' => [PixKeyType::Cnpj, '12.abc.345/01de-35', '12ABC34501DE35'],
    'e-mail' => [PixKeyType::Email, ' Financeiro@Empresa.com.br ', 'financeiro@empresa.com.br'],
    'celular com +55' => [PixKeyType::Telefone, '+55 (11) 91234-5678', '+5511912345678'],
    'celular sem +55' => [PixKeyType::Telefone, '(21) 98765-4321', '+5521987654321'],
    'fixo' => [PixKeyType::Telefone, '+55 11 3456-7890', '+551134567890'],
    'aleatória' => [PixKeyType::Aleatoria, '123E4567-E89B-42D3-A456-426614174000', '123e4567-e89b-42d3-a456-426614174000'],
]);

it('recusa chaves inválidas para o tipo', function (PixKeyType $tipo, string $entrada) {
    expect($tipo->valida($tipo->normalizar($entrada)))->toBeFalse();
})->with([
    'CPF com DV errado' => [PixKeyType::Cpf, '529.982.247-26'],
    'CPF repetido' => [PixKeyType::Cpf, '111.111.111-11'],
    'CPF curto' => [PixKeyType::Cpf, '5299822472'],
    'CNPJ com DV errado' => [PixKeyType::Cnpj, '11.222.333/0001-82'],
    'e-mail sem domínio' => [PixKeyType::Email, 'financeiro@'],
    'e-mail longo demais' => [PixKeyType::Email, str_repeat('a', 70).'@exemplo.com'],
    'telefone sem DDD' => [PixKeyType::Telefone, '91234-5678'],
    'telefone de outro país' => [PixKeyType::Telefone, '+1 415 555 2671'],
    'DDD com zero' => [PixKeyType::Telefone, '+55 (01) 91234-5678'],
    'celular de 9 dígitos sem 9 na frente' => [PixKeyType::Telefone, '+55 (11) 81234-5678'],
    'aleatória sem hífens' => [PixKeyType::Aleatoria, '123e4567e89b42d3a456426614174000'],
    'aleatória curta' => [PixKeyType::Aleatoria, '123e4567-e89b-42d3-a456-42661417400'],
    'CPF no tipo aleatória' => [PixKeyType::Aleatoria, '52998224725'],
]);
