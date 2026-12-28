<?php

use App\Enums\SituacaoEmail;
use App\Filament\Resources\Submissions\Pages\ListSubmissions;
use App\Filament\Resources\Submissions\Pages\ViewSubmission;
use App\Filament\Resources\Submissions\RelationManagers\ArquivosRelationManager;
use App\Filament\Resources\Submissions\SubmissionResource;
use App\Jobs\EnviarConfirmacaoDoEnvio;
use App\Mail\EnvioConfirmado;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\SubmissionInvoice;
use App\Models\User;
use App\Services\CompanyRegistry;
use App\Services\Envios\ExportacaoDeEnvios;
use App\Support\NumeroNota;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader as ReaderXlsx;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    Storage::fake('s3');
    Storage::fake('local');
    config(['faturamento.exportacoes.disco' => 'local']);
});

function adminNoPainelDeEnvios(): Admin
{
    $admin = Admin::factory()->withMfa()->create();
    actingAs($admin, 'admin');

    return $admin;
}

/**
 * Envio com uma NF (e um PDF) para cada número informado.
 *
 * @param  array<int|string, string>  $notas  número => valor (decimal); número só com dígitos vira chave int
 * @param  array<string, mixed>  $atributos
 */
function envioComNotas(array $notas = ['1001' => '1000.00'], array $atributos = [], ?Company $empresa = null): Submission
{
    $empresa ??= Company::factory()->create();
    $total = array_sum(array_map(fn (string $v): float => (float) $v, $notas));

    $envio = Submission::factory()->for($empresa)->create($atributos + [
        'total_amount' => number_format($total, 2, '.', ''),
    ]);

    $posicao = 0;
    foreach ($notas as $numero => $valor) {
        $nota = SubmissionInvoice::factory()->for($envio)->create([
            'position' => ++$posicao,
            'number' => (string) $numero,
            'number_normalized' => NumeroNota::normalizar((string) $numero),
            'amount' => $valor,
        ]);

        SubmissionFile::factory()->create([
            'submission_invoice_id' => $nota->id,
            'submission_id' => $envio->id,
            'original_name' => "nf-{$numero}.pdf",
        ]);
    }

    return $envio->fresh() ?? $envio;
}

/**
 * Lê o CSV exportado (separador ";", com BOM).
 *
 * @return list<list<string>>
 */
function lerCsvExportado(string $path): array
{
    $conteudo = Storage::disk('local')->get($path);
    expect($conteudo)->toStartWith("\u{FEFF}");

    $linhas = preg_split('/\r?\n/', trim(substr((string) $conteudo, 3)));

    return array_map(fn (string $linha): array => str_getcsv($linha, ';', '"', ''), $linhas ?: []);
}

function ultimaExportacao(): string
{
    $arquivos = Storage::disk('local')->files('exportacoes');
    expect($arquivos)->toHaveCount(1);

    return $arquivos[0];
}

// --- Acesso ---------------------------------------------------------------------

it('não abre a lista de envios para fornecedor nem visitante', function () {
    get(SubmissionResource::getUrl('index'))->assertRedirect();

    actingAs(User::factory()->create());
    get(SubmissionResource::getUrl('index'))->assertRedirect();
});

it('abre a lista e o detalhe para o admin', function () {
    adminNoPainelDeEnvios();
    $envio = envioComNotas();

    get(SubmissionResource::getUrl('index'))->assertOk()->assertSee($envio->protocol);
    get(SubmissionResource::getUrl('view', ['record' => $envio]))->assertOk()->assertSee($envio->protocol);
});

// --- Lista, filtros e busca -----------------------------------------------------

it('lista os envios com quantidade de NFs e total', function () {
    adminNoPainelDeEnvios();
    $envio = envioComNotas(['A-1' => '100.00', 'A-2' => '250.50', 'A-3' => '49.50']);

    Livewire::test(ListSubmissions::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$envio])
        ->assertTableColumnStateSet('invoices_count', 3, $envio)
        ->assertTableColumnFormattedStateSet('total_amount', 'R$ 400,00', $envio);
});

