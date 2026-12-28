<?php

namespace App\Services\Envios;

use Illuminate\Http\UploadedFile;

/**
 * Uma NF já validada, pronta para gravar.
 */
final readonly class NotaDoEnvio
{
    /**
     * @param  list<UploadedFile>  $arquivos
     */
    public function __construct(
        public string $numero,
        public int $centavos,
        public array $arquivos,
    ) {}
}
