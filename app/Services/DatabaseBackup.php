<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Backup próprio do banco (A18) e restauração (A12).
 *
 * O dump usa o mysqldump do servidor com as credenciais num arquivo temporário
 * (chmod 600) passado por --defaults-extra-file: a senha nunca aparece na linha
 * de comando nem no `ps`. Ver config/backup.php e docs/runbook.md.
 */
class DatabaseBackup
{
    /** Última linha que o mysqldump escreve quando termina sem erro. */
    public const COMPLETED_MARKER = '-- Dump completed';

    /**
     * Gera o dump da conexão padrão e envia para o disco de backup.
     *
     * @return array{path: string, bytes: int}
     */
    public function run(): array
    {
        $connection = $this->connectionConfig();
        $workDir = $this->makeWorkDir();

        try {
            $sql = $workDir.'/dump.sql';
            $gz = $sql.'.gz';
            $defaults = $this->writeDefaultsFile($workDir, $connection);

            $result = Process::timeout($this->timeout())->run([
                (string) config('backup.mysqldump_binary'),
                '--defaults-extra-file='.$defaults,
                '--single-transaction',
                '--quick',
                '--skip-lock-tables',
                '--no-tablespaces',
                '--set-gtid-purged=OFF',
                '--default-character-set=utf8mb4',
                '--hex-blob',
                ...$this->extraOptions(),
                '--result-file='.$sql,
                (string) $connection['database'],
            ]);

            if ($result->failed()) {
                throw new RuntimeException('mysqldump falhou (código '.$result->exitCode().'): '.$this->clean($result->errorOutput()));
            }

            $this->assertCompleteDump($sql);
            $this->gzip($sql, $gz);

            $path = $this->pathFor(now());
            $stream = fopen($gz, 'rb');

            if ($stream === false || ! $this->disk()->writeStream($path, $stream)) {
                throw new RuntimeException("não foi possível gravar {$path} no disco ".config('backup.disk'));
            }

            if (is_resource($stream)) {
                fclose($stream);
            }

            $bytes = $this->disk()->size($path);
            $expected = (int) filesize($gz);

            if ($bytes !== $expected) {
                throw new RuntimeException("o arquivo enviado ({$bytes} bytes) não confere com o local ({$expected} bytes): {$path}");
            }

            return ['path' => $path, 'bytes' => $bytes];
        } finally {
            $this->removeWorkDir($workDir);
        }
    }

    /**
     * Restaura um backup num banco VAZIO (nunca no banco do app).
     *
     * @param  array{host?: string|null, port?: string|int|null, username?: string|null, password?: string|null}  $credentials
     * @return array{database: string, tables: int, migrations: int}
     */
    public function restore(string $path, string $database, array $credentials = []): array
    {
        $connection = array_merge(
            $this->connectionConfig(),
            array_filter($credentials, fn ($value) => $value !== null && $value !== ''),
            ['database' => $database],
        );

        if ($database === config('database.connections.'.$this->connectionName().'.database')) {
            throw new RuntimeException('o banco de destino não pode ser o banco do app; restaure num banco vazio e troque o .env depois (docs/runbook.md).');
        }

        if (! $this->disk()->exists($path)) {
            throw new RuntimeException("backup não encontrado: {$path}");
        }

        $tablesBefore = $this->countTables($connection);

        if ($tablesBefore > 0) {
            throw new RuntimeException("o banco {$database} não está vazio ({$tablesBefore} tabelas).");
        }

        $workDir = $this->makeWorkDir();

        try {
            $gz = $workDir.'/restore.sql.gz';
            $sql = $workDir.'/restore.sql';

            $source = $this->disk()->readStream($path);
            $target = fopen($gz, 'wb');

            if (! is_resource($source) || $target === false) {
                throw new RuntimeException("não foi possível baixar {$path}");
            }

            stream_copy_to_stream($source, $target);
            fclose($source);
            fclose($target);

            $this->gunzip($gz, $sql);
            $this->assertCompleteDump($sql);

            $defaults = $this->writeDefaultsFile($workDir, $connection);
            $input = fopen($sql, 'rb');

            $result = Process::timeout($this->timeout())->input($input)->run([
                (string) config('backup.mysql_binary'),
                '--defaults-extra-file='.$defaults,
                '--default-character-set=utf8mb4',
                $database,
            ]);

            if (is_resource($input)) {
                fclose($input);
            }

            if ($result->failed()) {
                throw new RuntimeException('mysql falhou ao restaurar (código '.$result->exitCode().'): '.$this->clean($result->errorOutput()));
            }

            return [
                'database' => $database,
                'tables' => $this->countTables($connection),
                'migrations' => $this->countMigrations($connection),
            ];
        } finally {
            DB::purge('backup_restore');
            $this->removeWorkDir($workDir);
        }
    }

