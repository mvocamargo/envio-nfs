<?php

use App\Http\Controllers\Fornecedor\EnvioController;
use App\Livewire\Fornecedor\NovoEnvio;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\SubmissionInvoice;
use App\Models\User;
use App\Rules\PdfValido;
use App\Services\CompanyRegistry;
use App\Services\Envios\NotaDoEnvio;
use App\Services\Envios\RegistroDeEnvios;
use Database\Factories\CompanyFactory;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\delete;
use function Pest\Laravel\get;
use function Pest\Laravel\patch;
use function Pest\Laravel\post;
use function Pest\Laravel\put;
use function Pest\Laravel\travel;
use function Pest\Laravel\withoutVite;

beforeEach(function () {
    withoutVite();
    Storage::fake('s3');
    config(['faturamento.armazenamento.disco' => 's3']);
});

// --- Apoio ----------------------------------------------------------------------

function fornecedorComEmpresa(): User
{
    $user = User::factory()->aceitouAvisoPrivacidade()->create();
    Company::factory()->for($user)->create();

    return $user->fresh() ?? $user;
}

function pdf(string $nome = 'nota.pdf', int $tamanhoMinimo = 0): UploadedFile
{
    $conteudo = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    if ($tamanhoMinimo <= strlen($conteudo)) {
        return UploadedFile::fake()->createWithContent($nome, $conteudo);
    }

    // Arquivo grande sem montar a string na memória: cabeçalho PDF e o resto esparso.
    $tmp = tmpfile();
    fwrite($tmp, $conteudo);
    ftruncate($tmp, $tamanhoMinimo);

    return new File($nome, $tmp);
}

/**
 * Abre o formulário já preenchido.
 *
 * @param  list<array{numero: string, valor: string, arquivos: list<UploadedFile>}>  $notas
 * @return Testable<NovoEnvio>
 */
function formulario(User $user, array $notas, ?string $mes = null): Testable
{
    actingAs($user);
    $teste = Livewire::test(NovoEnvio::class)->set('mes', $mes ?? mes(-1));

    foreach ($notas as $i => $nota) {
        if ($i > 0) {
            $teste->set('notas.'.$i, ['numero' => '', 'valor' => '', 'arquivos' => []]);
        }
        $teste->set("notas.{$i}.numero", $nota['numero'])
            ->set("notas.{$i}.valor", $nota['valor']);
        if ($nota['arquivos'] !== []) {
            $teste->set("notas.{$i}.arquivos", $nota['arquivos']);
        }
    }

    return $teste;
}

/**
 * Faz o caminho normal: revisa (vai ao resumo) e confirma.
 *
 * @param  Testable<NovoEnvio>  $teste
 * @return Testable<NovoEnvio>
 */
function enviar(Testable $teste): Testable
{
    return $teste->call('revisar')->call('confirmar');
}

/**
 * @return array{numero: string, valor: string, arquivos: list<UploadedFile>}
 */
function nota(string $numero, string $valor = '1.000,00', int $pdfs = 1): array
{
    $arquivos = [];
    for ($i = 1; $i <= $pdfs; $i++) {
        $arquivos[] = pdf("nf-{$numero}-{$i}.pdf");
    }

    return ['numero' => $numero, 'valor' => $valor, 'arquivos' => $arquivos];
}

/**
 * Mês relativo ao atual, no formato do formulário (AAAA-MM).
 */
function mes(int $deslocamento): string
{
    return now()->startOfMonth()->addMonths($deslocamento)->format('Y-m');
}

function mesPorExtenso(int $deslocamento, string $formato = 'F \\d\\e Y'): string
{
    return now()->startOfMonth()->addMonths($deslocamento)->locale('pt_BR')->translatedFormat($formato);
}

function objetosNoBucket(): int
{
    return count(Storage::disk('s3')->allFiles());
}

// --- Gravação ---------------------------------------------------------------------

it('grava 1 NF com 1 PDF', function () {
    $user = fornecedorComEmpresa();

    formulario($user, [nota('123', '1.234,56')])
        ->call('revisar')->assertHasNoErrors()->assertSet('etapa', 'resumo')
        ->call('confirmar')->assertHasNoErrors()
        ->assertRedirect();

    $envio = Submission::query()->sole();
    expect($envio->user_id)->toBe($user->id)
        ->and($envio->company_id)->toBe($user->company?->id)
        ->and($envio->reference_month->format('Y-m'))->toBe(mes(-1))
        ->and($envio->total_amount)->toBe('1234.56')
        ->and($envio->protocol)->toMatch('/^'.now()->format('Ymd').'-[2-9A-HJKMNP-TV-Z]{6}$/')
        ->and($envio->invoices)->toHaveCount(1)
        ->and($envio->files)->toHaveCount(1);

    $arquivo = $envio->files->first();
    expect($arquivo->path)->toMatch('#^invoices/'.str_replace('-', '/', mes(-1))."/{$envio->uuid}/[0-9a-f-]{36}\\.pdf$#")
        ->and($arquivo->original_name)->toBe('nf-123-1.pdf')
        ->and($arquivo->mime_type)->toBe('application/pdf')
        ->and($arquivo->sha256)->toBe(hash('sha256', (string) Storage::disk('s3')->get($arquivo->path)))
        ->and($arquivo->size)->toBe(strlen((string) Storage::disk('s3')->get($arquivo->path)))
        ->and($arquivo->submission_invoice_id)->toBe($envio->invoices->first()?->id);

    Storage::disk('s3')->assertExists($arquivo->path);
    expect(objetosNoBucket())->toBe(1);
});

