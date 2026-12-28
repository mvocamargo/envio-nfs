<?php

use App\Http\Middleware\StrictTransportSecurity;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

use function Pest\Laravel\get;

/*
|--------------------------------------------------------------------------
| T6a · infraestrutura do staging (docs/infra/staging.md)
|--------------------------------------------------------------------------
*/

function queueWorkerEvent(): Event
{
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (Event $event) => str_contains((string) $event->command, 'queue:work'));

    expect($events)->toHaveCount(1);

    return $events->first();
}

/**
 * Converte "12M", "256M", "1G" em bytes, como o PHP faz no php.ini.
 */
function iniBytes(string $value): int
{
    $value = trim($value);
    $unit = strtoupper(substr($value, -1));
    $number = (int) $value;

    return match ($unit) {
        'G' => $number * 1024 ** 3,
        'M' => $number * 1024 ** 2,
        'K' => $number * 1024,
        default => $number,
    };
}

/**
 * @return Collection<int, array<string, mixed>>
 */
function policyStatements(string $path): Collection
{
    /** @var array{Statement: list<array<string, mixed>>} $policy */
    $policy = json_decode((string) file_get_contents(base_path($path)), true, flags: JSON_THROW_ON_ERROR);

    return collect($policy['Statement']);
}

it('esvazia a fila pelo cron a cada minuto, sem sobreposição', function () {
    $event = queueWorkerEvent();

    expect((string) $event->command)
        ->toContain('queue:work')
        ->toContain('--stop-when-empty')
        ->toContain('--max-time=50')
        ->and($event->expression)->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('termina o worker antes do próximo minuto e antes do retry da fila', function () {
    preg_match('/--max-time=(\d+)/', (string) queueWorkerEvent()->command, $match);

    expect((int) $match[1])->toBeLessThan(60)
        ->and((int) config('queue.connections.database.retry_after'))->toBeGreaterThan((int) $match[1]);
});

it('envia HSTS em HTTPS no staging e na produção', function (string $env) {
    app()->detectEnvironment(fn () => $env);

    get('https://nf-staging.agenciavisia.com.br/up')
        ->assertOk()
        ->assertHeader('Strict-Transport-Security', StrictTransportSecurity::HEADER_VALUE);
})->with(['staging', 'production']);

it('não envia HSTS em HTTP nem fora de staging/produção', function (string $env, string $url) {
    app()->detectEnvironment(fn () => $env);

    get($url)->assertOk()->assertHeaderMissing('Strict-Transport-Security');
})->with([
    'staging em HTTP' => ['staging', 'http://nf-staging.agenciavisia.com.br/up'],
    'local em HTTPS' => ['local', 'https://localhost/up'],
    'testing em HTTPS' => ['testing', 'https://localhost/up'],
]);

it('não aplica HSTS aos outros subdomínios da VISIA', function () {
    expect(StrictTransportSecurity::HEADER_VALUE)->not->toContain('includeSubDomains');
});

it('aceita um PDF no limite e um envio completo no .user.ini', function () {
    $ini = parse_ini_file(public_path('.user.ini'));
    $maxPdf = config('faturamento.max_mb_por_pdf') * 1024 ** 2;
    $maxEnvio = config('faturamento.max_pdfs_por_envio') * $maxPdf;

    expect($ini)->toBeArray()
        ->and(iniBytes($ini['upload_max_filesize']))->toBeGreaterThan($maxPdf)
        ->and(iniBytes($ini['post_max_size']))->toBeGreaterThan($maxEnvio)
        ->and(iniBytes($ini['memory_limit']))->toBeGreaterThanOrEqual(256 * 1024 ** 2)
        ->and((int) $ini['max_file_uploads'])->toBeGreaterThanOrEqual(config('faturamento.max_pdfs_por_envio'))
        ->and((int) $ini['max_execution_time'])->toBeGreaterThanOrEqual(60);
});

it('limita a política IAM do staging ao bucket e aos prefixos', function () {
    $statements = policyStatements('docs/infra/iam-policy-staging.json');
    $actions = $statements->flatMap(fn (array $s) => (array) $s['Action']);
    $resources = $statements->flatMap(fn (array $s) => (array) $s['Resource']);

    expect($statements->pluck('Effect')->unique()->all())->toBe(['Allow'])
        // nada de curingas em ações nem em recursos de objeto
        ->and($actions->filter(fn (string $a) => str_contains($a, '*'))->all())->toBe([])
        ->and($resources)->toContain('arn:aws:s3:::visia-envio-nfs-staging-bucket/backups/*');

    expect($resources->filter(fn (string $r) => str_starts_with($r, 'arn:aws:s3:::'))->values()->all())
        ->each->toMatch('#^arn:aws:s3:::visia-envio-nfs-staging-bucket(/(invoices|livewire-tmp|backups)/\*)?$#');

    $backups = $statements->filter(fn (array $s) => in_array('arn:aws:s3:::visia-envio-nfs-staging-bucket/backups/*', (array) $s['Resource'], true));
    expect($backups->flatMap(fn (array $s) => (array) $s['Action'])->all())->not->toContain('s3:DeleteObject');

    // PDFs da T3 em invoices/ (FATURAMENTO_PREFIXO padrão; decisão do CTO na VIS-20)
    expect($resources)->toContain('arn:aws:s3:::visia-envio-nfs-staging-bucket/invoices/*');

    // o download assina com VersionId: GetObjectVersion só em invoices/; o portal nunca apaga versões
    $porVersao = $statements->filter(fn (array $s) => in_array('s3:GetObjectVersion', (array) $s['Action'], true));
    expect($porVersao->flatMap(fn (array $s) => (array) $s['Resource'])->unique()->values()->all())
        ->toBe(['arn:aws:s3:::visia-envio-nfs-staging-bucket/invoices/*'])
        ->and($actions->all())->not->toContain('s3:DeleteObjectVersion');

    // e-mail vai pelo Resend (decisão da VISIA em 28/12/2026): a chave AWS não envia e-mail
    expect($actions->filter(fn (string $a) => str_starts_with($a, 'ses:'))->all())->toBe([]);
});

it('envia e-mail pelo Resend quando MAIL_MAILER=resend', function () {
    config(['mail.default' => 'resend', 'services.resend.key' => 're_teste']);

    expect(Mail::mailer()->getSymfonyTransport())
        ->toBeInstanceOf(ResendTransport::class);
});

it('nega acesso sem TLS no bucket do staging', function () {
    $statements = policyStatements('docs/infra/s3-bucket-policy-staging.json');

    expect($statements->firstWhere('Sid', 'NegarSemTLS'))
        ->toMatchArray(['Effect' => 'Deny', 'Condition' => ['Bool' => ['aws:SecureTransport' => 'false']]]);
});

it('publica com composer sem dev, migrate --force, optimize e troca atômica do link', function () {
    $staging = (string) file_get_contents(base_path('.github/workflows/deploy-staging.yml'));
    $workflow = (string) file_get_contents(base_path('.github/workflows/deploy.yml'));
    $activate = (string) file_get_contents(base_path('scripts/deploy/activate-release.sh'));

    expect($staging)
        ->toContain('workflows: [CI]')
        ->toContain('branches: [staging]')
        ->toContain("github.event.workflow_run.conclusion == 'success'")
        ->toContain('uses: ./.github/workflows/deploy.yml')
        ->toContain('environment: staging')
        ->and($workflow)
        ->toContain('composer install --no-dev')
        ->toContain('npm run build')
        ->toContain('StrictHostKeyChecking yes')
        ->and($activate)
        ->toContain('artisan migrate --force')
        ->toContain('artisan optimize')
        ->toContain('mv -Tf')
        ->toContain('shared/.env');
});

it('volta para a release anterior quando algo falha depois da troca do link', function () {
    $workflow = (string) file_get_contents(base_path('.github/workflows/deploy.yml'));

    $guardar = strpos($workflow, 'PREVIOUS_RELEASE=');
    $ativar = strpos($workflow, 'activate-release.sh');
    $verificar = strpos($workflow, '/up" > /dev/null');
    $rollback = strpos($workflow, 'name: Rollback automático');
    $chave = strpos($workflow, 'name: Fechar a conexão e remover a chave');

    // ordem: guarda a release atual, ativa, confere /up, rollback e só então remove a chave
    expect($guardar)->toBeLessThan($ativar)
        ->and($ativar)->toBeLessThan($verificar)
        ->and($verificar)->toBeLessThan($rollback)
        ->and($rollback)->toBeLessThan($chave);

    $passo = substr($workflow, $rollback, $chave - $rollback);
    expect($passo)
        ->toContain("if: failure() && env.RELEASE != '' && env.PREVIOUS_RELEASE != ''")
        // só age se o current já aponta para a release nova
        ->toContain('!= "$RELEASE"')
        ->toContain('rollback.sh\' \'$APP_DIR\' \'$PREVIOUS_RELEASE\'');

    expect((string) file_get_contents(base_path('docs/infra/staging.md')))
        ->toContain('não desfaz migrações');
});

it('lê os limites do PHP web no diagnóstico sem publicar phpinfo()', function () {
    $script = (string) file_get_contents(base_path('scripts/infra/diagnostico-hostgator.sh'));

    expect($script)
        ->toContain('PROBE_WEBROOT')
        ->toContain('/dev/urandom')
        ->toContain('trap limpar EXIT')
        ->toContain("'upload_max_filesize', 'post_max_size'")
        ->toContain('MultiPHP INI Editor')
        ->and(preg_match('/^\s*phpinfo\s*\(/m', $script))->toBe(0);
});

it('não guarda segredos nos arquivos de infraestrutura', function () {
    $files = [
        '.github/workflows/deploy-staging.yml',
        '.github/workflows/deploy-production.yml',
        '.github/workflows/deploy.yml',
        'docs/infra/iam-policy-production.json',
        'docs/infra/s3-bucket-policy-production.json',
        'docs/infra/s3-lifecycle.json',
        'docs/runbook.md',
        'scripts/deploy/activate-release.sh',
        'scripts/deploy/rollback.sh',
        'scripts/deploy/conferir-staging.sh',
        '.github/workflows/pr-origem.yml',
        'scripts/infra/diagnostico-hostgator.sh',
        'docs/infra/iam-policy-staging.json',
        'docs/infra/s3-bucket-policy-staging.json',
        'docs/infra/staging.md',
    ];

    foreach ($files as $file) {
        $content = (string) file_get_contents(base_path($file));

        // chave de acesso AWS, chave privada e ID de conta AWS (12 dígitos)
        foreach (['/AKIA[0-9A-Z]{16}/', '/-----BEGIN [A-Z ]*PRIVATE KEY-----/', '/\b\d{12}\b/'] as $pattern) {
            expect(preg_match($pattern, $content))->toBe(0, "{$file} casa com {$pattern}");
        }
    }
});