it('busca por protocolo', function () {
    adminNoPainelDeEnvios();
    $alvo = envioComNotas(['1' => '10.00'], ['protocol' => '20270105-ABC234']);
    $outro = envioComNotas(['2' => '10.00'], ['protocol' => '20270105-XYZ987']);

    Livewire::test(ListSubmissions::class)
        ->searchTable('abc234')
        ->assertCanSeeTableRecords([$alvo])
        ->assertCanNotSeeTableRecords([$outro]);
});

it('busca pelo número de qualquer NF de um envio com várias NFs', function (string $termo) {
    adminNoPainelDeEnvios();
    $alvo = envioComNotas(['NF 100' => '10.00', 'SERIE-2/555' => '20.00', '777' => '30.00']);
    $outro = envioComNotas(['900' => '10.00', '901' => '10.00']);

    Livewire::test(ListSubmissions::class)
        ->searchTable($termo)
        ->assertCanSeeTableRecords([$alvo])
        ->assertCanNotSeeTableRecords([$outro])
        ->assertCountTableRecords(1);
})->with([
    'segunda NF' => ['SERIE-2/555'],
    'minúsculas' => ['serie-2/555'],
    'terceira NF' => ['777'],
    'com espaço diferente' => ['nf100'],
]);

it('trata % e _ da busca como texto, não como curinga', function () {
    adminNoPainelDeEnvios();
    $comSimbolo = envioComNotas(['A_1%' => '10.00']);
    $parecido = envioComNotas(['AB1X' => '10.00']);

    Livewire::test(ListSubmissions::class)
        ->searchTable('a_1%')
        ->assertCanSeeTableRecords([$comSimbolo])
        ->assertCanNotSeeTableRecords([$parecido]);

    Livewire::test(ListSubmissions::class)
        ->searchTable('%')
        ->assertCanSeeTableRecords([$comSimbolo])
        ->assertCanNotSeeTableRecords([$parecido]);
});

it('filtra por mês de referência', function () {
    adminNoPainelDeEnvios();
    $janeiro = envioComNotas(['1' => '10.00'], ['reference_month' => '2027-01-01']);
    $dezembro = envioComNotas(['2' => '10.00'], ['reference_month' => '2026-12-01']);

    Livewire::test(ListSubmissions::class)
        ->filterTable('reference_month', '2027-01-01')
        ->assertCanSeeTableRecords([$janeiro])
        ->assertCanNotSeeTableRecords([$dezembro]);
});

it('filtra por fornecedor/empresa e por CNPJ com ou sem máscara', function () {
    adminNoPainelDeEnvios();
    $acme = Company::factory()->create(['cnpj' => '11222333000181', 'legal_name' => 'Acme Ltda']);
    $beta = Company::factory()->create(['cnpj' => '45723174000110', 'legal_name' => 'Beta ME']);
    $doAcme = envioComNotas(['1' => '10.00'], empresa: $acme);
    $doBeta = envioComNotas(['2' => '10.00'], empresa: $beta);

    Livewire::test(ListSubmissions::class)
        ->filterTable('company_id', $beta->id)
        ->assertCanSeeTableRecords([$doBeta])
        ->assertCanNotSeeTableRecords([$doAcme])
        ->resetTableFilters()
        ->filterTable('cnpj', ['cnpj' => '11.222.333/0001-81'])
        ->assertCanSeeTableRecords([$doAcme])
        ->assertCanNotSeeTableRecords([$doBeta])
        ->filterTable('cnpj', ['cnpj' => '45723174'])
        ->assertCanSeeTableRecords([$doBeta])
        ->assertCanNotSeeTableRecords([$doAcme]);
});

it('filtra pelo período de envio', function () {
    adminNoPainelDeEnvios();
    $dia10 = envioComNotas(['1' => '10.00'], ['created_at' => Carbon::parse('2027-01-10 23:59')]);
    $dia12 = envioComNotas(['2' => '10.00'], ['created_at' => Carbon::parse('2027-01-12 08:00')]);
    $dia15 = envioComNotas(['3' => '10.00'], ['created_at' => Carbon::parse('2027-01-15 00:00')]);

    Livewire::test(ListSubmissions::class)
        ->filterTable('enviado_em', ['de' => '2027-01-10', 'ate' => '2027-01-12'])
        ->assertCanSeeTableRecords([$dia10, $dia12])
        ->assertCanNotSeeTableRecords([$dia15])
        ->filterTable('enviado_em', ['de' => '2027-01-11'])
        ->assertCanSeeTableRecords([$dia12, $dia15])
        ->assertCanNotSeeTableRecords([$dia10]);
});

