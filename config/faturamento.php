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

    // Envios confirmados por fornecedor a cada hora (A6).
    'envios_por_hora' => (int) env('FATURAMENTO_ENVIOS_POR_HORA', 10),

    /*
    |--------------------------------------------------------------------------
    | Armazenamento dos PDFs (A5, A8)
    |--------------------------------------------------------------------------
    |
    | Os PDFs vão para `{prefixo}/{ano}/{mes}/{uuid do envio}/{uuid do arquivo}.pdf`,
    | com o ano e o mês de referência do envio. O bucket é privado; o download
    | é sempre por URL assinada, com validade curta e `Content-Disposition:
    | attachment`.
    |
    */

    'armazenamento' => [
        'disco' => env('FATURAMENTO_DISCO', 's3'),
        'prefixo' => trim((string) env('FATURAMENTO_PREFIXO', 'invoices'), '/'),
        'minutos_url_download' => (int) env('FATURAMENTO_MINUTOS_URL_DOWNLOAD', 5),
        // Objetos mais novos que isso não entram na lista de órfãos (envio em andamento).
        'horas_para_orfao' => (int) env('FATURAMENTO_HORAS_PARA_ORFAO', 24),
    ],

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

    /*
    |--------------------------------------------------------------------------
    | Exportação de envios pelo painel (T5c, A14)
    |--------------------------------------------------------------------------
    |
    | A exportação roda na própria requisição (volume pequeno). O arquivo fica
    | no disco privado e é apagado pelo `painel:limpar-exportacoes` depois de
    | `horas_validade` horas.
    |
    */

    'exportacoes' => [
        'disco' => env('FATURAMENTO_EXPORTACOES_DISCO', 'local'),
        'pasta' => 'exportacoes',
        'horas_validade' => (int) env('FATURAMENTO_EXPORTACOES_HORAS', 24),
    ],

];
