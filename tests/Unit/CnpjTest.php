<?php

use App\Support\Cnpj;

it('aceita CNPJ numérico (antigo) válido, com ou sem máscara', function (string $cnpj) {
    expect(Cnpj::valido($cnpj))->toBeTrue();
})->with([
    '11.222.333/0001-81',
    '11222333000181',
    ' 11.222.333/0001-81 ',
]);

it('aceita CNPJ alfanumérico válido, em maiúsculas ou minúsculas', function (string $cnpj) {
    expect(Cnpj::valido($cnpj))->toBeTrue();
})->with([
    'exemplo da Receita com máscara' => '12.ABC.345/01DE-35',
    'sem máscara' => '12ABC34501DE35',
    'minúsculas' => '12.abc.345/01de-35',
]);

it('recusa DV inválido', function (string $cnpj) {
    expect(Cnpj::valido($cnpj))->toBeFalse();
})->with([
    'numérico, 1º DV errado' => '11.222.333/0001-91',
    'numérico, 2º DV errado' => '11.222.333/0001-80',
    'alfanumérico, DV errado' => '12.ABC.345/01DE-36',
]);

it('recusa formatos inválidos', function (string $cnpj) {
    expect(Cnpj::valido($cnpj))->toBeFalse();
})->with([
    'vazio' => '',
    'curto' => '1122233300018',
    'longo' => '112223330001811',
    'letra no DV' => '12ABC34501DE3A',
    'caractere especial' => '12ABC345*1DE35',
    'sequência repetida' => '00000000000000',
    'sequência repetida com máscara' => '11.111.111/1111-11',
]);

it('normaliza tirando a máscara e passando para maiúsculas', function () {
    expect(Cnpj::normalizar(' 12.abc.345/01de-35 '))->toBe('12ABC34501DE35')
        ->and(Cnpj::normalizar('11.222.333/0001-81'))->toBe('11222333000181');
});

it('formata com a máscara, inclusive o alfanumérico', function () {
    expect(Cnpj::formatar('12abc34501de35'))->toBe('12.ABC.345/01DE-35')
        ->and(Cnpj::formatar('11222333000181'))->toBe('11.222.333/0001-81');
});

it('calcula os dígitos verificadores', function () {
    expect(Cnpj::digitosVerificadores('12ABC34501DE'))->toBe('35')
        ->and(Cnpj::digitosVerificadores('112223330001'))->toBe('81');
});