// --- Detalhe e download --------------------------------------------------------

it('mostra no detalhe o snapshot da empresa, os dados bancários, a declaração e cada NF', function () {
    adminNoPainelDeEnvios();
    $empresa = Company::factory()->create(['legal_name' => 'Nome Antigo Ltda', 'pix_key_type' => 'email', 'pix_key' => 'antigo@acme.com.br']);
    $envio = envioComNotas(['NF-1' => '1234.56', 'NF-2' => '10.00'], empresa: $empresa);

    // A empresa muda depois do envio; o detalhe continua mostrando o snapshot.
    app(CompanyRegistry::class)->atualizar($empresa, ['legal_name' => 'Nome Novo Ltda'], true, $empresa->user);

    Livewire::test(ViewSubmission::class, ['record' => $envio->uuid])
        ->assertOk()
        ->assertSee('Nome Antigo Ltda')
        ->assertSee('antigo@acme.com.br')
        ->assertSee($empresa->agency)
        ->assertSee('NF-1')
        ->assertSee('R$ 1.234,56')
        ->assertSee('NF-2')
        ->assertSee('nf-NF-2.pdf')
        ->assertSee('Declaração de titularidade');
});

it('baixa o PDF por URL assinada de 5 minutos e registra na auditoria', function () {
    freezeTime();
    $admin = adminNoPainelDeEnvios();
    $envio = envioComNotas(['1' => '10.00', '2' => '20.00']);
    $arquivo = $envio->files()->orderBy('id')->firstOrFail();

    $recebido = null;
    Storage::disk('s3')->buildTemporaryUrlsUsing(function (string $path, DateTimeInterface $expira, array $opcoes) use (&$recebido) {
        $recebido = $opcoes + ['__path' => $path, '__expira' => $expira->getTimestamp()];

        return 'https://bucket.example/'.$path.'?assinado=1';
    });

    Livewire::test(ArquivosRelationManager::class, ['ownerRecord' => $envio, 'pageClass' => ViewSubmission::class])
        ->assertOk()
        ->assertCanSeeTableRecords($envio->files)
        ->callAction(TestAction::make('baixar')->table($arquivo))
        ->assertRedirect('https://bucket.example/'.$arquivo->path.'?assinado=1');

    expect($recebido['__path'])->toBe($arquivo->path)
        ->and($recebido['__expira'])->toBe(now()->addMinutes(5)->getTimestamp())
        ->and($recebido['ResponseContentDisposition'])->toStartWith('attachment;');

    $registro = AuditLog::query()->where('action', 'submission.file_downloaded')->sole();
    expect($registro->actor_type)->toBe($admin->getMorphClass())
        ->and($registro->actor_id)->toBe($admin->id)
        ->and($registro->subject_id)->toBe($arquivo->id)
        ->and($registro->metadata)->toMatchArray(['protocol' => $envio->protocol, 'via' => 'painel']);
});

// --- Exportação -----------------------------------------------------------------

