<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\startSession;
use function Pest\Laravel\travel;
use function Pest\Laravel\withoutVite;
use function Pest\Laravel\withServerVariables;

beforeEach(function () {
    withoutVite();
    RateLimiter::clear('login-google|127.0.0.1');
});

/**
 * Usuário como o Google devolve no userinfo (OpenID Connect).
 *
 * @param  array<string, mixed>  $sobrescrever
 */
function usuarioGoogle(array $sobrescrever = []): SocialiteUser
{
    $raw = array_merge([
        'sub' => '109876543210987654321',
        'name' => 'Maria Fornecedora',
        'email' => 'maria@agenciavisia.com.br',
        'email_verified' => true,
        'hd' => 'agenciavisia.com.br',
        'picture' => 'https://lh3.googleusercontent.com/a/maria.jpg',
    ], $sobrescrever);

    $raw = array_filter($raw, fn ($valor) => $valor !== null);

    return (new SocialiteUser)->setRaw($raw)->map([
        'id' => $raw['sub'] ?? null,
        'name' => $raw['name'] ?? null,
        'email' => $raw['email'] ?? null,
        'avatar' => $raw['picture'] ?? null,
    ]);
}

function googleDevolve(SocialiteUser|Throwable $resultado): void
{
    $provider = Mockery::mock(GoogleProvider::class);
    $expectativa = $provider->shouldReceive('user');
    $resultado instanceof Throwable ? $expectativa->andThrow($resultado) : $expectativa->andReturn($resultado);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
}

