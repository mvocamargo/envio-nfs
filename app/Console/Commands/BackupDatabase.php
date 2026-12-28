<?php

namespace App\Console\Commands;

use App\Notifications\BackupFailed;
use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Backup diário do banco para o S3 privado (A18). Agendado em routes/console.php.
 * Se falhar: log `critical` e e-mail para BACKUP_ALERT_EMAIL; o comando sai com erro.
 */
class BackupDatabase extends Command
{
    protected $signature = 'backup:database';

    protected $description = 'Gera o dump do banco e envia para backups/ no S3 (A18)';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $result = $backup->run();
        } catch (Throwable $e) {
            $this->notifyFailure($e->getMessage());
            $this->error('Backup falhou: '.$e->getMessage());

            return self::FAILURE;
        }

        Log::info('backup do banco concluído', $result);
        $this->info("Backup enviado: {$result['path']} (".$result['bytes'].' bytes).');

        return self::SUCCESS;
    }

    private function notifyFailure(string $reason): void
    {
        Log::critical('backup do banco falhou', ['reason' => $reason]);

        $email = config('backup.alert_email');

        if (! is_string($email) || $email === '') {
            Log::warning('BACKUP_ALERT_EMAIL vazio: o alerta de backup ficou só no log.');

            return;
        }

        try {
            Notification::route('mail', $email)->notifyNow(new BackupFailed($reason));
        } catch (Throwable $e) {
            Log::critical('não foi possível enviar o alerta de backup por e-mail', ['error' => $e->getMessage()]);
        }
    }
}
