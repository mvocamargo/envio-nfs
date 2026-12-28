<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Limites de envio
    |--------------------------------------------------------------------------
    |
    | Limites aplicados a cada envio de faturamento feito pelo fornecedor.
    |
    */

    'max_nfs_por_envio' => (int) env('FATURAMENTO_MAX_NFS_POR_ENVIO', 5),

    'max_pdfs_por_envio' => (int) env('FATURAMENTO_MAX_PDFS_POR_ENVIO', 5),

    'max_mb_por_pdf' => (int) env('FATURAMENTO_MAX_MB_POR_PDF', 10),

    /*
    |--------------------------------------------------------------------------
    | Domínio permitido
    |--------------------------------------------------------------------------
    |
    | Domínio de e-mail aceito para os usuários internos da agência.
    |
    */

    'dominio_permitido' => env('FATURAMENTO_DOMINIO_PERMITIDO', 'agenciavisia.com.br'),

    /*
    |--------------------------------------------------------------------------
    | Aviso de privacidade (H3)
    |--------------------------------------------------------------------------
    |
    | Texto versionado em resources/legal/aviso-privacidade.md. Quando ligado,
    | o fornecedor precisa aceitar a versão atual antes de usar o portal; uma
    | nova versão do texto pede novo aceite. Pode ser desligado se o texto
    | definitivo atrasar.
    |
    */

    'aviso_privacidade' => [
        'ativo' => (bool) env('FATURAMENTO_AVISO_PRIVACIDADE_ATIVO', true),
        'arquivo' => resource_path('legal/aviso-privacidade.md'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Declaração de titularidade da conta (A16)
    |--------------------------------------------------------------------------
    */

    'declaracao_titularidade' => [
        'arquivo' => resource_path('legal/declaracao-titularidade.md'),
    ],

];
