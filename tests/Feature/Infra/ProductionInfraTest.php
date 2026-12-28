<?php

use Illuminate\Support\Collection;

/*
|--------------------------------------------------------------------------
| T6b · produção (docs/runbook.md)
|--------------------------------------------------------------------------
*/

function workflow(string $name): string
{
    return (string) file_get_contents(base_path(".github/workflows/{$name}"));
}

/**
 * @return Collection<int, array<string, mixed>>
 */
function lifecycleRules(): Collection
{
    /** @var array{Rules: list<array<string, mixed>>} $config */
    $config = json_decode((string) file_get_contents(base_path('docs/infra/s3-lifecycle.json')), true, flags: JSON_THROW_ON_ERROR);

    return collect($config['Rules']);
}

it('publica a produção só por tag/release, com aprovação manual no ambiente production', function () {
    $producao = workflow('deploy-production.yml');

    expect($producao)
        ->toContain("release:\n    types: [published]")
        ->toContain("vars.PRODUCTION_DEPLOY_ENABLED == 'true'")
        ->toContain('uses: ./.github/workflows/deploy.yml')
        ->toContain('environment: production')
        ->toContain('app_url: https://nf.agenciavisia.com.br');

    // nada de deploy automático por push/merge na produção
    expect(str_contains($producao, 'push:'))->toBeFalse()
        ->and(str_contains($producao, 'workflow_run:'))->toBeFalse();

    // a aprovação manual é do ambiente: o job reutilizável declara o ambiente recebido
    expect(workflow('deploy.yml'))->toContain('name: ${{ inputs.environment }}');
});

it('só publica na produção tags vX.Y.Z que estão no main e passaram no CI', function () {
    $producao = workflow('deploy-production.yml');

    expect($producao)
        ->toContain('^v[0-9]+\.[0-9]+\.[0-9]+$')
        ->toContain('git merge-base --is-ancestor "$SHA" origin/main')
        ->toContain('gh run list --workflow ci.yml --commit "$SHA" --event push --status success')
        ->toContain('sha: ${{ needs.conferir.outputs.sha }}');
});

it('faz todo o SSH do deploy numa única conexão multiplexada', function () {
    $deploy = workflow('deploy.yml');

    expect($deploy)
        ->toContain('ControlMaster auto')
        ->toContain('ControlPersist')
        ->toContain('ssh -fN hostgator')
        ->toContain('ssh -O exit hostgator')
        ->toContain('StrictHostKeyChecking yes');
});

it('limita a política IAM da produção ao bucket próprio, sem apagar backups', function () {
    $statements = policyStatements('docs/infra/iam-policy-production.json');
    $resources = $statements->flatMap(fn (array $s) => (array) $s['Resource']);

    expect($resources->filter(fn (string $r) => str_starts_with($r, 'arn:aws:s3:::'))->values()->all())
        ->each->toMatch('#^arn:aws:s3:::visia-envio-nfs-production(/(invoices|livewire-tmp|backups)/\*)?$#');

    $backups = $statements->filter(fn (array $s) => in_array('arn:aws:s3:::visia-envio-nfs-production/backups/*', (array) $s['Resource'], true));
    expect($backups->flatMap(fn (array $s) => (array) $s['Action'])->sort()->values()->all())->toBe(['s3:GetObject', 's3:PutObject']);

    expect(policyStatements('docs/infra/s3-bucket-policy-production.json')->pluck('Sid')->all())
        ->toContain('NegarSemTLS', 'NegarApagarBackups');
});

it('guarda os backups por 30 dias pelo ciclo de vida do bucket', function () {
    $backups = lifecycleRules()->firstWhere('Filter.Prefix', 'backups/');

    expect($backups['Status'])->toBe('Enabled')
        ->and($backups['Expiration']['Days'])->toBe(30)
        ->and(lifecycleRules()->firstWhere('Filter.Prefix', 'livewire-tmp/')['Expiration']['Days'])->toBe(1);

    // o prefixo do lifecycle é o mesmo que o app usa
    expect(config('backup.prefix').'/')->toBe($backups['Filter']['Prefix']);
});

it('testa no CI com o MySQL da HostGator (5.7) e faz backup e restauração de verdade', function () {
    $ci = workflow('ci.yml');

    expect($ci)
        ->toContain('image: mysql:5.7')
        ->toContain('php artisan backup:database')
        ->toContain('php artisan backup:restore --latest --database=envio_nfs_restore');
});

it('documenta deploy, rollback, admin, backup, cron e APP_KEY no runbook', function () {
    $runbook = (string) file_get_contents(base_path('docs/runbook.md'));

    expect($runbook)
        ->toContain('## 1. Deploy da produção')
        ->toContain('## 2. Rollback')
        ->toContain('## 3. Criar admin')
        ->toContain('## 4. Backup')
        ->toContain('## 5. Restaurar backup')
        ->toContain('## 6. O cron parou')
        ->toContain('## 7. APP_KEY')
        ->toContain('APP_PREVIOUS_KEYS')
        ->toContain('artisan admin:create')
        ->toContain('artisan backup:restore');
});
