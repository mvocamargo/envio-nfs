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

];
