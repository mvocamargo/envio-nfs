<?php

namespace App\Console\Commands;

use App\Models\SubmissionFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Lista objetos do bucket que não pertencem a nenhum envio gravado (por
 * exemplo, quando a compensação do A5 falhou). Só lista; não apaga nada.
 */
class ListarArquivosOrfaos extends Command
{
    protected $signature = 'faturamento:orfaos';

    protected $description = 'Lista PDFs no armazenamento que não pertencem a nenhum envio gravado';

    public function handle(): int
    {
        $disco = (string) config('faturamento.armazenamento.disco');
        $prefixo = (string) config('faturamento.armazenamento.prefixo');
        $limite = now()->subHours((int) config('faturamento.armazenamento.horas_para_orfao'))->getTimestamp();
        $storage = Storage::disk($disco);

        $orfaos = [];
        foreach (array_chunk($storage->allFiles($prefixo), 500) as $lote) {
            $conhecidos = SubmissionFile::query()->whereIn('path', $lote)->pluck('path')->flip();

            foreach ($lote as $path) {
                if (! $conhecidos->has($path) && $storage->lastModified($path) <= $limite) {
                    $orfaos[] = $path;
                }
            }
        }

        if ($orfaos === []) {
            $this->info("Nenhum objeto órfão em {$disco}:{$prefixo}/.");

            return self::SUCCESS;
        }

        $this->warn(count($orfaos)." objeto(s) órfão(s) em {$disco}:{$prefixo}/:");
        $this->table(['Objeto'], array_map(fn (string $path) => [$path], $orfaos));

        Log::warning('Objetos órfãos no armazenamento dos envios.', [
            'disco' => $disco,
            'quantidade' => count($orfaos),
            'objetos' => array_slice($orfaos, 0, 100),
        ]);

        return self::SUCCESS;
    }
}