it('recusa confirmar fora da etapa de resumo, sem gravar nem subir arquivo', function () {
    formulario(fornecedorComEmpresa(), [nota('1')])
        ->assertSet('etapa', 'formulario')
        ->call('confirmar')
        ->assertHasErrors(['envio'])
        ->assertSee('Revise os dados no resumo antes de confirmar o envio.')
        ->assertSet('etapa', 'formulario')
        ->assertNoRedirect();

    expect(Submission::query()->count())->toBe(0)
        ->and(SubmissionFile::query()->count())->toBe(0)
        ->and(objetosNoBucket())->toBe(0);
});

it('recusa confirmar depois de voltar do resumo para o formulário', function () {
    formulario(fornecedorComEmpresa(), [nota('1')])
        ->call('revisar')->assertSet('etapa', 'resumo')
        ->call('voltar')
        ->call('confirmar')
        ->assertHasErrors(['envio']);

    expect(Submission::query()->count())->toBe(0)
        ->and(objetosNoBucket())->toBe(0);
});

it('valida de novo ao confirmar se os dados mudarem depois do resumo', function () {
    formulario(fornecedorComEmpresa(), [nota('1')])
        ->call('revisar')->assertSet('etapa', 'resumo')
        ->set('notas.0.valor', '0,00')
        ->call('confirmar')
        ->assertHasErrors(['notas.0.valor'])
        ->assertSet('etapa', 'formulario');

    expect(Submission::query()->count())->toBe(0)
        ->and(objetosNoBucket())->toBe(0);
});

it('grava 5 NFs com 1 PDF cada', function () {
    enviar(formulario(fornecedorComEmpresa(), [nota('1'), nota('2'), nota('3'), nota('4'), nota('5')]))->assertHasNoErrors();

    $envio = Submission::query()->sole();
    expect($envio->invoices->pluck('position')->all())->toBe([1, 2, 3, 4, 5])
        ->and($envio->invoices->pluck('number')->all())->toBe(['1', '2', '3', '4', '5'])
        ->and($envio->files)->toHaveCount(5)
        ->and(objetosNoBucket())->toBe(5);
});

it('grava 1 NF com 5 PDFs', function () {
    enviar(formulario(fornecedorComEmpresa(), [nota('NF-77', '10,00', pdfs: 5)]))->assertHasNoErrors();

    $nf = SubmissionInvoice::query()->sole();
    expect($nf->files)->toHaveCount(5)
        ->and($nf->files->pluck('position')->all())->toBe([1, 2, 3, 4, 5])
        ->and(objetosNoBucket())->toBe(5);
});

it('o total confere com a soma das NFs', function () {
    enviar(formulario(fornecedorComEmpresa(), [
        nota('A1', '1.234,56'),
        nota('A2', '0,01'),
        nota('A3', '10.000,00'),
        nota('A4', '999,9'),
    ]))->assertHasNoErrors();

    $envio = Submission::query()->sole();
    $soma = $envio->invoices->sum(fn (SubmissionInvoice $nf) => (int) round((float) $nf->amount * 100));

    expect($envio->invoices->pluck('amount')->all())->toBe(['1234.56', '0.01', '10000.00', '999.90'])
        ->and($envio->total_amount)->toBe('12234.47')
        ->and($soma)->toBe(1223447);
});

it('mostra o resumo com empresa, conta mascarada, NFs, arquivos e total antes de gravar', function () {
    $user = fornecedorComEmpresa();
    $empresa = Company::query()->where('user_id', $user->id)->sole();
    $empresa->forceFill(['account' => '1234567-8'])->save();

    formulario($user, [nota('555', '1.500,00'), nota('556', '500,50', pdfs: 2)])
        ->call('revisar')
        ->assertSet('etapa', 'resumo')
        ->assertSee($empresa->legal_name)
        ->assertSee($empresa->cnpjFormatado())
        ->assertSee('••••••7-8')
        ->assertDontSee('1234567-8')
        ->assertSee('declarou que a conta é de titularidade')
        ->assertSee(['555', 'nf-555-1.pdf', 'R$ 1.500,00', '556', 'nf-556-1.pdf', 'nf-556-2.pdf', 'R$ 500,50'])
        ->assertSee('R$ 2.000,50')
        ->assertSee(mesPorExtenso(-1));

    expect(Submission::query()->count())->toBe(0)
        ->and(objetosNoBucket())->toBe(0);
});