it('exporta CSV com uma linha por NF, respeitando filtros e busca, e audita', function () {
    freezeTime();
    $admin = adminNoPainelDeEnvios();
    $empresa = Company::factory()->create(['cnpj' => '11222333000181', 'legal_name' => 'Acme Ltda', 'agency' => '1234', 'account' => '98765-4']);
    $janeiro = envioComNotas(['NF 10' => '1500.00', 'NF 11' => '250.75'], ['reference_month' => '2027-01-01', 'protocol' => '20270110-AAA222'], $empresa);
    $outroMes = envioComNotas(['NF 99' => '10.00'], ['reference_month' => '2026-12-01'], $empresa);

    Livewire::test(ListSubmissions::class)
        ->filterTable('reference_month', '2027-01-01')
        ->callAction(TestAction::make('exportar')->table(), ['formato' => 'csv'])
        ->assertHasNoActionErrors()
        ->assertFileDownloaded('envios-'.now()->format('Y-m-d-His').'.csv');

    $linhas = lerCsvExportado(ultimaExportacao());

    expect($linhas[0])->toBe(ExportacaoDeEnvios::COLUNAS)
        ->and($linhas)->toHaveCount(3)
        ->and($linhas[1])->toBe([
            '20270110-AAA222', '01/2027', $janeiro->created_at?->format('d/m/Y H:i'), 'Acme Ltda', '11.222.333/0001-81',
            'NF 10', '1500,00', trim($empresa->bank_code.' · '.$empresa->bank_name, ' ·'), '1234', '98765-4',
            $empresa->account_type->rotulo(), $empresa->pix_key_type->rotulo(), $empresa->pix_key,
        ])
        ->and($linhas[2][5])->toBe('NF 11')
        ->and($linhas[2][6])->toBe('250,75')
        ->and(collect($linhas)->pluck(0))->not->toContain($outroMes->protocol);

    $registro = AuditLog::query()->where('action', 'submission.exported')->sole();
    expect($registro->actor_id)->toBe($admin->id)
        ->and($registro->metadata)->toMatchArray(['formato' => 'csv', 'envios' => 1, 'notas' => 2])
        ->and($registro->metadata['filtros'])->toHaveKey('reference_month');

    // Com busca: só o envio que tem a NF procurada (e todas as NFs dele).
    Storage::disk('local')->deleteDirectory('exportacoes');
    Livewire::test(ListSubmissions::class)
        ->searchTable('nf 99')
        ->callAction(TestAction::make('exportar')->table(), ['formato' => 'csv']);

    $linhas = lerCsvExportado(ultimaExportacao());
    expect($linhas)->toHaveCount(2)
        ->and($linhas[1][0])->toBe($outroMes->protocol);
});

/**
 * Envios em que a ordem do protocolo é o inverso da ordem do id (como o
 * sufixo aleatório do protocolo faz em produção), em dois meses.
 *
 * @return array<string, int> número da NF => id do envio
 */
function enviosForaDaOrdemDoId(int $quantidade): array
{
    $empresa = Company::factory()->create();
    $notas = [];
    for ($i = 0; $i < $quantidade; $i++) {
        $envio = Submission::factory()->for($empresa)->create([
            'reference_month' => $i % 2 === 0 ? '2027-01-01' : '2027-02-01',
            'protocol' => sprintf('20270110-%06d', 999999 - $i),
        ]);
        // 1 a 3 NFs por envio.
        for ($p = 1; $p <= $i % 3 + 1; $p++) {
            $numero = "E{$i}-N{$p}";
            SubmissionInvoice::factory()->for($envio)->create([
                'position' => $p,
                'number' => $numero,
                'number_normalized' => NumeroNota::normalizar($numero),
            ]);
            $notas[$numero] = $envio->id;
        }
    }

    return $notas;
}

it('exporta cada NF exatamente uma vez quando os envios passam de um lote', function () {
    $notas = enviosForaDaOrdemDoId(23);

    $arquivo = (new ExportacaoDeEnvios(tamanhoDoLote: 4))->gerar(Submission::query(), 'csv');

    $linhas = array_slice(lerCsvExportado($arquivo->path), 1);
    $numeros = array_column($linhas, 5);
    expect($numeros)->toHaveCount(count($notas))
        ->and(array_unique($numeros))->toHaveCount(count($notas))
        ->and(collect($numeros)->sort()->values()->all())->toBe(collect(array_keys($notas))->sort()->values()->all())
        ->and($arquivo->notas)->toBe(SubmissionInvoice::query()->count())
        ->and($arquivo->envios)->toBe(Submission::query()->count());

    // Ordem: mês de referência, protocolo, posição da NF.
    $chaves = array_map(fn (array $l): string => substr($l[1], 3).substr($l[1], 0, 2).$l[0], $linhas);
    $ordenadas = $chaves;
    sort($ordenadas);
    expect($chaves)->toBe($ordenadas);
});

