<?php

use App\Filament\Resources\Admins\Pages\CreateAdmin;
use App\Filament\Resources\Admins\Pages\EditAdmin;
use App\Filament\Resources\Admins\Pages\ListAdmins;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Services\AdminAccounts;
use Database\Factories\AdminFactory;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function actingAdmin(): Admin
{
    $admin = Admin::factory()->withMfa()->create(['name' => 'Admin Logado']);
    actingAs($admin, 'admin');

    return $admin;
}

function auditFor(string $action, Admin $subject): ?AuditLog
{
    return AuditLog::query()
        ->where('action', $action)
        ->where('subject_type', $subject->getMorphClass())
        ->where('subject_id', $subject->id)
        ->latest('id')
        ->first();
}

// --- php artisan admin:create -------------------------------------------------

it('cria o primeiro admin pelo comando admin:create', function () {
    artisan('admin:create')
        ->expectsQuestion('Nome', 'Marcus Camargo')
        ->expectsQuestion('E-mail', 'Marcus@AgenciaVisia.com.br')
        ->expectsQuestion('Senha', AdminFactory::PASSWORD)
        ->expectsQuestion('Confirme a senha', AdminFactory::PASSWORD)
        ->assertSuccessful();

    $admin = Admin::query()->sole();

    $audit = auditFor('admin.created', $admin);

    expect($admin->name)->toBe('Marcus Camargo')
        ->and($admin->email)->toBe('marcus@agenciavisia.com.br')
        ->and($admin->active)->toBeTrue()
        ->and($admin->hasMultiFactorAuthentication())->toBeFalse()
        ->and(Hash::check(AdminFactory::PASSWORD, $admin->password))->toBeTrue()
        ->and($audit?->actor_id)->toBeNull()
        ->and($audit?->metadata)->toMatchArray(['via' => 'cli']);
});

it('aceita nome e e-mail por opção no admin:create', function () {
    artisan('admin:create', ['--name' => 'Fulana', '--email' => 'fulana@agenciavisia.com.br'])
        ->expectsQuestion('Senha', AdminFactory::PASSWORD)
        ->expectsQuestion('Confirme a senha', AdminFactory::PASSWORD)
        ->assertSuccessful();

    expect(Admin::query()->where('email', 'fulana@agenciavisia.com.br')->exists())->toBeTrue();
});

it('recusa e-mail repetido e senhas que não conferem no admin:create', function () {
    Admin::factory()->create(['email' => 'marcus@agenciavisia.com.br']);

    artisan('admin:create', ['--name' => 'Outro', '--email' => 'MARCUS@agenciavisia.com.br'])
        ->assertFailed();

    artisan('admin:create', ['--name' => 'Outro', '--email' => 'outro@agenciavisia.com.br'])
        ->expectsQuestion('Senha', AdminFactory::PASSWORD)
        ->expectsQuestion('Confirme a senha', AdminFactory::PASSWORD.'x')
        ->expectsOutputToContain('As senhas não conferem.')
        ->assertFailed();

    expect(Admin::query()->count())->toBe(1);
});

it('aplica a política de senha forte (Password::defaults)', function (string $senha) {
    expect(validator(['password' => $senha], ['password' => [Password::defaults()]])->fails())->toBeTrue();
})->with([
    'curta' => 'Ab1!abcd',
    'sem maiúscula' => 'senha-forte-2027!',
    'sem número' => 'Senha-Forte-Sem!',
    'sem símbolo' => 'SenhaForte2027',
]);

// --- CRUD no painel -----------------------------------------------------------

it('lista os admins para quem está logado no painel', function () {
    $logado = actingAdmin();
    $outros = Admin::factory()->count(2)->create();

    Livewire::test(ListAdmins::class)
        ->assertOk()
        ->assertCanSeeTableRecords($outros->push($logado));
});

