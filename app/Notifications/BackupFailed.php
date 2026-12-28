<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerta para o e-mail técnico (BACKUP_ALERT_EMAIL) quando o backup diário falha.
 * Enviado na hora (sem fila): se o problema for o banco, a fila também pode estar parada.
 */
class BackupFailed extends Notification
{
    public function __construct(public readonly string $reason) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $env = (string) config('app.env');

        return (new MailMessage)
            ->error()
            ->subject("[{$env}] Falha no backup do banco · ".config('app.name'))
            ->line("O backup diário do banco ({$env}) falhou em ".now()->format('d/m/Y H:i').'.')
            ->line('Motivo: '.$this->reason)
            ->line('Veja o log (storage/logs) e siga docs/runbook.md, seção "Backup falhou".');
    }
}
