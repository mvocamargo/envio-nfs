<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * Tentativa de login com Google recusada pela validação do servidor (A3).
 */
class LoginRecusado extends RuntimeException
{
    public const HD_AUSENTE = 'hd_ausente';

    public const HD_INVALIDO = 'hd_invalido';

    public const EMAIL_NAO_VERIFICADO = 'email_nao_verificado';

    public const EMAIL_FORA_DO_DOMINIO = 'email_fora_do_dominio';

    public const EMAIL_EM_USO = 'email_em_uso';

    public const FALHA_OAUTH = 'falha_oauth';

    public function __construct(
        public readonly string $motivo,
        public readonly ?string $email = null,
        public readonly ?string $hd = null,
    ) {
        parent::__construct("Login com Google recusado: {$motivo}.");
    }

    /**
     * Mensagem exibida ao usuário, em pt-BR.
     */
    public function mensagem(): string
    {
        $dominio = config('faturamento.dominio_permitido');

        return match ($this->motivo) {
            self::HD_AUSENTE, self::HD_INVALIDO, self::EMAIL_FORA_DO_DOMINIO => "Acesso permitido apenas para contas Google Workspace @{$dominio}. Entre com a sua conta da agência.",
            self::EMAIL_NAO_VERIFICADO => 'O seu e-mail ainda não foi verificado pelo Google. Verifique a conta e tente de novo.',
            self::EMAIL_EM_USO => 'Este e-mail já está vinculado a outra conta. Fale com o administrador do portal.',
            default => 'Não foi possível concluir o login com o Google. Tente novamente.',
        };
    }
}
