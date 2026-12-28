<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

use function Laravel\Prompts\password;

/**
 * Restaura um backup num banco VAZIO (teste de restauração, A12). Nunca grava no
 * banco do app: para voltar a produção a partir de um backup, restaure num banco
 * novo e troque o DB_DATABASE do .env (docs/runbook.md).
 */
class RestoreDatabase extends Command
{
    protected $signature = 'backup:restore
                            {path? : Caminho do backup no disco (ex.: backups/production/2027/01/...sql.gz)}
                            {--database= : Banco vazio de destino}
                            {--latest : Usa o backup mais recente}
                            {--from-env= : Ambiente do backup com --latest (padrão: o atual)}
                            {--username= : Usuário MySQL do banco de destino (a senha é pedida)}';

    protected $description = 'Restaura um backup do S3 num banco vazio e confere as tabelas (A12)';

    public function handle(DatabaseBackup $backup): int
    {
        $database = (string) $this->option('database');

        if ($database === '') {
            $this->error('Informe --database com um banco vazio.');

            return self::FAILURE;
        }

        $path = $this->argument('path');

        if (! is_string($path) || $path === '') {
            $path = $this->option('latest') ? $backup->latest($this->option('from-env') ?: null) : null;
        }

        if (! is_string($path) || $path === '') {
            $this->error('Informe o caminho do backup ou use --latest (nenhum backup encontrado).');

            return self::FAILURE;
        }

        $credentials = [];

        if ($username = $this->option('username')) {
            $credentials = ['username' => (string) $username, 'password' => password('Senha do usuário '.$username)];
        }

        $this->line("Restaurando {$path} em {$database}...");

        try {
            $result = $backup->restore($path, $database, $credentials);
        } catch (Throwable $e) {
            $this->error('Restauração falhou: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Restaurado em {$result['database']}: {$result['tables']} tabelas, {$result['migrations']} migrações registradas.");

        return self::SUCCESS;
    }
}
