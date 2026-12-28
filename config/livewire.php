<?php

/*
|--------------------------------------------------------------------------
| Livewire
|--------------------------------------------------------------------------
|
| Só as chaves que o portal muda. As demais vêm do pacote (o Livewire faz o
| merge desta configuração com a dele).
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Upload temporário (A9, A18)
    |--------------------------------------------------------------------------
    |
    | Só PDF de até FATURAMENTO_MAX_MB_POR_PDF (10 MB). A pasta temporária fica
    | num disco privado: o "local" (storage/app/private) ou o bucket S3, que é
    | privado e apaga `livewire-tmp/` em 1 dia. Nunca use o disco "public".
    |
    */

    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK', env('FILESYSTEM_DISK', 'local')),
        'rules' => ['required', 'file', 'mimes:pdf', 'max:'.((int) env('FATURAMENTO_MAX_MB_POR_PDF', 10) * 1024)],
        'directory' => 'livewire-tmp',
        'middleware' => 'throttle:30,1',
        'preview_mimes' => [],
        'max_upload_time' => 10,
        'cleanup' => true,
    ],

];
