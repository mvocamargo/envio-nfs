<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

it('usa locale pt_BR e fuso America/Sao_Paulo', function () {
    expect(config('app.locale'))->toBe('pt_BR')
        ->and(config('app.timezone'))->toBe('America/Sao_Paulo')
        ->and(now()->getTimezone()->getName())->toBe('America/Sao_Paulo');
});

it('traduz mensagens de validação para pt_BR', function () {
    $validator = Validator::make(['name' => ''], ['name' => 'required']);

    expect($validator->errors()->first('name'))->toBe('O campo nome é obrigatório.');
});

it('usa a fila database por padrão', function () {
    // phpunit.xml força QUEUE_CONNECTION=sync nos testes; aqui conferimos o padrão real.
    $queue = require config_path('queue.php');

    expect(file_get_contents(base_path('.env.example')))->toContain('QUEUE_CONNECTION=database')
        ->and($queue['connections']['database']['driver'])->toBe('database')
        ->and(Schema::hasTable('jobs'))->toBeTrue()
        ->and(Schema::hasTable('failed_jobs'))->toBeTrue();
});

it('define os limites de faturamento', function () {
    expect(config('faturamento'))->toMatchArray([
        'max_nfs_por_envio' => 5,
        'max_pdfs_por_envio' => 5,
        'max_mb_por_pdf' => 10,
        'dominio_permitido' => 'agenciavisia.com.br',
    ]);
});
