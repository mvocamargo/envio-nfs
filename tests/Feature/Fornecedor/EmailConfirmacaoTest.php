<?php

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Jobs\EnviarConfirmacaoDoEnvio;
use App\Mail\EnvioConfirmado;
use App\Models\Company;
use App\Models\Submission;
use App\Models\SubmissionFile;
use App\Models\SubmissionInvoice;
use App\Models\User;
use App\Services\Envios\NotaDoEnvio;
use App\Services\Envios\RegistroDeEnvios;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Transport\SesTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;
use function Pest\Laravel\travelTo;
use function Pest\Laravel\withoutVite;

beforeEach(function () {
    withoutVite();
    Storage::fake('s3');
    config([
        'faturamento.armazenamento.disco' => 's3',
        'mail.from.address' => 'nao-responda@agenciavisia.com.br',
        'mail.from.name' => 'Portal de Faturamento VISIA',
        'app.name' => 'Portal de Faturamento VISIA',
    ]);
    URL::forceRootUrl('https://nf.agenciavisia.com.br');
    URL::forceScheme('https');
});

// --- Apoio ----------------------------------------------------------------------

/**
 * Fornecedor com dados bancários conhecidos, para conferir a máscara.
 */
function fornecedorDoEmail(): User
{
    $user = User::factory()->aceitouAvisoPrivacidade()->create(['email' => 'fornecedora@exemplo.com.br']);
    Company::factory()->for($user)->create([
        'cnpj' => '11222333000181',
        'legal_name' => 'Fornecedora Exemplo Ltda',
        'trade_name' => 'Exemplo',
        'bank_code' => '341',
        'bank_name' => 'Itaú Unibanco',
        'agency' => '1234',
        'account' => '98765-4',
        'account_type' => AccountType::Corrente,
        'pix_key_type' => PixKeyType::Email,
        'pix_key' => 'financeiro@fornecedora.com.br',
    ]);

    return $user->fresh() ?? $user;
}

function pdfDoEmail(string $nome): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nome, "%PDF-1.4\n%%EOF\n");
}

/**
 * Envio com 3 NFs (uma delas com 2 PDFs), total de R$ 4.691,35.
 */
function registrarEnvioDoEmail(User $user, string $token = 'token-email'): Submission
{
    $company = $user->company;
    expect($company)->not->toBeNull();

    return app(RegistroDeEnvios::class)->registrar($user, $company, now()->subMonth(), [
        new NotaDoEnvio('1001', 123456, [pdfDoEmail('nf-1001.pdf')]),
        new NotaDoEnvio('A-2002', 300000, [pdfDoEmail('nf-2002.pdf'), pdfDoEmail('boleto 2002.pdf')]),
        new NotaDoEnvio('3003', 45679, [pdfDoEmail('nf-3003.pdf')]),
    ], $token);
}

/**
 * Transporte que sempre falha, como um SES fora do ar.
 */
function mailerQuebrado(): void
{
    Mail::extend('quebrado', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('SES indisponível (teste)');
        }

        public function __toString(): string
        {
            return 'quebrado';
        }
    });

    config([
        'mail.mailers.quebrado' => ['transport' => 'quebrado'],
        'mail.default' => 'quebrado',
    ]);
}

// --- Disparo depois do commit -------------------------------------------------------

it('só manda o e-mail depois do commit, com várias NFs, o total e os dados mascarados', function () {
    Mail::fake();
    $user = fornecedorDoEmail();

    $envio = DB::transaction(function () use ($user) {
        $envio = registrarEnvioDoEmail($user);

        // Ainda dentro da transação: nada saiu.
        Mail::assertNothingSent();

        return $envio;
    });

    Mail::assertSentCount(1);
    Mail::assertSent(EnvioConfirmado::class, function (EnvioConfirmado $mail) use ($envio) {
        // Só o fornecedor; nada para o financeiro (P6).
        expect($mail->to)->toHaveCount(1)
            ->and($mail->hasTo('fornecedora@exemplo.com.br'))->toBeTrue()
            ->and($mail->cc)->toBe([])
            ->and($mail->bcc)->toBe([])
            ->and($mail->hasFrom('nao-responda@agenciavisia.com.br'))->toBeTrue()
            ->and($mail->hasSubject("Recebemos o seu faturamento · protocolo {$envio->protocol}"))->toBeTrue();

        $mail->assertSeeInOrderInHtml([
            $envio->protocol,
            now()->format('d/m/Y'),
            $envio->mesReferenciaRotulo(),
            'Fornecedora Exemplo Ltda',
            '11.222.333/0001-81',
            '1001', 'nf-1001.pdf', 'R$ 1.234,56',
            'A-2002', 'nf-2002.pdf', 'boleto 2002.pdf', 'R$ 3.000,00',
            '3003', 'nf-3003.pdf', 'R$ 456,79',
            'Total', 'R$ 4.691,35',
            '341 · Itaú Unibanco',
            '••34',
            'Conta corrente',
            '••••5-4',
            'fi••••@fornecedora.com.br',
        ]);
        $mail->assertSeeInOrderInText(['1001', 'R$ 1.234,56', 'A-2002', 'R$ 3.000,00', '3003', 'R$ 456,79', 'Total: R$ 4.691,35']);

        foreach (['98765-4', 'financeiro@fornecedora.com.br'] as $completo) {
            $mail->assertDontSeeInHtml($completo);
            $mail->assertDontSeeInText($completo);
        }
        $mail->assertDontSeeInHtml('<td>1234</td>', false);
        $mail->assertDontSeeInText('Agência: 1234');

        return true;
    });

    $envio->refresh();
    expect($envio->email_sent_at)->not->toBeNull()
        ->and($envio->email_attempts)->toBe(1)
        ->and($envio->email_failed_at)->toBeNull()
        ->and($envio->email_last_error)->toBeNull();
});

