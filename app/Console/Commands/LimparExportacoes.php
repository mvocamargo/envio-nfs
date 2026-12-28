<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Apaga as exportações de envios do painel mais velhas que o prazo de
 * validade (24 h por padrão, A14).
 */
class LimparExportacoes extends Command
{
    protected $signature = 'painel:limpar-exportacoes';

    protected $description = 'Apaga do disco privado as exportações de envios que já expiraram';

    public function handle(): int
    {
        $storage = Storage::disk((string) config('faturamento.exportacoes.disco'));
        $limite = now()->subHours((int) config('faturamento.exportacoes.horas_validade'))->getTimestamp();

        $apagados = 0;
        foreach ($storage->files((string) config('faturamento.exportacoes.pasta')) as $arquivo) {
            if ($storage->lastModified($arquivo) <= $limite) {
                $storage->delete($arquivo);
                $apagados++;
            }
        }

        $this->info("{$apagados} exportação(ões) expirada(s) apagada(s).");

        return self::SUCCESS;
    }
}
