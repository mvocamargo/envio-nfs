<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/*
|--------------------------------------------------------------------------
| VIS-24 · staging obrigatório antes da produção (docs/runbook.md, seção 0)
|--------------------------------------------------------------------------
*/

/**
 * Roda um comando e devolve a saída (falha o teste se o comando falhar).
 *
 * @param  list<string>  $command
 */
function sh(array $command, string $cwd): string
{
    $process = new Process($command, $cwd, ['GIT_AUTHOR_NAME' => 't', 'GIT_AUTHOR_EMAIL' => 't@t', 'GIT_COMMITTER_NAME' => 't', 'GIT_COMMITTER_EMAIL' => 't@t']);
    $process->mustRun();

    return trim($process->getOutput());
}

/**
 * Repositório git de mentira: um commit publicado no staging, a promoção
 * (merge commit novo com a MESMA árvore) e um commit que nunca foi ao staging.
 *
 * @return array{dir: string, staging: string, promocao: string, nunca: string}
 */
function repoDeMentira(): array
{
    $dir = sys_get_temp_dir().'/conferir-staging-'.Str::random(8);
    File::ensureDirectoryExists($dir);

    sh(['git', 'init', '-q'], $dir);
    File::put("{$dir}/app.txt", "v1\n");
    sh(['git', 'add', '.'], $dir);
    sh(['git', 'commit', '-q', '-m', 'tarefa'], $dir);
    $staging = sh(['git', 'rev-parse', 'HEAD'], $dir);

    // merge da promoção: commit diferente, mesmo código
    $promocao = sh(['git', 'commit-tree', "{$staging}^{tree}", '-p', $staging, '-m', 'promoção staging -> main'], $dir);

    File::put("{$dir}/app.txt", "v2 sem staging\n");
    sh(['git', 'commit', '-q', '-am', 'direto'], $dir);
    $nunca = sh(['git', 'rev-parse', 'HEAD'], $dir);

    return compact('dir', 'staging', 'promocao', 'nunca');
}

/**
 * Roda scripts/deploy/conferir-staging.sh com um `gh` falso no PATH.
 *
 * @param  string  $runs  saída de `gh run list` já no formato "<id> <sha>" por linha
 * @param  array<int, int>  $up  run id => quantos passos "Verificar /up" verdes
 */
function conferirStaging(string $dir, string $sha, string $runs, array $up = []): Process
{
    $bin = "{$dir}/.bin";
    File::ensureDirectoryExists($bin);
    File::put("{$bin}/gh", <<<'BASH'
        #!/usr/bin/env bash
        case "$1 $2" in
          "run list") printf '%s\n' "$FAKE_RUNS" ;;
          "api repos/"*/jobs)
            id="${2%/jobs}"; id="${id##*/}"; var="FAKE_UP_$id"; echo "${!var:-0}" ;;
          *) exit 1 ;;
        esac
        BASH);
    chmod("{$bin}/gh", 0755);

    $env = ['PATH' => $bin.':'.getenv('PATH'), 'GITHUB_REPOSITORY' => 'mvocamargo/envio-nfs', 'FAKE_RUNS' => $runs];
    foreach ($up as $id => $count) {
        $env["FAKE_UP_{$id}"] = (string) $count;
    }

    $process = new Process(['bash', base_path('scripts/deploy/conferir-staging.sh'), $sha], $dir, $env);
    $process->run();

    return $process;
}

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/conferir-staging-*') ?: [] as $dir) {
        File::deleteDirectory($dir);
    }
});

it('aceita na produção o merge da promoção com o mesmo código publicado no staging', function () {
    $repo = repoDeMentira();

    $process = conferirStaging($repo['dir'], $repo['promocao'], "11 {$repo['staging']}", [11 => 1]);

    expect($process->getExitCode())->toBe(0)
        ->and($process->getOutput())->toContain('staging ok')->toContain('run 11');
});

it('recusa na produção um código que nunca teve deploy de staging', function () {
    $repo = repoDeMentira();

    $process = conferirStaging($repo['dir'], $repo['nunca'], "11 {$repo['staging']}", [11 => 1]);

    expect($process->getExitCode())->toBe(1)
        ->and($process->getOutput())->toContain('::error::')->toContain('nunca teve um deploy de staging com sucesso');
});

it('não conta deploy de staging sem o /up verde (deploy pulado ou falho)', function () {
    $repo = repoDeMentira();

    $process = conferirStaging($repo['dir'], $repo['promocao'], "11 {$repo['staging']}", [11 => 0]);

    expect($process->getExitCode())->toBe(1);
});

it('ignora runs de staging sem SHA válido no nome e acha o verde mais antigo', function () {
    $repo = repoDeMentira();

    $runs = implode("\n", ['30 Deploy staging', "20 {$repo['nunca']}", "10 {$repo['staging']}"]);
    $process = conferirStaging($repo['dir'], $repo['promocao'], $runs, [20 => 1, 10 => 1]);

    expect($process->getExitCode())->toBe(0)
        ->and($process->getOutput())->toContain('run 10');
});

it('recusa quando ainda não houve nenhum deploy de staging', function () {
    $repo = repoDeMentira();

    expect(conferirStaging($repo['dir'], $repo['promocao'], '')->getExitCode())->toBe(1);
});

