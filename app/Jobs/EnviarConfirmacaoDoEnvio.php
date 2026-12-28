<?php

namespace App\Jobs;

use App\Mail\EnvioConfirmado;
use App\Models\Submission;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Envia o e-mail de confirmação de um envio (CA3).
 *
 * - Entra na fila só depois do commit da transação que gravou o envio
 *   (`afterCommit`): se o envio não for gravado, nenhum e-mail sai.
 * - Na hospedagem a fila (`database`) é esvaziada pelo cron (T6a), então o
 *   job não guarda nada em memória entre tentativas: o envio é relido do
 *   banco a cada tentativa e a situação fica gravada nele (A13).
 * - 3 tentativas, com 1 min e 5 min de espera. No sucesso grava
 *   `email_sent_at`; na falha final, `email_failed_at` e `email_last_error`.
 *   `email_attempts` conta todas as tentativas. A falha do e-mail não mexe
 *   no envio, que continua válido.
 * - Com `reenvio: true` (ação "Reenviar e-mail" do painel, T5c) envia de novo
 *   mesmo que um e-mail já tenha saído.
 */
class EnviarConfirmacaoDoEnvio implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Segundos por tentativa; menor que o `retry_after` da fila (90 s). */
    public int $timeout = 60;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Submission $envio, public bool $reenvio = false)
    {
        $this->afterCommit();
    }

    /**
     * Espera antes da 2ª e da 3ª tentativa, em segundos.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(): void
    {
        $envio = $this->envio;

        // Uma nova execução (ex.: job duplicado) não manda o e-mail duas vezes.
        if ($envio->email_sent_at !== null && ! $this->reenvio) {
            return;
        }

        $envio->increment('email_attempts');

        try {
            Mail::to($envio->user->email)->send(new EnvioConfirmado($envio));
        } catch (Throwable $erro) {
            $envio->forceFill(['email_last_error' => self::resumo($erro)])->save();

            throw $erro;
        }

        $envio->forceFill([
            'email_sent_at' => now(),
            'email_failed_at' => null,
            'email_last_error' => null,
        ])->save();
    }

    /**
     * Chamado pela fila depois da última tentativa (ou de um timeout).
     */
    public function failed(?Throwable $erro): void
    {
        $dados = ['email_failed_at' => now()];
        if ($erro !== null) {
            $dados['email_last_error'] = self::resumo($erro);
        }

        Submission::query()->whereKey($this->envio->getKey())->update($dados);

        Log::error('E-mail de confirmação do envio não foi enviado.', [
            'submission_id' => $this->envio->getKey(),
            'protocol' => $this->envio->protocol,
            'erro' => $erro === null ? null : $erro::class,
        ]);
    }

    private static function resumo(Throwable $erro): string
    {
        return Str::limit(class_basename($erro).': '.$erro->getMessage(), 1000);
    }
}
