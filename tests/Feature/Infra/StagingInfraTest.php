<?php

use App\Http\Middleware\StrictTransportSecurity;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;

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

it('limita a política IAM do staging ao bucket, aos prefixos e ao remetente', function () {
    $statements = policyStatements('docs/infra/iam-policy-staging.json');
    $actions = $statements->flatMap(fn (array $s) => (array) $s['Action']);
    $resources = $statements->flatMap(fn (array $s) => (array) $s['Resource']);

    expect($statements->pluck('Effect')->unique()->all())->toBe(['Allow'])
        // nada de curingas em ações nem em recursos de objeto
        ->and($actions->filter(fn (string $a) => str_contains($a, '*'))->all())->toBe([])
        ->and($resources)->toContain('arn:aws:s3:::visia-envio-nfs-staging/backups/*');

    expect($resources->filter(fn (string $r) => str_starts_with($r, 'arn:aws:s3:::'))->values()->all())
        ->each->toMatch('#^arn:aws:s3:::visia-envio-nfs-staging(/(envios|livewire-tmp|backups)/\*)?$#');

    $backups = $statements->filter(fn (array $s) => in_array('arn:aws:s3:::visia-envio-nfs-staging/backups/*', (array) $s['Resource'], true));
    expect($backups->flatMap(fn (array $s) => (array) $s['Action'])->all())->not->toContain('s3:DeleteObject');

    $ses = $statements->firstWhere('Sid', 'EmailSoDoRemetenteDoPortal');
    expect($ses['Condition']['StringEquals']['ses:FromAddress'])->toBe(config('mail.from.address'));
});

it('nega acesso sem TLS no bucket do staging', function () {
    $statements = policyStatements('docs/infra/s3-bucket-policy-staging.json');

    expect($statements->firstWhere('Sid', 'NegarSemTLS'))
        ->toMatchArray(['Effect' => 'Deny', 'Condition' => ['Bool' => ['aws:SecureTransport' => 'false']]]);
});

it('publica com composer sem dev, migrate --force, optimize e troca atômica do link', function () {
    $workflow = (string) file_get_contents(base_path('.github/workflows/deploy-staging.yml'));
    $activate = (string) file_get_contents(base_path('scripts/deploy/activate-release.sh'));

    expect($workflow)
        ->toContain('workflows: [CI]')
        ->toContain('branches: [main]')
        ->toContain("github.event.workflow_run.conclusion == 'success'")
        ->toContain('composer install --no-dev')
        ->toContain('npm run build')
        ->toContain('StrictHostKeyChecking yes')
        ->and($activate)
        ->toContain('artisan migrate --force')
        ->toContain('artisan optimize')
        ->toContain('mv -Tf')
        ->toContain('shared/.env');
});

it('não guarda segredos nos arquivos de infraestrutura', function () {
    $files = [
        '.github/workflows/deploy-staging.yml',
        'scripts/deploy/activate-release.sh',
        'scripts/deploy/rollback.sh',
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