it('exporta pelo painel mais de 100 envios sem repetir nem perder NF', function () {
    adminNoPainelDeEnvios();
    $notas = enviosForaDaOrdemDoId(110);

    Livewire::test(ListSubmissions::class)
        ->callAction(TestAction::make('exportar')->table(), ['formato' => 'csv'])
        ->assertHasNoActionErrors();

    $numeros = array_column(array_slice(lerCsvExportado(ultimaExportacao()), 1), 5);
    expect($numeros)->toHaveCount(count($notas))
        ->and(array_unique($numeros))->toHaveCount(count($notas));

    $registro = AuditLog::query()->where('action', 'submission.exported')->sole();
    expect($registro->metadata)->toMatchArray([
        'envios' => Submission::query()->count(),
        'notas' => SubmissionInvoice::query()->count(),
    ]);
});

it('exporta XLSX com o valor como número', function () {
    adminNoPainelDeEnvios();
    $envio = envioComNotas(['1' => '1234.56', '2' => '0.44']);

    Livewire::test(ListSubmissions::class)
        ->callAction(TestAction::make('exportar')->table(), ['formato' => 'xlsx'])
        ->assertHasNoActionErrors();

    $reader = new ReaderXlsx;
    $reader->open(Storage::disk('local')->path(ultimaExportacao()));
    $linhas = [];
    foreach ($reader->getSheetIterator() as $planilha) {
        foreach ($planilha->getRowIterator() as $linha) {
            $linhas[] = $linha->toArray();
        }
    }
    $reader->close();

    expect($linhas)->toHaveCount(3)
        ->and($linhas[0])->toBe(ExportacaoDeEnvios::COLUNAS)
        ->and($linhas[1][0])->toBe($envio->protocol)
        ->and($linhas[1][6])->toEqual(1234.56)
        ->and($linhas[2][6])->toEqual(0.44);
});

it('neutraliza fórmulas no CSV exportado', function () {
    adminNoPainelDeEnvios();
    $empresa = Company::factory()->create(['legal_name' => '=HYPERLINK("http://x")']);
    envioComNotas(['1' => '10.00'], empresa: $empresa);

    Livewire::test(ListSubmissions::class)
        ->callAction(TestAction::make('exportar')->table(), ['formato' => 'csv']);

    expect(lerCsvExportado(ultimaExportacao())[1][3])->toBe('\'=HYPERLINK("http://x")');
});

it('apaga as exportações com mais de 24 horas', function () {
    Storage::disk('local')->put('exportacoes/velha.csv', 'x');
    travelTo(now()->addHours(25));
    Storage::disk('local')->put('exportacoes/nova.csv', 'x');
    touch(Storage::disk('local')->path('exportacoes/nova.csv'), now()->getTimestamp());
    touch(Storage::disk('local')->path('exportacoes/velha.csv'), now()->subHours(25)->getTimestamp());

    artisan('painel:limpar-exportacoes')->assertSuccessful();

    expect(Storage::disk('local')->exists('exportacoes/velha.csv'))->toBeFalse()
        ->and(Storage::disk('local')->exists('exportacoes/nova.csv'))->toBeTrue();
});

// --- Soft delete e somente leitura ---------------------------------------------

it('exclui o envio só logicamente, com motivo na auditoria, e permite restaurar', function () {
    $admin = adminNoPainelDeEnvios();
    $envio = envioComNotas(['1' => '10.00']);

    Livewire::test(ListSubmissions::class)
        ->callAction(TestAction::make('delete')->table($envio), ['motivo' => 'Envio duplicado'])
        ->assertHasNoActionErrors()
        ->assertCanNotSeeTableRecords([$envio]);

    expect(Submission::query()->find($envio->id))->toBeNull()
        ->and(Submission::withTrashed()->find($envio->id)?->trashed())->toBeTrue()
        ->and(SubmissionInvoice::query()->where('submission_id', $envio->id)->count())->toBe(1)
        ->and(SubmissionFile::query()->where('submission_id', $envio->id)->count())->toBe(1);

    $registro = AuditLog::query()->where('action', 'submission.deleted')->sole();
    expect($registro->actor_id)->toBe($admin->id)
        ->and($registro->subject_id)->toBe($envio->id)
        ->and($registro->metadata)->toEqual(['protocol' => $envio->protocol, 'motivo' => 'Envio duplicado']); // toEqual: o MySQL reordena as chaves do JSON

    // O fornecedor não vê mais o envio excluído.
    actingAs($envio->user);
    get(route('fornecedor.envios.show', $envio->uuid))->assertNotFound();
    actingAs($admin, 'admin');

    Livewire::test(ListSubmissions::class)
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$envio])
        ->assertActionDoesNotExist(TestAction::make('forceDelete')->table($envio))
        ->callAction(TestAction::make('restore')->table($envio));

    expect(Submission::query()->find($envio->id))->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'submission.restored')->count())->toBe(1);
});

