<?php

namespace App\Services\Envios;

/**
 * Arquivo gerado pela exportação de envios, no disco privado.
 */
final readonly class ArquivoExportado
{
    public function __construct(
        public string $disco,
        public string $path,
        public string $nome,
        public string $formato,
        public int $notas,
        public int $envios,
    ) {}
}
