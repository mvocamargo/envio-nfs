<?php

use App\Filament\Pages\Auth\Login;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AdminAccounts;
use Database\Factories\AdminFactory;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * @return Testable<Login>
 */
function attemptAdminLogin(string $email, string $password = AdminFactory::PASSWORD): Testable
{
    return Livewire::test(Login::class)
        ->fillForm(['email' => $email, 'password' => $password])
        ->call('authenticate');
}

function lastAudit(string $action): ?AuditLog
{
    return AuditLog::query()->where('action', $action)->latest('id')->first();
}

// --- Separação entre fornecedor e admin --------------------------------------

it('não deixa um fornecedor logado entrar no /admin', function () {
    $fornecedor = User::factory()->create();

    actingAs($fornecedor, 'web')
        ->get('/admin')
        ->assertRedirect('/admin/login');

    assertGuest('admin');
});

it('não aceita as credenciais de um fornecedor no login do painel', function () {
    $fornecedor = User::factory()->create(['password' => AdminFactory::PASSWORD]);

    attemptAdminLogin($fornecedor->email)->assertHasFormErrors(['email']);

    assertGuest('admin');
});

it('não deixa um admin entrar na área do fornecedor', function () {
    // A área do fornecedor (T1) usa o middleware `auth` do guard `web`. Rota de teste
    // equivalente, para não depender da T1.
    if (! Route::has('login')) {
        Route::get('/_teste/login', fn () => 'login do fornecedor')->name('login');
    }
    Route::middleware(['web', 'auth'])->get('/_teste/area-do-fornecedor', fn () => 'área do fornecedor');
    Route::getRoutes()->refreshNameLookups();

    $admin = Admin::factory()->withMfa()->create();

    // Login direto no guard `admin` (o `actingAs()` também trocaria o guard padrão
    // da aplicação para `admin`, o que não acontece num request real).
    auth('admin')->login($admin);
    assertAuthenticatedAs($admin, 'admin');

    get('/_teste/area-do-fornecedor')
        ->assertRedirect(route('login'));

    assertGuest('web');
});

// --- Admin inativo ------------------------------------------------------------

it('não deixa um admin inativo entrar, mesmo com a senha certa', function () {
    $admin = Admin::factory()->withMfa()->inactive()->create();

    attemptAdminLogin($admin->email)
        ->assertHasFormErrors(['email'])
        ->assertSet('userUndertakingMultiFactorAuthentication', null);

    assertGuest('admin');
    expect(lastAudit('admin.login_failed')->metadata)->toMatchArray(['reason' => 'inactive']);
});

it('derruba a sessão de um admin desativado no próximo request', function () {
    $admin = Admin::factory()->withMfa()->create();
    $outro = Admin::factory()->withMfa()->create();

    actingAs($admin, 'admin')->get('/admin')->assertOk();

    app(AdminAccounts::class)->deactivate($admin, $outro);

    get('/admin')->assertRedirect('/admin/login');
    assertGuest('admin');
    expect(lastAudit('admin.session_revoked')?->subject_id)->toBe($admin->id);

    get('/admin')->assertRedirect('/admin/login');
});

// --- Rate limit ---------------------------------------------------------------

it('bloqueia o login depois de 5 senhas erradas por minuto (e-mail + IP)', function () {
    $admin = Admin::factory()->withMfa()->create();

    foreach (range(1, Login::MAX_ATTEMPTS) as $i) {
        attemptAdminLogin($admin->email, 'senha-errada')->assertHasFormErrors(['email']);
    }

    // A 6ª tentativa é barrada antes de conferir a senha, mesmo que ela esteja certa.
    attemptAdminLogin($admin->email)
        ->assertNotified()
        ->assertSet('userUndertakingMultiFactorAuthentication', null);

    assertGuest('admin');
    expect(AuditLog::query()->where('action', 'admin.login_failed')->count())->toBe(Login::MAX_ATTEMPTS)
        ->and(lastAudit('admin.login_throttled')->metadata)->toMatchArray(['email' => $admin->email]);

    // O bloqueio é por e-mail + IP: outro e-mail do mesmo IP continua podendo tentar.
    $outro = Admin::factory()->withMfa()->create();
    attemptAdminLogin($outro->email)
        ->assertHasNoFormErrors()
        ->assertSet('userUndertakingMultiFactorAuthentication', fn ($value) => filled($value));

    // Passado o minuto, o admin bloqueado volta a poder tentar.
    travel(Login::DECAY_SECONDS + 1)->seconds();
    attemptAdminLogin($admin->email)
        ->assertHasNoFormErrors()
        ->assertSet('userUndertakingMultiFactorAuthentication', fn ($value) => filled($value));
});

it('bloqueia o IP depois de 20 senhas erradas por minuto, somando vários e-mails', function () {
    // Password spraying: o mesmo IP testa uma senha em vários e-mails, sem passar
    // do limite por e-mail + IP em nenhum deles.
    $emails = collect(range(1, Login::MAX_ATTEMPTS_PER_IP))->map(fn ($i) => "alvo{$i}@exemplo.com.br");

    foreach ($emails as $email) {
        attemptAdminLogin($email, 'senha-errada')->assertHasFormErrors(['email']);
    }

    // Um admin válido, nunca tentado antes, também fica barrado nesse IP, mesmo com a senha certa.
    $admin = Admin::factory()->withMfa()->create();
    attemptAdminLogin($admin->email)
        ->assertNotified()
        ->assertSet('userUndertakingMultiFactorAuthentication', null);

    assertGuest('admin');
    expect(AuditLog::query()->where('action', 'admin.login_failed')->count())->toBe(Login::MAX_ATTEMPTS_PER_IP)
        ->and(lastAudit('admin.login_throttled')->metadata)->toMatchArray(['email' => $admin->email, 'scope' => 'ip']);

    // O contador é do IP (os testes do Livewire sempre usam 127.0.0.1).
    expect(RateLimiter::attempts('admin-login-ip:'.hash('sha256', '127.0.0.1')))->toBe(Login::MAX_ATTEMPTS_PER_IP);

    // Passado o minuto, o IP volta a poder tentar.
    travel(Login::DECAY_SECONDS + 1)->seconds();
    attemptAdminLogin($admin->email)
        ->assertHasNoFormErrors()
        ->assertSet('userUndertakingMultiFactorAuthentication', fn ($value) => filled($value));
});