it('exige o motivo para excluir', function () {
    adminNoPainelDeEnvios();
    $envio = envioComNotas();

    Livewire::test(ListSubmissions::class)
        ->callAction(TestAction::make('delete')->table($envio), ['motivo' => ''])
        ->assertHasActionErrors(['motivo' => 'required']);

    expect($envio->fresh()?->trashed())->toBeFalse();
});

it('não tem como criar nem editar um envio', function () {
    adminNoPainelDeEnvios();
    $envio = envioComNotas();

    expect(SubmissionResource::hasPage('create'))->toBeFalse()
        ->and(SubmissionResource::hasPage('edit'))->toBeFalse()
        ->and(SubmissionResource::canCreate())->toBeFalse()
        ->and(SubmissionResource::canEdit($envio))->toBeFalse()
        ->and(SubmissionResource::canForceDelete($envio))->toBeFalse()
        ->and(Route::has('filament.admin.resources.submissions.edit'))->toBeFalse();

    Livewire::test(ListSubmissions::class)
        ->assertActionDoesNotExist(TestAction::make('edit')->table($envio))
        ->assertActionDoesNotExist(TestAction::make('create'));

    Livewire::test(ViewSubmission::class, ['record' => $envio->uuid])
        ->assertActionDoesNotExist('edit');

    Livewire::test(ArquivosRelationManager::class, ['ownerRecord' => $envio, 'pageClass' => ViewSubmission::class])
        ->assertActionDoesNotExist(TestAction::make('edit')->table($envio->files->first()))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($envio->files->first()))
        ->assertActionDoesNotExist(TestAction::make('create')->table());
});

// --- E-mail de confirmação: reenvio e situação (T5c.1) ---------------------------

it('reenvia o e-mail pelo detalhe com o job da T4 para o envio certo e audita', function () {
    Bus::fake();
    $admin = adminNoPainelDeEnvios();
    $outro = envioComNotas(['9' => '1.00']);
    $envio = envioComNotas(['1' => '10.00'], ['email_sent_at' => now()->subDay(), 'email_attempts' => 1]);

    Livewire::test(ViewSubmission::class, ['record' => $envio->uuid])
        ->assertActionVisible('reenviarEmail')
        ->callAction('reenviarEmail')
        ->assertHasNoActionErrors()
        ->assertNotified('E-mail de confirmação na fila para reenvio.');

    Bus::assertDispatchedTimes(EnviarConfirmacaoDoEnvio::class, 1);
    Bus::assertDispatched(EnviarConfirmacaoDoEnvio::class, fn (EnviarConfirmacaoDoEnvio $job): bool => $job->envio->is($envio) && $job->reenvio === true);
    Bus::assertNotDispatched(EnviarConfirmacaoDoEnvio::class, fn (EnviarConfirmacaoDoEnvio $job): bool => $job->envio->is($outro));

    $registro = AuditLog::query()->where('action', 'submission.email_resent')->sole();
    expect($registro->actor_type)->toBe($admin->getMorphClass())
        ->and($registro->actor_id)->toBe($admin->id)
        ->and($registro->subject_id)->toBe($envio->id)
        ->and($registro->metadata)->toEqual([
            'protocol' => $envio->protocol,
            'situacao_anterior' => 'enviado',
            'tentativas_anteriores' => 1,
        ]);
});