it('não manda e-mail se a transação que gravou o envio for desfeita', function () {
    Mail::fake();
    $user = fornecedorDoEmail();

    expect(fn () => DB::transaction(function () use ($user) {
        registrarEnvioDoEmail($user);

        throw new RuntimeException('falha depois de gravar');
    }))->toThrow(RuntimeException::class);

    Mail::assertNothingSent();
    expect(Submission::query()->count())->toBe(0);
});

it('o job entra na fila só depois do commit', function () {
    $user = fornecedorDoEmail();
    $envio = Submission::factory()->for($user->company)->create();

    $job = new EnviarConfirmacaoDoEnvio($envio);

    expect($job->afterCommit)->toBeTrue()
        ->and($job->tries)->toBe(3)
        ->and($job->backoff())->toBe([60, 300])
        ->and($job->timeout)->toBeLessThan((int) config('queue.connections.database.retry_after'));
});

it('o mesmo token não manda um segundo e-mail', function () {
    Mail::fake();
    $user = fornecedorDoEmail();

    $primeiro = registrarEnvioDoEmail($user, 'mesmo-token');
    $segundo = registrarEnvioDoEmail($user, 'mesmo-token');

    expect($segundo->is($primeiro))->toBeTrue();
    Mail::assertSentCount(1);
});

it('um job repetido não manda o e-mail de novo; o reenvio manda', function () {
    Mail::fake();
    $user = fornecedorDoEmail();
    $envio = registrarEnvioDoEmail($user);
    Mail::assertSentCount(1);

    EnviarConfirmacaoDoEnvio::dispatch($envio);
    Mail::assertSentCount(1);

    EnviarConfirmacaoDoEnvio::dispatch($envio, reenvio: true);
    Mail::assertSentCount(2);
    expect($envio->refresh()->email_attempts)->toBe(2);
});

// --- Falha do mailer, pela fila database (como no cron da hospedagem) ---------------------

