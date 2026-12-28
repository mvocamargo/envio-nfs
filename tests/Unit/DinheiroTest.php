<?php

use App\Support\Dinheiro;
use App\Support\NumeroNota;

it('converte o valor com máscara brasileira em centavos', function (string $texto, ?int $centavos) {
    expect(Dinheiro::deTexto($texto))->toBe($centavos);
})->with([
    ['1.234,56', 123456],
    ['1234,56', 123456],
    ['R$ 1.234,56', 123456],
    ['0,01', 1],
    ['0,5', 50],
    ['10', 1000],
    ['999.999.999,99', 99999999999],
    ['-10,00', -1000],
    ['0', 0],
    ['', null],
    ['abc', null],
    ['1,234.56', null],
    ['10,999', null],
    ['1.23,00', null],
    ['1.2.3', null],
]);

it('converte entre centavos, DECIMAL e texto sem perder precisão', function () {
    expect(Dinheiro::decimal(123456))->toBe('1234.56')
        ->and(Dinheiro::decimal(5))->toBe('0.05')
        ->and(Dinheiro::centavos('1234.56'))->toBe(123456)
        ->and(Dinheiro::centavos('0.10'))->toBe(10)
        ->and(Dinheiro::centavos('99999999999.99'))->toBe(9999999999999)
        ->and(Dinheiro::formatar(123456789))->toBe('R$ 1.234.567,89')
        ->and(Dinheiro::formatar(7))->toBe('R$ 0,07');
});

it('normaliza o número da NF sem diferenciar maiúsculas e espaços', function () {
    expect(NumeroNota::normalizar(' ab 12 '))->toBe('AB12')
        ->and(NumeroNota::normalizar('AB12'))->toBe('AB12')
        ->and(NumeroNota::limpar("  1  /  2 \t"))->toBe('1 / 2');
});