it('não zera o teto por IP quando uma senha está certa', function () {
    $admin = Admin::factory()->withMfa()->create();

    attemptAdminLogin('alvo@exemplo.com.br', 'senha-errada');
    attemptAdminLogin($admin->email)->assertHasNoFormErrors();

    expect(RateLimiter::attempts('admin-login-ip:'.hash('sha256', '127.0.0.1')))->toBe(1);
});

it('zera o contador de tentativas quando a senha está certa', function () {
    $admin = Admin::factory()->withMfa()->create();

    foreach (range(1, Login::MAX_ATTEMPTS - 1) as $i) {
        attemptAdminLogin($admin->email, 'senha-errada');
    }

    attemptAdminLogin($admin->email)->assertHasNoFormErrors();

    expect(RateLimiter::attempts('admin-login:'.hash('sha256', $admin->email.'|127.0.0.1')))->toBe(0);
});

// --- MFA ----------------------------------------------------------------------

it('exige o código do app autenticador depois da senha', function () {
    $mfa = AppAuthentication::make();
    $admin = Admin::factory()->withMfa(secret: $mfa->generateSecret())->create();

    // Senha certa: abre o desafio de MFA, mas ainda não autentica.
    $login = attemptAdminLogin($admin->email)
        ->assertHasNoFormErrors()
        ->assertSet('userUndertakingMultiFactorAuthentication', fn ($value) => filled($value));
    assertGuest('admin');

    // Código errado: continua sem autenticar.
    $login->set('data.multiFactor.app.code', '000000')->call('authenticate');
    assertGuest('admin');

    // Código certo: autentica, registra o login e o horário.
    $login->set('data.multiFactor.app.code', $mfa->getCurrentCode($admin))
        ->call('authenticate')
        ->assertRedirect(Filament::getUrl());

    assertAuthenticatedAs($admin, 'admin');
    expect($admin->refresh()->last_login_at)->not->toBeNull()
        ->and(lastAudit('admin.login')?->actor_id)->toBe($admin->id)
        ->and(lastAudit('admin.login')?->actor_type)->toBe($admin->getMorphClass());
});

it('aceita um código de recuperação no lugar do app, uma única vez', function () {
    $admin = Admin::factory()->withMfa(recoveryCodes: ['codigo-um-recuperacao', 'codigo-dois-recuperacao'])->create();

    attemptAdminLogin($admin->email)
        ->set('data.multiFactor.app.useRecoveryCode', true)
        ->set('data.multiFactor.app.recoveryCode', 'codigo-um-recuperacao')
        ->call('authenticate')
        ->assertRedirect(Filament::getUrl());

    assertAuthenticatedAs($admin, 'admin');
    expect($admin->refresh()->app_authentication_recovery_codes)->toHaveCount(1);
});

it('obriga o admin sem MFA a configurá-lo antes de usar o painel', function () {
    $admin = Admin::factory()->create();

    actingAs($admin, 'admin')
        ->get('/admin')
        ->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());

    get('/admin/admins')->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
});

// --- Auditoria de logout ------------------------------------------------------

it('audita o logout do admin', function () {
    $admin = Admin::factory()->withMfa()->create();

    actingAs($admin, 'admin')->post('/admin/logout')->assertRedirect();

    assertGuest('admin');
    expect(lastAudit('admin.logout')?->actor_id)->toBe($admin->id);
});

it('não audita login de fornecedor como login de admin', function () {
    $fornecedor = User::factory()->create();

    auth('web')->login($fornecedor);

    expect(lastAudit('admin.login'))->toBeNull();
});

// --- Sem self-service e sem Google -------------------------------------------

it('não oferece "esqueci a senha" nem cadastro no painel', function () {
    get('/admin/login')
        ->assertOk()
        ->assertDontSee('password-reset')
        ->assertDontSee('register');

    get('/admin/password-reset/request')->assertNotFound();
    get('/admin/register')->assertNotFound();
});

it('não depende do Google', function () {
    config([
        'services.google' => null,
        'services.google.client_id' => null,
        'services.google.client_secret' => null,
    ]);

    $googleHosts = ['google.com', 'googleapis.com', 'gstatic.com', 'googleusercontent.com'];

    get('/admin/login')->assertOk()->assertDontSee($googleHosts);

    // Fluxo completo sem nenhuma configuração do Google: senha + TOTP.
    $mfa = AppAuthentication::make();
    $admin = Admin::factory()->withMfa(secret: $mfa->generateSecret())->create();

    attemptAdminLogin($admin->email)
        ->set('data.multiFactor.app.code', $mfa->getCurrentCode($admin))
        ->call('authenticate');

    assertAuthenticatedAs($admin, 'admin');

    // A configuração do MFA gera o QR code localmente (data URI), sem serviço externo.
    $semMfa = Admin::factory()->create();
    actingAs($semMfa, 'admin')
        ->get(Filament::getSetUpRequiredMultiFactorAuthenticationUrl())
        ->assertOk()
        ->assertDontSee($googleHosts);
});
