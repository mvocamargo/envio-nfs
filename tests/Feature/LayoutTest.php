<?php

use function Pest\Laravel\withoutVite;

it('renderiza a página inicial com o layout base em pt-BR', function () {
    withoutVite()
        ->get('/')
        ->assertOk()
        ->assertSee('<html lang="pt-BR"', false)
        ->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1"', false)
        ->assertSee('Envie suas notas fiscais');
});