it('cria um admin pelo painel com senha forte', function () {
    $logado = actingAdmin();

    Livewire::test(CreateAdmin::class)
        ->fillForm([
            'name' => 'Nova Admin',
            'email' => 'Nova@AgenciaVisia.com.br',
            'password' => AdminFactory::PASSWORD,
            'passwordConfirmation' => AdminFactory::PASSWORD,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $nova = Admin::query()->where('email', 'nova@agenciavisia.com.br')->sole();

    expect($nova->active)->toBeTrue()
        ->and(Hash::check(AdminFactory::PASSWORD, $nova->password))->toBeTrue()
        ->and(auditFor('admin.created', $nova)?->actor_id)->toBe($logado->id)
        ->and(auditFor('admin.created', $nova)?->metadata)->toMatchArray(['via' => 'painel']);
});

it('recusa senha fraca ao criar admin pelo painel', function () {
    actingAdmin();

    Livewire::test(CreateAdmin::class)
        ->fillForm([
            'name' => 'Nova Admin',
            'email' => 'nova@agenciavisia.com.br',
            'password' => '12345678',
            'passwordConfirmation' => '12345678',
        ])
        ->call('create')
        ->assertHasFormErrors(['password']);

    expect(Admin::query()->where('email', 'nova@agenciavisia.com.br')->exists())->toBeFalse();
});

it('edita nome e e-mail de um admin e audita os campos alterados', function () {
    $logado = actingAdmin();
    $alvo = Admin::factory()->create();

    Livewire::test(EditAdmin::class, ['record' => $alvo->getRouteKey()])
        ->fillForm(['name' => 'Nome Novo', 'email' => 'novo@agenciavisia.com.br'])
        ->call('save')
        ->assertHasNoFormErrors();

    $alvo->refresh();

    expect($alvo->name)->toBe('Nome Novo')
        ->and($alvo->email)->toBe('novo@agenciavisia.com.br')
        ->and(auditFor('admin.updated', $alvo)?->metadata['fields'])->toEqualCanonicalizing(['name', 'email'])
        ->and(auditFor('admin.updated', $alvo)?->actor_id)->toBe($logado->id)
        ->and(auditFor('admin.updated', $alvo)?->actor_type)->toBe($logado->getMorphClass());
});

it('desativa e reativa um admin pelo painel', function () {
    $logado = actingAdmin();
    $alvo = Admin::factory()->create();

    Livewire::test(ListAdmins::class)
        ->callAction(TestAction::make('deactivate')->table($alvo));

    expect($alvo->refresh()->active)->toBeFalse()
        ->and(auditFor('admin.deactivated', $alvo)->actor_id)->toBe($logado->id);

    Livewire::test(ListAdmins::class)
        ->assertActionHidden(TestAction::make('deactivate')->table($alvo))
        ->callAction(TestAction::make('reactivate')->table($alvo));

    expect($alvo->refresh()->active)->toBeTrue()
        ->and(auditFor('admin.reactivated', $alvo))->not->toBeNull();
});

it('não deixa o admin desativar a si mesmo', function () {
    $logado = actingAdmin();

    Livewire::test(ListAdmins::class)
        ->assertActionHidden(TestAction::make('deactivate')->table($logado));

    expect(fn () => app(AdminAccounts::class)->deactivate($logado, $logado))->toThrow(LogicException::class)
        ->and($logado->refresh()->active)->toBeTrue();
});

it('redefine a senha de outro admin e exige senha forte', function () {
    $logado = actingAdmin();
    $alvo = Admin::factory()->create();
    $novaSenha = 'Outra-Senha-Forte-99#';

    Livewire::test(ListAdmins::class)
        ->callAction(TestAction::make('resetPassword')->table($alvo), [
            'password' => 'fraca',
            'passwordConfirmation' => 'fraca',
        ])
        ->assertHasFormErrors(['password']);

    expect(Hash::check(AdminFactory::PASSWORD, $alvo->refresh()->password))->toBeTrue();

    Livewire::test(ListAdmins::class)
        ->callAction(TestAction::make('resetPassword')->table($alvo), [
            'password' => $novaSenha,
            'passwordConfirmation' => $novaSenha,
        ])
        ->assertHasNoFormErrors();

    expect(Hash::check($novaSenha, $alvo->refresh()->password))->toBeTrue()
        ->and(auditFor('admin.password_reset', $alvo)->actor_id)->toBe($logado->id)
        ->and(json_encode(auditFor('admin.password_reset', $alvo)->metadata))->not->toContain($novaSenha);
});

it('redefine o MFA de outro admin, que volta a ser obrigado a configurá-lo', function () {
    actingAdmin();
    $alvo = Admin::factory()->withMfa()->create();

    Livewire::test(ListAdmins::class)
        ->callAction(TestAction::make('resetMfa')->table($alvo));

    expect($alvo->refresh()->hasMultiFactorAuthentication())->toBeFalse()
        ->and($alvo->app_authentication_recovery_codes)->toBeNull()
        ->and(auditFor('admin.mfa_reset', $alvo))->not->toBeNull();
});

it('não exclui admins (só desativa)', function () {
    actingAdmin();
    $alvo = Admin::factory()->create();

    Livewire::test(ListAdmins::class)
        ->assertActionDoesNotExist(TestAction::make('delete')->table($alvo));

    Livewire::test(EditAdmin::class, ['record' => $alvo->getRouteKey()])
        ->assertActionDoesNotExist('delete');
});

it('guarda o segredo do MFA criptografado no banco', function () {
    $admin = Admin::factory()->withMfa(secret: 'JBSWY3DPEHPK3PXP')->create();

    $bruto = DB::table('admins')->where('id', $admin->id)->value('app_authentication_secret');

    expect($bruto)->not->toBe('JBSWY3DPEHPK3PXP')
        ->and($admin->refresh()->getAppAuthenticationSecret())->toBe('JBSWY3DPEHPK3PXP');
});