it('reenvia o e-mail pela linha da lista', function () {
    Bus::fake();
    $admin = adminNoPainelDeEnvios();
    $envio = envioComNotas(['1' => '10.00'], ['email_failed_at' => now(), 'email_attempts' => 3, 'email_last_error' => 'TransportException: timeout']);

    Livewire::test(ListSubmissions::class)
        ->callAction(TestAction::make('reenviarEmail')->table($envio))
        ->assertHasNoActionErrors();

    Bus::assertDispatched(EnviarConfirmacaoDoEnvio::class, fn (EnviarConfirmacaoDoEnvio $job): bool => $job->envio->is($envio) && $job->reenvio);

    $registro = AuditLog::query()->where('action', 'submission.email_resent')->sole();
    expect($registro->actor_id)->toBe($admin->id)
        ->and($registro->metadata['situacao_anterior'])->toBe('falhou');
});

it('o reenvio pelo painel manda o e-mail de novo pelo caminho da T4', function () {
    Mail::fake();
    adminNoPainelDeEnvios();
    $envio = envioComNotas(['1' => '10.00'], ['email_sent_at' => now()->subDay(), 'email_attempts' => 1]);

    // Fila "sync" nos testes: o job da T4 roda de verdade.
    Livewire::test(ViewSubmission::class, ['record' => $envio->uuid])
        ->callAction('reenviarEmail');

    Mail::assertSent(EnvioConfirmado::class, fn (EnvioConfirmado $mail): bool => $mail->hasTo($envio->user->email));
    expect($envio->fresh()?->email_attempts)->toBe(2);
});

it('não oferece nem executa o reenvio para envio excluído', function () {
    Bus::fake();
    adminNoPainelDeEnvios();
    $envio = envioComNotas();
    $envio->delete();

    expect(SubmissionResource::podeReenviarEmail($envio))->toBeFalse();

    Livewire::test(ListSubmissions::class)
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords([$envio])
        ->assertActionHidden(TestAction::make('reenviarEmail')->table($envio))
        // Pedido forjado, como se o botão existisse: o servidor não executa.
        ->call('mountAction', 'reenviarEmail', [], ['table' => true, 'recordKey' => (string) $envio->getKey()])
        ->call('callMountedAction');

    Livewire::test(ViewSubmission::class, ['record' => $envio->uuid])
        ->assertActionHidden('reenviarEmail')
        ->call('mountAction', 'reenviarEmail')
        ->call('callMountedAction');

    Bus::assertNotDispatched(EnviarConfirmacaoDoEnvio::class);
    expect(AuditLog::query()->where('action', 'submission.email_resent')->exists())->toBeFalse();
});

it('não reenvia se o envio foi excluído depois que o detalhe abriu', function () {
    Bus::fake();
    adminNoPainelDeEnvios();
    $envio = envioComNotas();

    $pagina = Livewire::test(ViewSubmission::class, ['record' => $envio->uuid])
        ->assertActionVisible('reenviarEmail');

    Submission::query()->whereKey($envio->id)->update(['deleted_at' => now()]);

    $pagina->callAction('reenviarEmail');

    Bus::assertNotDispatched(EnviarConfirmacaoDoEnvio::class);
    expect(AuditLog::query()->where('action', 'submission.email_resent')->exists())->toBeFalse();
});

it('não oferece o reenvio para quem não é admin ativo do painel', function () {
    Bus::fake();
    $envio = envioComNotas();

    // Fornecedor logado no guard dele: não é admin.
    actingAs($envio->user);
    expect(SubmissionResource::podeReenviarEmail($envio))->toBeFalse();
    get(SubmissionResource::getUrl('view', ['record' => $envio]))->assertRedirect();

    // Admin desativado.
    $inativo = Admin::factory()->withMfa()->create(['active' => false]);
    actingAs($inativo, 'admin');
    expect(SubmissionResource::podeReenviarEmail($envio))->toBeFalse();

    Livewire::test(ViewSubmission::class, ['record' => $envio->uuid])
        ->assertActionHidden('reenviarEmail')
        ->call('mountAction', 'reenviarEmail')
        ->call('callMountedAction');

    Bus::assertNotDispatched(EnviarConfirmacaoDoEnvio::class);
});

