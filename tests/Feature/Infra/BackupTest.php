<?php

use App\Notifications\BackupFailed;
use App\Services\DatabaseBackup;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;

/*
|--------------------------------------------------------------------------
| T6b · backup próprio do banco (A18) e restauração (A12)
|--------------------------------------------------------------------------
|
| O mysqldump e o S3 são simulados. O dump e a restauração reais rodam no CI
| contra o MySQL 5.7 (passo "Backup e restauração de verdade" do ci.yml).
|
*/

const DUMP_OK = "-- MySQL dump\nCREATE TABLE `t` (`id` int);\n-- Dump completed on 2027-01-10  3:15:00\n";

/**
 * Simula o mysqldump gravando $conteudo no --result-file e guarda o comando
 * e o arquivo de credenciais vistos.
 *
 * @param  array<string, mixed>  $visto
 */
function fakeMysqldump(string $conteudo, array &$visto = [], int $codigo = 0): void
{
    Process::fake(function (PendingProcess $process) use ($conteudo, &$visto, $codigo) {
        $command = (array) $process->command;
        $visto['command'] = $command;

        foreach ($command as $arg) {
            if (str_starts_with($arg, '--defaults-extra-file=')) {
                $file = substr($arg, strlen('--defaults-extra-file='));
                $visto['defaults_file'] = $file;
                $visto['defaults'] = (string) file_get_contents($file);
                $visto['defaults_perms'] = fileperms($file) & 0777;
            }

            if (str_starts_with($arg, '--result-file=') && $codigo === 0) {
                file_put_contents(substr($arg, strlen('--result-file=')), $conteudo);
            }
        }

        return Process::result(output: '', errorOutput: $codigo ? "mysqldump: Got error: 1045: Access denied for user\n" : '', exitCode: $codigo);
    });
}

beforeEach(function () {
    config([
        'backup.disk' => 's3',
        'backup.prefix' => 'backups',
        'backup.connection' => 'mysql',
        'backup.alert_email' => 'tech@agenciavisia.com.br',
        'database.connections.mysql.password' => 'segredo"com\\aspas',
    ]);
    Storage::fake('s3');
    Notification::fake();
});

it('agenda o backup todo dia às 03:15 de Brasília, só em staging e produção', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event) => str_contains((string) $event->command, 'backup:database'));

    expect($events)->toHaveCount(1);

    /** @var Event $event */
    $event = $events->first();

    expect($event->expression)->toBe('15 3 * * *')
        ->and($event->timezone)->toBe('America/Sao_Paulo')
        ->and($event->environments)->toBe(['staging', 'production'])
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('envia o dump comprimido para backups/<ambiente>/AAAA/MM no S3', function () {
    Carbon::setTestNow(Carbon::parse('2027-01-10 03:15:00', 'America/Sao_Paulo'));
    $visto = [];
    fakeMysqldump(DUMP_OK, $visto);

    artisan('backup:database')->assertSuccessful();

    $esperado = 'backups/testing/2027/01/envio-nfs-testing-20270110T061500Z.sql.gz';
    Storage::disk('s3')->assertExists($esperado);
    expect(gzdecode((string) Storage::disk('s3')->get($esperado)))->toBe(DUMP_OK);
    Notification::assertNothingSent();
});

it('não põe a senha na linha de comando e apaga o arquivo de credenciais', function () {
    $visto = [];
    fakeMysqldump(DUMP_OK, $visto);

    artisan('backup:database')->assertSuccessful();

    expect(implode(' ', $visto['command']))->not->toContain('segredo')
        ->and($visto['command'][1])->toStartWith('--defaults-extra-file=')
        ->and($visto['command'])->toContain('--single-transaction', '--skip-lock-tables', '--no-tablespaces', config('database.connections.mysql.database'))
        ->and($visto['defaults'])->toContain('password="segredo\"com\\\\aspas"')
        ->and($visto['defaults_perms'])->toBe(0600)
        ->and(file_exists($visto['defaults_file']))->toBeFalse();
});

it('alerta no log e no e-mail técnico quando o mysqldump falha', function () {
    fakeMysqldump('', codigo: 2);

    artisan('backup:database')->assertFailed();

    expect(Storage::disk('s3')->allFiles())->toBe([]);
    Notification::assertSentOnDemand(
        BackupFailed::class,
        fn (BackupFailed $n, array $channels, AnonymousNotifiable $to) => $to->routes['mail'] === 'tech@agenciavisia.com.br'
            && str_contains($n->reason, 'Access denied'),
    );
});

it('recusa um dump incompleto (sem a linha final do mysqldump)', function () {
    fakeMysqldump("CREATE TABLE `t` (`id` int);\n");

    artisan('backup:database')->assertFailed();

    expect(Storage::disk('s3')->allFiles())->toBe([]);
    Notification::assertSentOnDemand(BackupFailed::class, fn (BackupFailed $n) => str_contains($n->reason, 'dump incompleto'));
});

it('alerta só no log quando não há e-mail técnico configurado', function () {
    config(['backup.alert_email' => null]);
    fakeMysqldump('', codigo: 2);

    artisan('backup:database')->assertFailed();

    Notification::assertNothingSent();
});

it('o e-mail de alerta diz o ambiente, o motivo e onde está o runbook', function () {
    $mail = (new BackupFailed('mysqldump falhou'))->toMail(new AnonymousNotifiable);

    expect($mail->subject)->toContain('[testing]')->toContain('backup')
        ->and(implode("\n", $mail->introLines))->toContain('mysqldump falhou')->toContain('docs/runbook.md');
});

it('acha o backup mais recente do ambiente', function () {
    Storage::disk('s3')->put('backups/production/2027/01/envio-nfs-production-20270109T061500Z.sql.gz', 'a');
    Storage::disk('s3')->put('backups/production/2027/01/envio-nfs-production-20270110T061500Z.sql.gz', 'b');
    Storage::disk('s3')->put('backups/staging/2027/01/envio-nfs-staging-20270111T061500Z.sql.gz', 'c');

    expect(app(DatabaseBackup::class)->latest('production'))
        ->toBe('backups/production/2027/01/envio-nfs-production-20270110T061500Z.sql.gz');
});

it('nunca restaura por cima do banco do app', function () {
    Storage::disk('s3')->put('backups/testing/x.sql.gz', (string) gzencode(DUMP_OK));
    Process::fake();

    artisan('backup:restore', ['path' => 'backups/testing/x.sql.gz', '--database' => config('database.connections.mysql.database')])
        ->expectsOutputToContain('não pode ser o banco do app')
        ->assertFailed();

    Process::assertNothingRan();
});

it('exige o banco de destino e um backup que exista', function () {
    Process::fake();

    artisan('backup:restore', ['--latest' => true])->assertFailed();
    artisan('backup:restore', ['--latest' => true, '--database' => 'envio_nfs_restore'])
        ->expectsOutputToContain('nenhum backup encontrado')
        ->assertFailed();

    Process::assertNothingRan();
});