it('avisa no resumo se já houve envio no mesmo mês (P4) e se o número de NF já foi enviado (A15)', function () {
    $user = fornecedorComEmpresa();

    enviar(formulario($user, [nota('9001')], mes(-2)))->assertHasNoErrors();

    formulario($user, [nota('77')], mes(-3))->call('revisar')
        ->assertDontSee('Você já fez um envio para')
        ->assertDontSee('A empresa já enviou antes');

    formulario($user, [nota(' 9001 '), nota('12')], mes(-2))->call('revisar')
        ->assertSee('Você já fez um envio para '.mesPorExtenso(-2))
        ->assertSee('A empresa já enviou antes a NF')
        ->assertSee('9001');
});

it('o aviso de NF repetida ignora maiúsculas e espaços e não olha outras empresas', function () {
    $user = fornecedorComEmpresa();
    enviar(formulario(fornecedorComEmpresa(), [nota('abc 123')]))->assertHasNoErrors();

    formulario($user, [nota('ABC123')])->call('revisar')->assertDontSee('A empresa já enviou antes');

    enviar(formulario($user, [nota('xyz 9')]))->assertHasNoErrors();
    formulario($user, [nota('XYZ9')])->call('revisar')->assertSee('A empresa já enviou antes a NF');
});

// --- Recusas ------------------------------------------------------------------------

it('recusa envio sem nenhum arquivo', function () {
    formulario(fornecedorComEmpresa(), [['numero' => '1', 'valor' => '10,00', 'arquivos' => []]])
        ->call('revisar')
        ->assertHasErrors(['notas.0.arquivos', 'arquivos'])
        ->assertSee('Anexe pelo menos 1 PDF à NF 1.')
        ->assertSee('Anexe pelo menos 1 PDF ao envio.')
        ->assertSet('etapa', 'formulario');

    expect(Submission::query()->count())->toBe(0);
});

it('recusa 6 arquivos no envio', function () {
    formulario(fornecedorComEmpresa(), [nota('1', pdfs: 3), nota('2', pdfs: 3)])
        ->call('revisar')
        ->assertHasErrors(['arquivos'])
        ->assertSee('Cada envio pode ter no máximo 5 PDFs no total; este tem 6.');

    expect(Submission::query()->count())->toBe(0)->and(objetosNoBucket())->toBe(0);
});

it('recusa NF sem PDF mesmo quando outra NF tem', function () {
    formulario(fornecedorComEmpresa(), [nota('1'), ['numero' => '2', 'valor' => '10,00', 'arquivos' => []]])
        ->call('revisar')
        ->assertHasErrors(['notas.1.arquivos'])
        ->assertSee('Anexe pelo menos 1 PDF à NF 2.');

    expect(Submission::query()->count())->toBe(0);
});

it('recusa 6 NFs', function () {
    $teste = formulario(fornecedorComEmpresa(), [nota('1'), nota('2'), nota('3'), nota('4'), nota('5')]);

    // O botão não deixa passar de 5…
    $teste->call('adicionarNota')->assertCount('notas', 5);

    // …e o servidor recusa uma 6ª NF forjada.
    $teste->set('notas.5', ['numero' => '6', 'valor' => '1,00', 'arquivos' => []])
        ->call('revisar')
        ->assertHasErrors(['notas'])
        ->assertSee('Cada envio pode ter no máximo 5 NFs.');

    expect(Submission::query()->count())->toBe(0);
});

it('recusa número de NF repetido no envio, sem diferenciar maiúsculas e espaços', function () {
    formulario(fornecedorComEmpresa(), [nota('ab 12'), nota(' AB12 ')])
        ->call('revisar')
        ->assertHasErrors(['notas.1.numero'])
        ->assertSee('está repetido neste envio (NF 1 e NF 2)');

    expect(Submission::query()->count())->toBe(0)->and(objetosNoBucket())->toBe(0);
});

it('recusa valor zero ou negativo', function (string $valor) {
    formulario(fornecedorComEmpresa(), [nota('1', $valor)])
        ->call('revisar')
        ->assertHasErrors(['notas.0.valor'])
        ->assertSee('O valor da NF 1 precisa ser maior que zero.');

    expect(Submission::query()->count())->toBe(0);
})->with(['0', '0,00', '-10,00', '-0,01']);

it('recusa valor fora do formato brasileiro', function (string $valor) {
    formulario(fornecedorComEmpresa(), [nota('1', $valor)])
        ->call('revisar')
        ->assertHasErrors(['notas.0.valor'])
        ->assertSee('O valor da NF 1 não é válido.');
})->with(['abc', '1.2.3', '10,999', '1,234.56']);