    /**
     * Backup mais recente deste ambiente (ou de outro, para restaurar a produção no staging).
     */
    public function latest(?string $environment = null): ?string
    {
        $prefix = $this->prefix().'/'.($environment ?? (string) config('app.env'));

        return collect($this->disk()->allFiles($prefix))
            ->filter(fn (string $file) => str_ends_with($file, '.sql.gz'))
            ->sort()
            ->last();
    }

    public function pathFor(Carbon $moment): string
    {
        $utc = $moment->copy()->utc();
        $env = (string) config('app.env');

        return sprintf('%s/%s/%s/envio-nfs-%s-%s.sql.gz', $this->prefix(), $env, $utc->format('Y/m'), $env, $utc->format('Ymd\THis\Z'));
    }

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('backup.disk'));
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionConfig(): array
    {
        $name = $this->connectionName();
        /** @var array<string, mixed> $config */
        $config = (array) config("database.connections.{$name}");

        if (! in_array($config['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("o backup só funciona com MySQL/MariaDB (conexão {$name} usa ".($config['driver'] ?? '?').').');
        }

        return $config;
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private function writeDefaultsFile(string $workDir, array $connection): string
    {
        $file = $workDir.'/client.cnf';
        $lines = ['[client]'];

        foreach (['host' => 'host', 'port' => 'port', 'user' => 'username', 'password' => 'password', 'socket' => 'unix_socket'] as $option => $key) {
            $value = (string) ($connection[$key] ?? '');

            if ($value !== '') {
                $lines[] = $option.'="'.addcslashes($value, '\\"').'"';
            }
        }

        touch($file);
        chmod($file, 0600);
        file_put_contents($file, implode("\n", $lines)."\n");

        return $file;
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private function countTables(array $connection): int
    {
        $this->useRestoreConnection($connection);

        $row = DB::connection('backup_restore')->selectOne(
            'SELECT COUNT(*) AS total FROM information_schema.tables WHERE table_schema = ?',
            [$connection['database']],
        );

        return (int) ($row->total ?? 0);
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private function countMigrations(array $connection): int
    {
        $this->useRestoreConnection($connection);

        $db = DB::connection('backup_restore');

        return $db->getSchemaBuilder()->hasTable('migrations') ? $db->table('migrations')->count() : 0;
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private function useRestoreConnection(array $connection): void
    {
        config(['database.connections.backup_restore' => $connection]);
        DB::purge('backup_restore');
    }

    private function assertCompleteDump(string $sql): void
    {
        $handle = fopen($sql, 'rb');

        if ($handle === false) {
            throw new RuntimeException('dump não encontrado');
        }

        $size = (int) filesize($sql);
        fseek($handle, max(0, $size - 512));
        $tail = (string) stream_get_contents($handle);
        fclose($handle);

        if (! str_contains($tail, self::COMPLETED_MARKER)) {
            throw new RuntimeException('dump incompleto: falta a linha "'.self::COMPLETED_MARKER.'" no fim do arquivo.');
        }
    }

    private function gzip(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = gzopen($to, 'wb6');

        if ($in === false || $out === false) {
            throw new RuntimeException('não foi possível comprimir o dump');
        }

        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1024 * 1024));
        }

        fclose($in);
        gzclose($out);
    }

    private function gunzip(string $from, string $to): void
    {
        $in = gzopen($from, 'rb');
        $out = fopen($to, 'wb');

        if ($in === false || $out === false) {
            throw new RuntimeException('não foi possível descomprimir o backup');
        }

        while (! gzeof($in)) {
            $chunk = gzread($in, 1024 * 1024);

            if ($chunk === false) {
                throw new RuntimeException('backup corrompido (gzip inválido)');
            }

            fwrite($out, $chunk);
        }

        gzclose($in);
        fclose($out);
    }

    private function makeWorkDir(): string
    {
        // Dentro do storage do app (shared/storage), não no /tmp compartilhado.
        $dir = storage_path('app/private/backup-tmp/'.Str::random(16));

        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("não foi possível criar {$dir}");
        }

        return $dir;
    }

    private function removeWorkDir(string $dir): void
    {
        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($dir);
    }

    /**
     * @return list<string>
     */
    private function extraOptions(): array
    {
        return array_values(array_filter(explode(' ', (string) config('backup.mysqldump_extra_options'))));
    }

    private function connectionName(): string
    {
        return (string) (config('backup.connection') ?: config('database.default'));
    }

    private function prefix(): string
    {
        return trim((string) config('backup.prefix'), '/');
    }

    private function timeout(): int
    {
        return (int) config('backup.timeout');
    }

    /**
     * Mensagem de erro do cliente MySQL sem quebras de linha (e curta, para log e e-mail).
     */
    private function clean(string $output): string
    {
        return Str::limit(trim((string) preg_replace('/\s+/', ' ', $output)), 500);
    }
}