it('confere o staging no workflow de produção antes da aprovação', function () {
    $producao = workflow('deploy-production.yml');

    $conferir = strpos($producao, 'bash scripts/deploy/conferir-staging.sh "$SHA"');
    $deploy = strpos($producao, 'uses: ./.github/workflows/deploy.yml');

    // a conferência é um passo do job "conferir", que roda antes do job com o ambiente production (aprovação)
    expect($conferir)->toBeInt()->toBeLessThan($deploy)
        ->and($producao)->toContain('needs: conferir')
        ->toContain('git merge-base --is-ancestor "$SHA" origin/main');
});

it('grava o SHA publicado no nome do run do staging, no formato que a trava lê', function () {
    $staging = workflow('deploy-staging.yml');
    $script = (string) file_get_contents(base_path('scripts/deploy/conferir-staging.sh'));

    expect($staging)
        ->toContain('run-name: Deploy staging · ${{ github.event.workflow_run.head_sha || github.sha }}')
        ->and($script)
        ->toContain('--workflow deploy-staging.yml --status success')
        ->toContain('split(" · ") | last')
        ->toContain('select(.name == "Verificar /up" and .conclusion == "success")')
        // o nome do passo que a trava procura existe no deploy
        ->and(workflow('deploy.yml'))->toContain('- name: Verificar /up');
});

it('publica o staging pela branch staging e não faz deploy por merge no main', function () {
    $staging = workflow('deploy-staging.yml');

    expect($staging)
        ->toContain("workflows: [CI]\n    types: [completed]\n    branches: [staging]")
        ->and(str_contains($staging, 'branches: [main]'))->toBeFalse()
        ->and(workflow('ci.yml'))->toContain('branches: [staging, main]');

    // nenhum workflow publica a partir de push/merge no main
    foreach (['deploy-staging.yml', 'deploy-production.yml', 'deploy.yml'] as $file) {
        expect(workflow($file))->not->toMatch('/push:\s*\n\s*branches:\s*\[[^\]]*main/');
    }
});

it('reprova PR para main que não venha da branch staging do próprio repositório', function () {
    $origem = workflow('pr-origem.yml');

    expect($origem)
        ->toContain('name: Origem do PR para main')
        // roda de novo quando alguém troca a base do PR
        ->toContain('types: [opened, synchronize, reopened, edited]')
        ->toContain('[ "$BASE" != "main" ]')
        ->toContain('[ "$HEAD" = "staging" ] && [ "$HEAD_REPO" = "$REPO" ]')
        ->toContain('exit 1')
        // a existência da staging vem da API; se a API falhar, o job falha
        ->toContain('gh api "repos/$REPO/branches" --paginate')
        ->toContain("permissions:\n  contents: read\n");
});

it('roda a regra de origem do PR como o GitHub rodaria', function (string $base, string $head, string $headRepo, string $stagingExiste, int $esperado) {
    // o último "run: |" do arquivo é o passo da regra
    preg_match('/.*        run: \|\n(.*)\z/s', workflow('pr-origem.yml'), $match);
    $script = (string) preg_replace('/^ {10}/m', '', $match[1]);

    $process = new Process(['bash', '-c', $script], null, ['STAGING_EXISTE' => $stagingExiste, 'BASE' => $base, 'HEAD' => $head, 'HEAD_REPO' => $headRepo, 'REPO' => 'mvocamargo/envio-nfs']);
    $process->run();

    expect($process->getExitCode())->toBe($esperado);
})->with([
    'promoção staging -> main' => ['main', 'staging', 'mvocamargo/envio-nfs', 'true', 0],
    'tarefa -> main' => ['main', 't9/tarefa', 'mvocamargo/envio-nfs', 'true', 1],
    'hotfix -> main' => ['main', 'hotfix/urgente', 'mvocamargo/envio-nfs', 'true', 1],
    'staging de um fork -> main' => ['main', 'staging', 'alguem/envio-nfs', 'true', 1],
    'tarefa -> staging' => ['staging', 't9/tarefa', 'mvocamargo/envio-nfs', 'true', 0],
    'antes da virada (sem staging), PR #6 -> main' => ['main', 't6b/producao-backup-runbook', 'mvocamargo/envio-nfs', 'false', 0],
    'antes da virada, saída vazia do passo da API' => ['main', 't9/tarefa', 'mvocamargo/envio-nfs', '', 0],
]);

it('traz o checklist do staging no modelo do PR de promoção', function () {
    $modelo = (string) file_get_contents(base_path('.github/pull_request_template.md'));

    expect($modelo)
        ->toContain('## Promoção staging -> main')
        ->toContain('Commit publicado no staging')
        ->toContain('Roteiro testado no staging')
        ->toContain('Testado por')
        ->toContain('Create a merge commit');
});

it('explica o fluxo novo em passos no runbook e no README', function () {
    $runbook = (string) file_get_contents(base_path('docs/runbook.md'));

    expect($runbook)
        ->toContain('## 0. Fluxo de branches (staging obrigatório)')
        ->toContain('**Começar uma tarefa**')
        ->toContain('**Testar no staging**')
        ->toContain('**Promover para a produção**')
        ->toContain('**Correção urgente (hotfix)**')
        ->toContain('## 1. Deploy da produção')
        ->toContain('conferir-staging.sh')
        ->and((string) file_get_contents(base_path('README.md')))
        ->toContain('PR para **`staging`**')
        ->and((string) file_get_contents(base_path('docs/infra/staging.md')))
        ->toContain('merge na branch `staging`');
});