it('recusa arquivo .pdf falso (outro MIME)', function () {
    $png = UploadedFile::fake()->image('nota.pdf', 10, 10);
    $texto = UploadedFile::fake()->createWithContent('nota2.pdf', 'isto não é um PDF');

    formulario(fornecedorComEmpresa(), [['numero' => '1', 'valor' => '10,00', 'arquivos' => [$png, $texto]]])
        ->call('revisar')
        ->assertHasErrors(['notas.0.arquivos.0', 'notas.0.arquivos.1'])
        ->assertSee('O arquivo "nota.pdf" não é um PDF válido.')
        ->assertSee('O arquivo "nota2.pdf" não é um PDF válido.');

    expect(Submission::query()->count())->toBe(0)->and(objetosNoBucket())->toBe(0);
});

it('recusa arquivo que diz ser PDF mas não começa com %PDF-', function () {
    // finfo reconhece "%PDF-" adiante no buffer em alguns casos; a assinatura tem de estar no início.
    $arquivo = UploadedFile::fake()->createWithContent('nota.pdf', "lixo\n%PDF-1.4\n%%EOF\n");

    formulario(fornecedorComEmpresa(), [['numero' => '1', 'valor' => '10,00', 'arquivos' => [$arquivo]]])
        ->call('revisar')
        ->assertHasErrors(['notas.0.arquivos.0']);

    expect(Submission::query()->count())->toBe(0);
});

it('recusa arquivo acima de 10 MB', function () {
    $grande = pdf('grande.pdf', 10 * 1024 * 1024 + 1);

    // O upload temporário do Livewire já recusa o arquivo, com mensagem clara…
    $teste = formulario(fornecedorComEmpresa(), [['numero' => '1', 'valor' => '10,00', 'arquivos' => [$grande]]])
        ->assertHasErrors(['notas.0.arquivos.0'])
        ->assertSee('Cada PDF pode ter no máximo 10 MB.')
        ->assertCount('notas.0.arquivos', 0);

    // …e o envio não passa sem PDF.
    $teste->call('revisar')->assertHasErrors(['notas.0.arquivos']);

    expect(Submission::query()->count())->toBe(0)->and(objetosNoBucket())->toBe(0);
});

it('a regra do PDF também recusa acima de 10 MB no servidor, com o nome do arquivo', function () {
    $validador = Validator::make(
        ['arquivo' => pdf('grande.pdf', 10 * 1024 * 1024 + 1)],
        ['arquivo' => [new PdfValido]],
    );

    expect($validador->fails())->toBeTrue()
        ->and($validador->errors()->first('arquivo'))->toBe('O arquivo "grande.pdf" tem mais de 10 MB. Cada PDF pode ter no máximo 10 MB.');
});