it('falha do mailer nas 3 tentativas mantém o envio válido e marca email_failed_at', function () {
    mailerQuebrado();
    config(['queue.default' => 'database']);
    travelTo(Carbon::parse('2027-01-15 10:00:00'));

    $user = fornecedorDoEmail();
    $envio = registrarEnvioDoEmail($user);

    // O job foi para a tabela jobs; nada roda sem o worker.
    expect(DB::table('jobs')->count())->toBe(1)
        ->and($envio->refresh()->email_attempts)->toBe(0);

    // 1ª tentativa: falha e espera 60 s.
    artisan('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();
    $envio->refresh();
    expect($envio->email_attempts)->toBe(1)
        ->and($envio->email_last_error)->toContain('SES indisponível (teste)')
        ->and($envio->email_failed_at)->toBeNull()
        ->and(DB::table('jobs')->count())->toBe(1);

    // Antes do backoff, o cron não pega o job.
    travel(30)->seconds();
    artisan('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();
    expect($envio->refresh()->email_attempts)->toBe(1);

    // 2ª tentativa depois de 60 s; 3ª depois de mais 300 s.
    travel(31)->seconds();
    artisan('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();
    expect($envio->refresh()->email_attempts)->toBe(2);

    travel(301)->seconds();
    artisan('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true])->assertSuccessful();

    $envio->refresh();
    expect($envio->email_attempts)->toBe(3)
        ->and($envio->email_failed_at)->not->toBeNull()
        ->and($envio->email_sent_at)->toBeNull()
        ->and($envio->email_last_error)->toContain('TransportException: SES indisponível (teste)')
        ->and(DB::table('jobs')->count())->toBe(0);

    // O envio continua inteiro e visível para o fornecedor.
    expect(Submission::query()->count())->toBe(1)
        ->and(SubmissionInvoice::query()->where('submission_id', $envio->id)->count())->toBe(3)
        ->and(SubmissionFile::query()->where('submission_id', $envio->id)->count())->toBe(4)
        ->and(Storage::disk('s3')->allFiles())->toHaveCount(4);

    actingAs($user);
    get(route('fornecedor.envios.show', $envio))->assertOk()->assertSee($envio->protocol);
});

it('mesmo numa fila sync, a falha do e-mail não desfaz o envio nem apaga os PDFs', function () {
    mailerQuebrado();
    config(['queue.default' => 'sync']);
    $user = fornecedorDoEmail();

    $envio = registrarEnvioDoEmail($user);

    expect($envio->exists)->toBeTrue()
        ->and(Submission::query()->count())->toBe(1)
        ->and(Storage::disk('s3')->allFiles())->toHaveCount(4)
        ->and($envio->refresh()->email_failed_at)->not->toBeNull()
        ->and($envio->email_sent_at)->toBeNull()
        ->and($envio->email_last_error)->toContain('SES indisponível (teste)');
});

it('o reenvio depois de uma falha final manda o e-mail e limpa a falha', function () {
    $user = fornecedorDoEmail();
    $envio = Submission::factory()->for($user->company)->create();
    $envio->forceFill([
        'email_failed_at' => now(),
        'email_attempts' => 3,
        'email_last_error' => 'TransportException: SES indisponível',
    ])->save();

    Mail::fake();
    EnviarConfirmacaoDoEnvio::dispatch($envio, reenvio: true);

    Mail::assertSent(EnvioConfirmado::class, fn (EnvioConfirmado $mail) => $mail->hasTo('fornecedora@exemplo.com.br'));
    $envio->refresh();
    expect($envio->email_sent_at)->not->toBeNull()
        ->and($envio->email_failed_at)->toBeNull()
        ->and($envio->email_last_error)->toBeNull()
        ->and($envio->email_attempts)->toBe(4);
});

// --- Configuração -------------------------------------------------------------------

it('o remetente vem do .env (MAIL_FROM_ADDRESS)', function () {
    config(['mail.from.address' => 'outro-remetente@agenciavisia.com.br']);
    $user = fornecedorDoEmail();
    $envio = Submission::factory()->for($user->company)->create();

    expect((new EnvioConfirmado($envio))->hasFrom('outro-remetente@agenciavisia.com.br'))->toBeTrue();
});

it('o mailer ses usa a API do SES por HTTPS, não SMTP (A18)', function () {
    config(['services.ses' => ['key' => 'teste', 'secret' => 'teste', 'region' => 'sa-east-1']]);

    $transporte = Mail::mailer('ses')->getSymfonyTransport();

    expect($transporte)->toBeInstanceOf(SesTransport::class);
    $esquema = $transporte instanceof SesTransport ? $transporte->ses()->getEndpoint()->getScheme() : null;
    expect($esquema)->toBe('https');
});

// --- Layout (snapshot) ----------------------------------------------------------------

it('o layout do e-mail confere com o snapshot', function () {
    travelTo(Carbon::parse('2027-01-15 14:35:00', 'America/Sao_Paulo'));
    $user = fornecedorDoEmail();

    $envio = Submission::factory()->for($user->company)->create([
        'uuid' => '0b9e4c4e-7f1a-4f3e-9d39-3c1f0f6f1a11',
        'protocol' => '20270115-K7MPQ2',
        'reference_month' => '2026-12-01',
        'total_amount' => '4691.35',
    ]);
    $nfs = [
        ['1001', '1234.56', [['nf-1001.pdf', 182_000]]],
        ['A-2002', '3000.00', [['nf-2002.pdf', 95_300], ['boleto 2002 & recibo.pdf', 2_400_000]]],
        ['3003', '456.79', [['nota <3003>.pdf', 512]]],
    ];
    foreach ($nfs as $i => [$numero, $valor, $arquivos]) {
        $nf = SubmissionInvoice::factory()->for($envio)->create([
            'position' => $i + 1,
            'number' => $numero,
            'number_normalized' => $numero,
            'amount' => $valor,
        ]);
        foreach ($arquivos as $a => [$nome, $tamanho]) {
            SubmissionFile::factory()->for($nf, 'invoice')->create([
                'submission_id' => $envio->id,
                'position' => $a + 1,
                'original_name' => $nome,
                'size' => $tamanho,
            ]);
        }
    }

    $mail = new EnvioConfirmado($envio->fresh() ?? $envio);

    expect($mail->render())->toMatchSnapshot();

    $texto = view('emails.envio-confirmado-texto', $mail->dados())->render();
    expect($texto)->toMatchSnapshot();
});