it('mostra a situação do e-mail na lista', function () {
    adminNoPainelDeEnvios();
    $enviado = envioComNotas(['1' => '1.00'], ['email_sent_at' => now(), 'email_attempts' => 1]);
    $falhou = envioComNotas(['2' => '1.00'], ['email_failed_at' => now(), 'email_attempts' => 3, 'email_last_error' => 'Erro']);
    $reenvioFalhou = envioComNotas(['3' => '1.00'], ['email_sent_at' => now()->subDay(), 'email_failed_at' => now(), 'email_attempts' => 4]);
    $tentando = envioComNotas(['4' => '1.00'], ['email_attempts' => 1]);
    $naFila = envioComNotas(['5' => '1.00']);

    Livewire::test(ListSubmissions::class)
        ->assertTableColumnExists('situacao_email')
        ->assertTableColumnStateSet('situacao_email', 'enviado', $enviado)
        ->assertTableColumnFormattedStateSet('situacao_email', 'Enviado', $enviado)
        ->assertTableColumnStateSet('situacao_email', 'falhou', $falhou)
        ->assertTableColumnFormattedStateSet('situacao_email', 'Falhou', $falhou)
        ->assertTableColumnStateSet('situacao_email', 'falhou', $reenvioFalhou)
        ->assertTableColumnStateSet('situacao_email', 'tentando', $tentando)
        ->assertTableColumnFormattedStateSet('situacao_email', 'Tentando', $tentando)
        ->assertTableColumnStateSet('situacao_email', 'na_fila', $naFila)
        ->assertTableColumnFormattedStateSet('situacao_email', 'Na fila', $naFila);
});

it('filtra pela situação do e-mail', function (string $situacao, string $esperado) {
    adminNoPainelDeEnvios();
    $envios = [
        'enviado' => envioComNotas(['1' => '1.00'], ['email_sent_at' => now(), 'email_attempts' => 1]),
        'falhou' => envioComNotas(['2' => '1.00'], ['email_failed_at' => now(), 'email_attempts' => 3]),
        'reenvio_falhou' => envioComNotas(['3' => '1.00'], ['email_sent_at' => now()->subDay(), 'email_failed_at' => now(), 'email_attempts' => 4]),
        'reenvio_ok' => envioComNotas(['6' => '1.00'], ['email_sent_at' => now(), 'email_failed_at' => now()->subDay(), 'email_attempts' => 4]),
        'tentando' => envioComNotas(['4' => '1.00'], ['email_attempts' => 1]),
        'na_fila' => envioComNotas(['5' => '1.00']),
    ];

    $grupos = [
        'enviado' => ['enviado', 'reenvio_ok'],
        'falhou' => ['falhou', 'reenvio_falhou'],
        'tentando' => ['tentando'],
        'na_fila' => ['na_fila'],
    ];
    $dentro = array_map(fn (string $chave): Submission => $envios[$chave], $grupos[$esperado]);
    $fora = array_values(array_diff_key($envios, array_flip($grupos[$esperado])));

    Livewire::test(ListSubmissions::class)
        ->filterTable('situacao_email', $situacao)
        ->assertCanSeeTableRecords($dentro)
        ->assertCanNotSeeTableRecords($fora);

    // A regra do filtro (SQL) é a mesma da coluna (PHP).
    foreach ($dentro as $envio) {
        expect(SituacaoEmail::doEnvio($envio)->value)->toBe($esperado);
    }
})->with([
    'enviado' => ['enviado', 'enviado'],
    'falhou' => ['falhou', 'falhou'],
    'tentando' => ['tentando', 'tentando'],
    'na fila' => ['na_fila', 'na_fila'],
]);

it('mostra no detalhe a situação e o último erro do e-mail', function () {
    adminNoPainelDeEnvios();
    $envio = envioComNotas(['1' => '1.00'], ['email_failed_at' => now(), 'email_attempts' => 3, 'email_last_error' => 'TransportException: timeout do SES']);

    get(SubmissionResource::getUrl('view', ['record' => $envio]))
        ->assertOk()
        ->assertSee('E-mail de confirmação')
        ->assertSee('Falhou')
        ->assertSee('TransportException: timeout do SES');
});