it('o upload temporário recusa arquivo que não é PDF, com mensagem clara', function () {
    formulario(fornecedorComEmpresa(), [['numero' => '1', 'valor' => '10,00', 'arquivos' => [UploadedFile::fake()->create('planilha.xlsx', 10, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')]]])
        ->assertHasErrors(['notas.0.arquivos.0'])
        ->assertSee('Envie só arquivos PDF.');
});

it('aceita PDF de exatamente 10 MB', function () {
    enviar(formulario(fornecedorComEmpresa(), [['numero' => '1', 'valor' => '10,00', 'arquivos' => [pdf('limite.pdf', 10 * 1024 * 1024)]]]))
        ->assertHasNoErrors();

    expect(SubmissionFile::query()->sole()->size)->toBe(10 * 1024 * 1024);
});

it('recusa mês de referência futuro ou inválido', function (Closure|string $mes, string $mensagem) {
    $mes = $mes instanceof Closure ? $mes() : $mes;
    formulario(fornecedorComEmpresa(), [nota('1')], $mes)
        ->call('revisar')
        ->assertHasErrors(['mes'])
        ->assertSee($mensagem);

    expect(Submission::query()->count())->toBe(0);
})->with([
    'mês seguinte' => [fn () => mes(1), 'O mês de referência não pode ser um mês futuro.'],
    'vazio' => ['', 'Informe o mês de referência do envio.'],
    'formato errado' => ['12/2026', 'Informe o mês de referência no formato mês/ano.'],
    'mês 13' => ['2026-13', 'Informe o mês de referência no formato mês/ano.'],
]);

it('aceita o mês corrente como referência', function () {
    enviar(formulario(fornecedorComEmpresa(), [nota('1')], mes(0)))->assertHasNoErrors();

    expect(Submission::query()->sole()->reference_month->format('Y-m-d'))->toBe(mes(0).'-01');
});

it('recusa número de NF com caracteres inválidos', function () {
    formulario(fornecedorComEmpresa(), [nota('<script>')])
        ->call('revisar')
        ->assertHasErrors(['notas.0.numero']);
});

it('os limites vêm de config/faturamento.php', function () {
    config(['faturamento.max_nfs_por_envio' => 2, 'faturamento.max_pdfs_por_envio' => 2]);

    $teste = formulario(fornecedorComEmpresa(), [nota('1'), nota('2')]);
    $teste->call('adicionarNota')->assertCount('notas', 2);

    formulario(fornecedorComEmpresa(), [nota('1', pdfs: 3)])
        ->call('revisar')
        ->assertSee('Cada envio pode ter no máximo 2 PDFs no total; este tem 3.');

    config(['faturamento.max_mb_por_pdf' => 1]);
    formulario(fornecedorComEmpresa(), [['numero' => '1', 'valor' => '1,00', 'arquivos' => [pdf('a.pdf', 1024 * 1024 + 1)]]])
        ->call('revisar')
        ->assertSee('tem mais de 1 MB');
});

it('a regra de upload temporário do Livewire aceita só PDF de até 10 MB numa pasta privada (A18)', function () {
    expect(config('livewire.temporary_file_upload.rules'))->toBe(['required', 'file', 'mimes:pdf', 'max:10240'])
        ->and(config('livewire.temporary_file_upload.directory'))->toBe('livewire-tmp')
        ->and(config('livewire.temporary_file_upload.preview_mimes'))->toBe([]);

    $disco = config('livewire.temporary_file_upload.disk');
    expect($disco)->not->toBe('public')
        ->and(config("filesystems.disks.{$disco}.visibility"))->not->toBe('public')
        ->and(config("filesystems.disks.{$disco}.url"))->toBeNull();
});

// --- Atomicidade (A5) ------------------------------------------------------------------

it('falha no S3 no meio do envio não deixa registro nem objeto', function () {
    $user = fornecedorComEmpresa();
    $teste = formulario($user, [nota('1'), nota('2'), nota('3')]);

    // O disco aceita os 2 primeiros PDFs e falha no 3º.
    $real = Storage::disk('s3');
    $falho = Mockery::mock($real)->makePartial();
    $gravados = 0;
    $falho->shouldReceive('writeStream')->andReturnUsing(function (...$args) use ($real, &$gravados) {
        if (++$gravados === 3) {
            return false;
        }

        return $real->writeStream(...$args);
    });
    Storage::set('s3', $falho);

    enviar($teste)
        ->assertHasErrors(['envio'])
        ->assertSee('Não foi possível concluir o envio agora e nada foi gravado.')
        ->assertNoRedirect();

    expect($gravados)->toBe(3)
        ->and(Submission::query()->count())->toBe(0)
        ->and(SubmissionInvoice::query()->count())->toBe(0)
        ->and(SubmissionFile::query()->count())->toBe(0)
        ->and(count($real->allFiles()))->toBe(0);
});

it('falha no banco depois do upload apaga os objetos já enviados', function () {
    $user = fornecedorComEmpresa();
    $teste = formulario($user, [nota('1', pdfs: 2), nota('2')]);

    // O 2º arquivo da NF falha ao gravar no banco.
    $inseridos = 0;
    SubmissionFile::creating(function () use (&$inseridos) {
        if (++$inseridos === 2) {
            throw new RuntimeException('Falha simulada no banco.');
        }
    });

    enviar($teste)->assertHasErrors(['envio']);

    expect($inseridos)->toBe(2)
        ->and(Submission::query()->count())->toBe(0)
        ->and(SubmissionInvoice::query()->count())->toBe(0)
        ->and(SubmissionFile::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'submission.created')->count())->toBe(0)
        ->and(objetosNoBucket())->toBe(0);
});

// --- Snapshot (A4) ----------------------------------------------------------------------

it('mudar a empresa (inclusive o CNPJ) depois do envio não altera o snapshot', function () {
    $user = fornecedorComEmpresa();
    $empresa = $user->company;
    assert($empresa instanceof Company);
    $original = ['cnpj' => $empresa->cnpj, 'legal_name' => $empresa->legal_name, 'account' => $empresa->account, 'pix_key' => $empresa->pix_key];

    enviar(formulario($user, [nota('1')]))->assertHasNoErrors();

    actingAs($user);
    app(CompanyRegistry::class)->atualizar($empresa, [
        'cnpj' => CompanyFactory::cnpj(alfanumerico: true),
        'legal_name' => 'Outra Razão Social Ltda',
        'account' => '99999-9',
        'pix_key' => 'outra@exemplo.com',
    ], declarou: true);

    $empresa->refresh();
    expect($empresa->cnpj)->not->toBe($original['cnpj']);

    $snapshot = Submission::query()->sole()->company_snapshot;
    expect($snapshot['cnpj'])->toBe($original['cnpj'])
        ->and($snapshot['legal_name'])->toBe($original['legal_name'])
        ->and($snapshot['account'])->toBe($original['account'])
        ->and($snapshot['pix_key'])->toBe($original['pix_key']);
});

it('grava o snapshot criptografado no banco', function () {
    $user = fornecedorComEmpresa();
    enviar(formulario($user, [nota('1')]))->assertHasNoErrors();

    $bruto = (string) DB::table('submissions')->value('company_snapshot');

    expect($bruto)->not->toContain((string) $user->company?->cnpj)
        ->and($bruto)->not->toContain((string) $user->company?->legal_name)
        ->and(Submission::query()->sole()->company_snapshot['cnpj'])->toBe($user->company?->cnpj);
});

// --- Idempotência e limite (A6) ----------------------------------------------------------

it('o mesmo token de idempotência gera 1 envio só', function () {
    $teste = formulario(fornecedorComEmpresa(), [nota('1'), nota('2')]);

    enviar($teste)->assertHasNoErrors();
    $primeiro = Submission::query()->sole();

    // Duplo clique / reenvio do mesmo formulário.
    enviar($teste)->assertHasNoErrors()
        ->assertRedirect(route('fornecedor.envios.show', $primeiro));

    expect(Submission::query()->count())->toBe(1)
        ->and(SubmissionFile::query()->count())->toBe(2)
        ->and(objetosNoBucket())->toBe(2);
});

it('o serviço devolve o envio existente para o mesmo token, sem subir arquivos de novo', function () {
    $user = fornecedorComEmpresa();
    $empresa = $user->company;
    assert($empresa instanceof Company);
    $notas = [new NotaDoEnvio('1', 1000, [pdf()])];
    $registro = app(RegistroDeEnvios::class);

    $a = $registro->registrar($user, $empresa, now()->subMonth(), $notas, 'mesmo-token');
    $b = $registro->registrar($user, $empresa, now()->subMonth(), $notas, 'mesmo-token');

    expect($b->is($a))->toBeTrue()
        ->and(Submission::query()->count())->toBe(1)
        ->and(objetosNoBucket())->toBe(1);
});

it('reenviar o token de um envio excluído pelo painel não gera erro nem envio novo', function () {
    $user = fornecedorComEmpresa();
    $empresa = $user->company;
    assert($empresa instanceof Company);
    $notas = [new NotaDoEnvio('1', 1000, [pdf()])];
    $registro = app(RegistroDeEnvios::class);

    $a = $registro->registrar($user, $empresa, now()->subMonth(), $notas, 'token-excluido');
    $a->delete();
    $b = $registro->registrar($user, $empresa, now()->subMonth(), $notas, 'token-excluido');

    expect($b->is($a))->toBeTrue()
        ->and(Submission::query()->withTrashed()->count())->toBe(1)
        ->and(objetosNoBucket())->toBe(1);
});

it('cada abertura do formulário tem um token próprio', function () {
    $user = fornecedorComEmpresa();
    actingAs($user);

    $a = Livewire::test(NovoEnvio::class)->get('token');
    $b = Livewire::test(NovoEnvio::class)->get('token');

    expect($a)->toBeString()->toMatch('/^[0-9a-f-]{36}$/');
    expect($a)->not->toBe($b);
});

it('o token não pode ser trocado pelo navegador', function () {
    actingAs(fornecedorComEmpresa());

    expect(fn () => Livewire::test(NovoEnvio::class)->set('token', 'outro'))->toThrow(Exception::class);
});

it('limita a 10 envios por hora por fornecedor', function () {
    $user = fornecedorComEmpresa();
    RateLimiter::clear('envios:'.$user->id);

    for ($i = 1; $i <= 10; $i++) {
        enviar(formulario($user, [nota("N{$i}")]))->assertHasNoErrors();
    }

    enviar(formulario($user, [nota('N11')]))
        ->assertHasErrors(['envio'])
        ->assertSee('Você fez muitos envios na última hora.');

    expect(Submission::query()->count())->toBe(10);

    // Outro fornecedor não é afetado.
    enviar(formulario(fornecedorComEmpresa(), [nota('X')]))->assertHasNoErrors();

    // Depois de 1 hora libera.
    travel(61)->minutes();
    enviar(formulario($user, [nota('N11')]))->assertHasNoErrors();
});

it('o botão de confirmar fica desabilitado durante o envio', function () {
    formulario(fornecedorComEmpresa(), [nota('1')])
        ->call('revisar')
        ->assertSeeHtml('wire:submit="confirmar"')
        ->assertSeeHtml('wire:loading.attr="disabled"');
});

// --- Sucesso, Meus envios e download (A8) -------------------------------------------------

it('mostra a tela de sucesso com o protocolo', function () {
    $user = fornecedorComEmpresa();
    enviar(formulario($user, [nota('1')]))
        ->assertRedirect(route('fornecedor.envios.show', Submission::query()->sole()));

    $envio = Submission::query()->sole();

    actingAs($user)->withSession(['envio_concluido' => $envio->protocol])
        ->get(route('fornecedor.envios.show', $envio))
        ->assertOk()
        ->assertSee('Envio recebido')
        ->assertSee($envio->protocol);
});

it('lista "Meus envios" com NFs, valores e total, só do próprio fornecedor', function () {
    $user = fornecedorComEmpresa();
    enviar(formulario($user, [nota('NF-1', '100,00'), nota('NF-2', '250,25')]))->assertHasNoErrors();
    enviar(formulario($outro = fornecedorComEmpresa(), [nota('DO-OUTRO', '9,99')]))->assertHasNoErrors();

    $meu = Submission::query()->where('user_id', $user->id)->sole();
    $alheio = Submission::query()->where('user_id', $outro->id)->sole();

    actingAs($user)->get(route('fornecedor.envios.index'))
        ->assertOk()
        ->assertSee($meu->protocol)
        ->assertSee(['NF-1', 'R$ 100,00', 'NF-2', 'R$ 250,25', 'R$ 350,25', mesPorExtenso(-1, 'F/Y')])
        ->assertDontSee($alheio->protocol)
        ->assertDontSee('DO-OUTRO');
});

it('"Meus envios" é somente leitura', function () {
    $envio = Submission::factory()->create();
    actingAs($envio->user);

    $url = '/fornecedor/envios/'.$envio->uuid;

    put($url)->assertStatus(405);
    patch($url)->assertStatus(405);
    delete($url)->assertStatus(405);
    post($url)->assertStatus(405);
});

it('baixa o PDF por URL assinada de 5 minutos, como anexo', function () {
    $user = fornecedorComEmpresa();
    enviar(formulario($user, [nota('1')]))->assertHasNoErrors();
    $envio = Submission::query()->sole();
    $arquivo = $envio->files->first();
    assert($arquivo instanceof SubmissionFile);

    $opcoesRecebidas = null;
    Storage::disk('s3')->buildTemporaryUrlsUsing(function (string $path, DateTimeInterface $expira, array $opcoes) use (&$opcoesRecebidas) {
        $opcoesRecebidas = $opcoes + ['__path' => $path, '__expira' => $expira->getTimestamp()];

        return 'https://bucket.example/'.$path.'?assinado=1';
    });

    actingAs($user)->get(route('fornecedor.envios.arquivos.download', [$envio, $arquivo]))
        ->assertRedirect('https://bucket.example/'.$arquivo->path.'?assinado=1');

    expect($opcoesRecebidas['__path'])->toBe($arquivo->path)
        ->and($opcoesRecebidas['__expira'])->toBe(now()->addMinutes(5)->getTimestamp())
        ->and($opcoesRecebidas['ResponseContentDisposition'])->toBe('attachment; filename=nf-1-1.pdf')
        ->and($opcoesRecebidas['ResponseContentType'])->toBe('application/pdf');

    expect(AuditLog::query()->where('action', 'submission.file_downloaded')->count())->toBe(1);
});

it('baixa como anexo mesmo quando o nome original tem %, acentos ou travessão', function (string $original, string $esperado) {
    $user = fornecedorComEmpresa();
    enviar(formulario($user, [nota('1')]))->assertHasNoErrors();
    $envio = Submission::query()->sole();
    $arquivo = $envio->files->first();
    assert($arquivo instanceof SubmissionFile);
    $arquivo->forceFill(['original_name' => $original])->save();

    $opcoesRecebidas = null;
    Storage::disk('s3')->buildTemporaryUrlsUsing(function (string $path, DateTimeInterface $expira, array $opcoes) use (&$opcoesRecebidas) {
        $opcoesRecebidas = $opcoes;

        return 'https://bucket.example/'.$path.'?assinado=1';
    });

    actingAs($user)->get(route('fornecedor.envios.arquivos.download', [$envio, $arquivo]))
        ->assertStatus(302)
        ->assertRedirect('https://bucket.example/'.$arquivo->path.'?assinado=1');

    expect($opcoesRecebidas['ResponseContentDisposition'])->toStartWith('attachment;')
        ->toBe($esperado);
})->with([
    'NF 10%.pdf' => ['NF 10%.pdf', "attachment; filename=\"NF 10_.pdf\"; filename*=utf-8''NF%2010%25.pdf"],
    'Nota nº 1 – março.pdf' => ['Nota nº 1 – março.pdf', "attachment; filename=\"Nota n_ 1 _ mar_o.pdf\"; filename*=utf-8''Nota%20n%C2%BA%201%20%E2%80%93%20mar%C3%A7o.pdf"],
]);

it('gera fallback ASCII seguro para qualquer nome de arquivo', function (string $original, string $esperado) {
    expect(EnvioController::dispositionAnexo($original))->toBe($esperado);
})->with([
    'ASCII simples' => ['nf-1.pdf', 'attachment; filename=nf-1.pdf'],
    'barra invertida' => ['pasta\\nf.pdf', 'attachment; filename=pasta_nf.pdf'],
    'só não-ASCII' => ['ção.pdf', "attachment; filename=__o.pdf; filename*=utf-8''%C3%A7%C3%A3o.pdf"],
    'sem nome' => ['.pdf', 'attachment; filename=nota-fiscal.pdf'],
    'só símbolos' => ['%%.pdf', "attachment; filename=nota-fiscal.pdf; filename*=utf-8''%25%25.pdf"],
    'UTF-8 inválido' => ["nf\xff.pdf", 'attachment; filename="nf?.pdf"'],
]);

// --- IDOR ------------------------------------------------------------------------------------

it('o fornecedor A não vê nem baixa envio/arquivo do fornecedor B (IDOR)', function () {
    $a = fornecedorComEmpresa();
    $b = fornecedorComEmpresa();
    enviar(formulario($b, [nota('DE-B')]))->assertHasNoErrors();
    enviar(formulario($a, [nota('DE-A')]))->assertHasNoErrors();

    $envioB = Submission::query()->where('user_id', $b->id)->sole();
    $arquivoB = $envioB->files->first();
    $envioA = Submission::query()->where('user_id', $a->id)->sole();
    $arquivoA = $envioA->files->first();
    assert($arquivoA instanceof SubmissionFile && $arquivoB instanceof SubmissionFile);

    actingAs($a);

    // Detalhe do envio de B.
    get(route('fornecedor.envios.show', $envioB))->assertNotFound();
    // Arquivo de B pelo envio de B.
    get(route('fornecedor.envios.arquivos.download', [$envioB, $arquivoB]))->assertNotFound();
    // Arquivo de B pendurado no envio de A (troca de parâmetro).
    get("/fornecedor/envios/{$envioA->uuid}/arquivos/{$arquivoB->uuid}")->assertNotFound();
    // Arquivo de A pendurado no envio de B.
    get("/fornecedor/envios/{$envioB->uuid}/arquivos/{$arquivoA->uuid}")->assertNotFound();
    // Pelo id numérico também não.
    get("/fornecedor/envios/{$envioB->id}")->assertNotFound();
    // Lista não mostra.
    get(route('fornecedor.envios.index'))->assertDontSee($envioB->protocol)->assertDontSee('DE-B');

    // O próprio A continua conseguindo.
    get(route('fornecedor.envios.show', $envioA))->assertOk();
    get(route('fornecedor.envios.arquivos.download', [$envioA, $arquivoA]))->assertRedirect();

    expect(AuditLog::query()->where('action', 'submission.file_downloaded')->count())->toBe(1);
});

it('visitante não acessa envios nem downloads', function () {
    $envio = Submission::factory()->create();
    $arquivo = SubmissionFile::factory()->create([
        'submission_invoice_id' => SubmissionInvoice::factory()->create(['submission_id' => $envio->id])->id,
    ]);

    get(route('fornecedor.envios.index'))->assertRedirect(route('login'));
    get(route('fornecedor.envios.create'))->assertRedirect(route('login'));
    get(route('fornecedor.envios.show', $envio))->assertRedirect(route('login'));
    get(route('fornecedor.envios.arquivos.download', [$envio, $arquivo]))->assertRedirect(route('login'));
});

it('fornecedor sem empresa é levado ao cadastro antes de enviar', function () {
    actingAs(User::factory()->aceitouAvisoPrivacidade()->create())
        ->get(route('fornecedor.envios.create'))
        ->assertRedirect(route('fornecedor.empresa.create'));
});

it('a tela de novo envio abre com 1 NF vazia', function () {
    actingAs(fornecedorComEmpresa())
        ->get(route('fornecedor.envios.create'))
        ->assertOk()
        ->assertSee('Novo envio de faturamento')
        ->assertSee('NF 1')
        ->assertSee('Revisar envio');
});

// --- Órfãos ------------------------------------------------------------------------------------

it('o comando lista objetos órfãos antigos e ignora os dos envios e os recentes', function () {
    $user = fornecedorComEmpresa();
    enviar(formulario($user, [nota('1')]))->assertHasNoErrors();
    $gravado = SubmissionFile::query()->sole()->path;

    Storage::disk('s3')->put('invoices/2026/12/perdido/velho.pdf', '%PDF-1.4');
    touch(Storage::disk('s3')->path('invoices/2026/12/perdido/velho.pdf'), now()->subDays(2)->getTimestamp());
    touch(Storage::disk('s3')->path($gravado), now()->subDays(2)->getTimestamp());
    Storage::disk('s3')->put('invoices/2027/01/em-andamento/novo.pdf', '%PDF-1.4');

    artisan('faturamento:orfaos')
        ->expectsOutputToContain('1 objeto(s) órfão(s)')
        ->expectsOutputToContain('invoices/2026/12/perdido/velho.pdf')
        ->doesntExpectOutputToContain($gravado)
        ->doesntExpectOutputToContain('em-andamento')
        ->assertSuccessful();

    // Só lista: nada é apagado.
    Storage::disk('s3')->assertExists('invoices/2026/12/perdido/velho.pdf');
});

it('o comando de órfãos está agendado', function () {
    artisan('schedule:list')
        ->expectsOutputToContain('faturamento:orfaos')
        ->assertSuccessful();
});