describe('redirect para o Google', function () {
    it('envia hd e prompt=select_account como dica', function () {
        config([
            'services.google.client_id' => 'client-id-de-teste',
            'services.google.client_secret' => 'segredo-de-teste',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);

        $resposta = get(route('auth.google.redirect'))->assertRedirect();

        $url = $resposta->headers->get('Location');
        parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

        expect($url)->toStartWith('https://accounts.google.com/o/oauth2/auth')
            ->and($query['hd'])->toBe('agenciavisia.com.br')
            ->and($query['prompt'])->toBe('select_account');
    });
});

describe('recusa no callback (A3), sem criar usuário', function () {
    it('recusa quando o claim falha', function (array $claims, string $motivo, string $mensagem) {
        googleDevolve(usuarioGoogle($claims));

        get(route('auth.google.callback', ['state' => 'x', 'code' => 'y']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('erro', fn (string $erro) => str_contains($erro, $mensagem));

        assertGuest();
        assertDatabaseCount('users', 0);

        $log = AuditLog::query()->sole();
        expect($log->action)->toBe('login.recusado')
            ->and($log->actor_id)->toBeNull()
            ->and($log->metadata['motivo'] ?? null)->toBe($motivo);
    })->with([
        'hd ausente' => [['hd' => null], 'hd_ausente', 'Acesso permitido apenas para contas Google Workspace @agenciavisia.com.br'],
        'hd de outro domínio' => [['hd' => 'outraempresa.com.br', 'email' => 'maria@outraempresa.com.br'], 'hd_invalido', 'Acesso permitido apenas'],
        'email_verified=false' => [['email_verified' => false], 'email_nao_verificado', 'e-mail ainda não foi verificado'],
        'email_verified ausente' => [['email_verified' => null], 'email_nao_verificado', 'e-mail ainda não foi verificado'],
        'e-mail de outro domínio com hd correto' => [['email' => 'maria@gmail.com'], 'email_fora_do_dominio', 'Acesso permitido apenas'],
        'e-mail de subdomínio com hd correto' => [['email' => 'maria@x.agenciavisia.com.br'], 'email_fora_do_dominio', 'Acesso permitido apenas'],
    ]);

    it('mostra a mensagem em pt-BR na tela de login', function () {
        googleDevolve(usuarioGoogle(['hd' => null]));

        get(route('auth.google.callback'))->assertRedirect(route('login'));

        get(route('login'))
            ->assertOk()
            ->assertSee('Acesso permitido apenas para contas Google Workspace @agenciavisia.com.br');
    });

    it('recusa e audita falha do OAuth (state inválido, acesso negado)', function () {
        googleDevolve(new InvalidStateException);

        get(route('auth.google.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('erro', 'Não foi possível concluir o login com o Google. Tente novamente.');

        assertGuest();
        assertDatabaseCount('users', 0);
        expect(AuditLog::query()->sole()->metadata)->toBe(['motivo' => 'falha_oauth']);
    });

    it('não toma o e-mail de outro usuário já cadastrado', function () {
        $existente = User::factory()->create(['email' => 'maria@agenciavisia.com.br']);
        googleDevolve(usuarioGoogle());

        get(route('auth.google.callback'))->assertRedirect(route('login'));

        assertGuest();
        assertDatabaseCount('users', 1);
        expect($existente->fresh()?->google_id)->toBe($existente->google_id)
            ->and(AuditLog::query()->sole()->metadata['motivo'] ?? null)->toBe('email_em_uso');
    });
});

describe('login aceito (A2)', function () {
    it('cria o usuário no primeiro login', function () {
        Carbon::setTestNow('2027-01-04 09:00:00');
        googleDevolve(usuarioGoogle());

        get(route('auth.google.callback'))->assertRedirect(route('fornecedor.inicio'));

        $user = User::query()->sole();
        assertAuthenticatedAs($user);

        expect($user->google_id)->toBe('109876543210987654321')
            ->and($user->name)->toBe('Maria Fornecedora')
            ->and($user->email)->toBe('maria@agenciavisia.com.br')
            ->and($user->avatar)->toBe('https://lh3.googleusercontent.com/a/maria.jpg')
            ->and($user->password)->toBeNull()
            ->and($user->last_login_at?->toDateTimeString())->toBe('2027-01-04 09:00:00');

        $log = AuditLog::query()->sole();
        expect($log->action)->toBe('login.sucesso')
            ->and($log->actor_id)->toBe($user->id)
            ->and($log->metadata)->toBe(['metodo' => 'google']);
    });

    it('no login recorrente não duplica e atualiza nome, e-mail, avatar e last_login_at', function () {
        $user = User::factory()->create([
            'google_id' => '109876543210987654321',
            'name' => 'Maria Antiga',
            'email' => 'maria.antiga@agenciavisia.com.br',
            'avatar' => 'https://lh3.googleusercontent.com/a/antigo.jpg',
            'last_login_at' => '2026-12-01 08:00:00',
        ]);

        Carbon::setTestNow('2027-01-05 10:30:00');
        googleDevolve(usuarioGoogle(['email' => 'Maria@AgenciaVisia.com.br']));

        get(route('auth.google.callback'))->assertRedirect(route('fornecedor.inicio'));

        assertDatabaseCount('users', 1);
        assertAuthenticatedAs($user);

        $user->refresh();
        expect($user->name)->toBe('Maria Fornecedora')
            ->and($user->email)->toBe('maria@agenciavisia.com.br')
            ->and($user->avatar)->toBe('https://lh3.googleusercontent.com/a/maria.jpg')
            ->and($user->last_login_at?->toDateTimeString())->toBe('2027-01-05 10:30:00');
    });

    it('regenera a sessão no login', function () {
        googleDevolve(usuarioGoogle());

        startSession();
        $idAntes = session()->getId();

        get(route('auth.google.callback'));

        expect(session()->getId())->not->toBe($idAntes);
    });

    it('volta para a página pedida antes do login', function () {
        get(route('fornecedor.inicio'))->assertRedirect(route('login'));

        googleDevolve(usuarioGoogle());

        get(route('auth.google.callback'))->assertRedirect(route('fornecedor.inicio'));
    });
});

describe('sessão e logout', function () {
    it('dura 8 horas', function () {
        expect(config('session.lifetime'))->toBe(480);
    });

    it('protege a área do fornecedor', function () {
        get(route('fornecedor.inicio'))->assertRedirect(route('login'));

        $user = User::factory()->comEmpresa()->create(['name' => 'Maria Fornecedora']);

        actingAs($user)->get(route('fornecedor.inicio'))
            ->assertOk()
            ->assertSee('Olá, Maria Fornecedora');
    });

    it('manda quem já está logado direto para a área do fornecedor', function () {
        actingAs(User::factory()->create())
            ->get(route('login'))
            ->assertRedirect(route('fornecedor.inicio'));
    });

    it('faz logout, invalida a sessão e audita', function () {
        $user = User::factory()->create();

        actingAs($user)->post(route('logout'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Você saiu do portal.');

        assertGuest();

        $log = AuditLog::query()->sole();
        expect($log->action)->toBe('logout')
            ->and($log->actor_id)->toBe($user->id);
    });

    it('não aceita logout por GET', function () {
        actingAs(User::factory()->create())
            ->get('/logout')
            ->assertStatus(405);

        expect(Auth::check())->toBeTrue();
    });

    it('exige login para sair', function () {
        post(route('logout'))->assertRedirect(route('login'));
    });
});

describe('rate limit', function () {
    it('limita o login a 10 tentativas por minuto por IP', function () {
        googleDevolve(usuarioGoogle(['hd' => null]));

        foreach (range(1, 10) as $_) {
            get(route('auth.google.callback'))->assertRedirect(route('login'));
        }

        get(route('auth.google.callback'))
            ->assertStatus(429)
            ->assertSee('Muitas tentativas de login. Aguarde um minuto e tente de novo.');

        get(route('auth.google.redirect'))->assertStatus(429);

        // Outro IP não é afetado.
        withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->get(route('auth.google.callback'))
            ->assertRedirect(route('login'));

        // Passado um minuto, libera de novo.
        travel(61)->seconds();
        get(route('auth.google.callback'))->assertRedirect(route('login'));

        RateLimiter::clear('login-google|10.0.0.2');
    });
});
