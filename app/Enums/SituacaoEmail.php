<?php

namespace App\Enums;

use App\Models\Submission;
use Illuminate\Database\Eloquent\Builder;

/**
 * Situação do e-mail de confirmação de um envio, lida das colunas que o job
 * da T4 (`EnviarConfirmacaoDoEnvio`) grava no envio (A13).
 *
 * - Enviado: `email_sent_at` preenchido e sem falha depois dele.
 * - Falhou: a última tentativa terminou em falha (`email_failed_at` mais
 *   recente que `email_sent_at`). Vale também para um reenvio que falhou
 *   depois de um e-mail que já tinha saído.
 * - Tentando: já houve tentativa, sem sucesso nem falha final ainda.
 * - Na fila: nenhuma tentativa ainda.
 */
enum SituacaoEmail: string
{
    case Enviado = 'enviado';
    case Falhou = 'falhou';
    case Tentando = 'tentando';
    case NaFila = 'na_fila';

    public static function doEnvio(Submission $envio): self
    {
        $enviado = $envio->email_sent_at;
        $falhou = $envio->email_failed_at;

        if ($falhou !== null && ($enviado === null || $falhou->greaterThan($enviado))) {
            return self::Falhou;
        }

        if ($enviado !== null) {
            return self::Enviado;
        }

        return $envio->email_attempts > 0 ? self::Tentando : self::NaFila;
    }

    /**
     * Restringe a consulta aos envios nesta situação (mesma regra de `doEnvio`).
     *
     * @param  Builder<Submission>  $query
     * @return Builder<Submission>
     */
    public function filtrar(Builder $query): Builder
    {
        return match ($this) {
            self::Falhou => $query->whereNotNull('email_failed_at')
                ->where(fn (Builder $q) => $q->whereNull('email_sent_at')->orWhereColumn('email_failed_at', '>', 'email_sent_at')),
            self::Enviado => $query->whereNotNull('email_sent_at')
                ->where(fn (Builder $q) => $q->whereNull('email_failed_at')->orWhereColumn('email_failed_at', '<=', 'email_sent_at')),
            self::Tentando => $query->whereNull('email_sent_at')->whereNull('email_failed_at')->where('email_attempts', '>', 0),
            self::NaFila => $query->whereNull('email_sent_at')->whereNull('email_failed_at')->where('email_attempts', 0),
        };
    }

    public function rotulo(): string
    {
        return match ($this) {
            self::Enviado => 'Enviado',
            self::Falhou => 'Falhou',
            self::Tentando => 'Tentando',
            self::NaFila => 'Na fila',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::Enviado => 'success',
            self::Falhou => 'danger',
            self::Tentando => 'warning',
            self::NaFila => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        $opcoes = [];
        foreach (self::cases() as $caso) {
            $opcoes[$caso->value] = $caso->rotulo();
        }

        return $opcoes;
    }
}
