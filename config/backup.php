<?php

/*
|--------------------------------------------------------------------------
| Backup próprio do banco (A18 / A12)
|--------------------------------------------------------------------------
|
| `php artisan backup:database` (agendado todo dia no routes/console.php) faz
| um mysqldump da conexão padrão, comprime com gzip e envia para
| `<prefix>/<APP_ENV>/AAAA/MM/` no disco abaixo (S3 privado em staging e
| produção). A retenção de 30 dias é feita pelo ciclo de vida do bucket, não
| pelo app: a política IAM do portal não permite apagar em backups/.
|
| Restauração: `php artisan backup:restore` (docs/runbook.md).
|
*/

return [

    'disk' => env('BACKUP_DISK', 's3'),

    // Conexão que vai para o dump (padrão: DB_CONNECTION).
    'connection' => env('BACKUP_CONNECTION'),

    'prefix' => env('BACKUP_PREFIX', 'backups'),

    // Binários do cliente MySQL. Na HostGator ficam no PATH (5.7, como o servidor).
    'mysqldump_binary' => env('BACKUP_MYSQLDUMP_BINARY', 'mysqldump'),
    'mysql_binary' => env('BACKUP_MYSQL_BINARY', 'mysql'),

    // Opções extras, separadas por espaço. Ex.: "--column-statistics=0" quando o
    // cliente é 8.x e o servidor é 5.7 (CI).
    'mysqldump_extra_options' => env('BACKUP_MYSQLDUMP_EXTRA_OPTIONS', ''),

    'timeout' => (int) env('BACKUP_TIMEOUT', 600),

    // E-mail técnico que recebe o alerta quando o backup falha (além do log).
    'alert_email' => env('BACKUP_ALERT_EMAIL'),

];
