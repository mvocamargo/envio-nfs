<?php

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Support\TextoVersionado;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

beforeEach(function () {
    withoutVite();
});

it('não deixa o fornecedor passar para as outras telas sem aceitar o aviso', function (string $rota) {
    actingAs(User::factory()->create())
        ->get(route($rota))
        ->assertRedirect(route('fornecedor.privacidade.show'));
})->with(['fornecedor.inicio', 'fornecedor.empresa.create', 'fornecedor.empresa.edit']);

it('bloqueia também quem já tem empresa e não aceitou', function () {
    $user = User::factory()->has(Company::factory())->create();

    actingAs($user)->get(route('fornecedor.inicio'))->assertRedirect(route('fornecedor.privacidade.show'));
});

it('mostra o texto versionado do aviso', function () {
    $aviso = TextoVersionado::avisoPrivacidade();

    actingAs(User::factory()->create())
        ->get(route('fornecedor.privacidade.show'))
        ->assertOk()
        ->assertSee('Aviso de privacidade')
        ->assertSee('Versão do texto: '.$aviso->versao)
        ->assertSee('name="aceite"', false);
});

it('exige marcar o aceite', function () {
    $user = User::factory()->create();

    actingAs($user)
        ->post(route('fornecedor.privacidade.aceitar'), [])
        ->assertSessionHasErrors('aceite');

    expect($user->fresh()?->privacy_notice_accepted_at)->toBeNull();
});

it('grava o aceite com a versão do texto, audita e segue para o formulário da empresa', function () {
    $user = User::factory()->create();

    actingAs($user)->get(route('fornecedor.inicio'));

    actingAs($user)
        ->post(route('fornecedor.privacidade.aceitar'), ['aceite' => '1'])
        ->assertRedirect(route('fornecedor.inicio'));

    $user->refresh();
    expect($user->privacy_notice_accepted_at)->not->toBeNull()
        ->and($user->privacy_notice_version)->toBe(TextoVersionado::avisoPrivacidade()->versao)
        ->and($user->aceitouAvisoPrivacidade())->toBeTrue();

    expect(AuditLog::query()->where('action', 'privacy_notice.accepted')->where('actor_id', $user->id)->exists())->toBeTrue();

    // Sem empresa, o próximo passo é o formulário.
    actingAs($user)->get(route('fornecedor.inicio'))->assertRedirect(route('fornecedor.empresa.create'));
});

it('pede novo aceite quando muda a versão do texto', function () {
    $user = User::factory()->comEmpresa()->create();
    actingAs($user)->get(route('fornecedor.inicio'))->assertOk();

    $novo = tempnam(sys_get_temp_dir(), 'aviso');
    file_put_contents($novo, "---\nversao: 2027-01-08\n---\n# Aviso de privacidade\n\nTexto definitivo.\n");
    config(['faturamento.aviso_privacidade.arquivo' => $novo]);

    actingAs($user)->get(route('fornecedor.inicio'))->assertRedirect(route('fornecedor.privacidade.show'));
    actingAs($user)->get(route('fornecedor.privacidade.show'))->assertOk()->assertSee('Texto definitivo.');

    actingAs($user)->post(route('fornecedor.privacidade.aceitar'), ['aceite' => '1']);

    expect($user->fresh()?->privacy_notice_version)->toBe('2027-01-08');
    actingAs($user)->get(route('fornecedor.inicio'))->assertOk();

    unlink($novo);
});

it('pode ser desligado por configuração', function () {
    config(['faturamento.aviso_privacidade.ativo' => false]);
    $user = User::factory()->has(Company::factory())->create();

    actingAs($user)->get(route('fornecedor.inicio'))->assertOk();
    actingAs($user)->get(route('fornecedor.privacidade.show'))->assertRedirect(route('fornecedor.inicio'));
});

it('vem ligado por padrão', function () {
    expect(config('faturamento.aviso_privacidade.ativo'))->toBeTrue();
});
