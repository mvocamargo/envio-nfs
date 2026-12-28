<?php

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyChange;
use App\Models\User;
use App\Support\TextoVersionado;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

beforeEach(function () {
    withoutVite();
});

/**
 * @param  array<string, mixed>  $sobrescrever
 * @return array<string, mixed>
 */
function dadosEmpresa(array $sobrescrever = []): array
{
    return [
        'cnpj' => '12.ABC.345/01DE-35',
        'legal_name' => 'Fornecedora Exemplo Ltda',
        'trade_name' => 'Exemplo',
        'bank' => '341 · Itaú Unibanco',
        'agency' => '1234',
        'account' => '56789-0',
        'account_type' => 'corrente',
        'pix_key_type' => 'email',
        'pix_key' => 'Financeiro@Exemplo.com.br',
        'bank_holder_declaration' => '1',
        ...$sobrescrever,
    ];
}

function fornecedorSemEmpresa(): User
{
    return User::factory()->aceitouAvisoPrivacidade()->create();
}

// --- Redirecionamento obrigatório ---------------------------------------------

it('leva o fornecedor sem empresa ao formulário em qualquer rota da área do fornecedor', function (string $rota) {
    actingAs(fornecedorSemEmpresa())
        ->get(route($rota))
        ->assertRedirect(route('fornecedor.empresa.create'));
})->with(['fornecedor.inicio', 'fornecedor.empresa.edit']);

it('não deixa o fornecedor sem empresa salvar alterações', function () {
    actingAs(fornecedorSemEmpresa())
        ->put(route('fornecedor.empresa.update'), dadosEmpresa())
        ->assertRedirect(route('fornecedor.empresa.create'));

    expect(Company::query()->count())->toBe(0);
});

it('mostra o formulário de empresa, com a lista de bancos e os tipos de conta', function () {
    actingAs(fornecedorSemEmpresa())
        ->get(route('fornecedor.empresa.create'))
        ->assertOk()
        ->assertSee('Dados da empresa')
        ->assertSee('data-mascara="cnpj"', false)
        ->assertSee('<datalist id="bancos">', false)
        ->assertSee('341 · Itaú Unibanco')
        ->assertSee('Conta corrente')
        ->assertSee('Conta poupança')
        ->assertSee('Conta de pagamento')
        ->assertSee(TextoVersionado::declaracaoTitularidade()->markdown);
});

it('manda quem já tem empresa para "Minha empresa" se abrir o formulário de novo', function () {
    $user = User::factory()->comEmpresa()->create();

    actingAs($user)->get(route('fornecedor.empresa.create'))->assertRedirect(route('fornecedor.empresa.edit'));
    actingAs($user)->post(route('fornecedor.empresa.store'), dadosEmpresa())->assertRedirect(route('fornecedor.empresa.edit'));

    expect(Company::query()->count())->toBe(1);
});

// --- Criação --------------------------------------------------------------------

it('salva a empresa com dados normalizados, declaração e auditoria', function () {
    $user = fornecedorSemEmpresa();

    actingAs($user)
        ->post(route('fornecedor.empresa.store'), dadosEmpresa())
        ->assertRedirect(route('fornecedor.inicio'))
        ->assertSessionHasNoErrors();

    $empresa = $user->company()->firstOrFail();

    expect($empresa->cnpj)->toBe('12ABC34501DE35')
        ->and($empresa->bank_code)->toBe('341')
        ->and($empresa->bank_ispb)->toBe('60701190')
        ->and($empresa->bank_name)->toBe('Itaú Unibanco')
        ->and($empresa->agency)->toBe('1234')
        ->and($empresa->account)->toBe('56789-0')
        ->and($empresa->account_type)->toBe(AccountType::Corrente)
        ->and($empresa->pix_key_type)->toBe(PixKeyType::Email)
        ->and($empresa->pix_key)->toBe('financeiro@exemplo.com.br')
        ->and($empresa->bank_holder_declared_at)->not->toBeNull()
        ->and($empresa->bank_holder_declaration_version)->toBe(TextoVersionado::declaracaoTitularidade()->versao);

    expect(AuditLog::query()->where('action', 'company.created')->where('subject_id', $empresa->id)->exists())->toBeTrue();

    actingAs($user->refresh())->get(route('fornecedor.inicio'))->assertOk()->assertSee('12.ABC.345/01DE-35');
});

it('aceita banco fora da lista como texto livre', function () {
    $user = fornecedorSemEmpresa();

    actingAs($user)
        ->post(route('fornecedor.empresa.store'), dadosEmpresa(['bank' => 'Cooperativa Regional X']))
        ->assertSessionHasNoErrors();

    $empresa = $user->company()->firstOrFail();
    expect($empresa->bank_code)->toBeNull()
        ->and($empresa->bank_ispb)->toBeNull()
        ->and($empresa->bank_name)->toBe('Cooperativa Regional X');
});

it('aceita CNPJ numérico (antigo) válido', function () {
    $user = fornecedorSemEmpresa();

    actingAs($user)
        ->post(route('fornecedor.empresa.store'), dadosEmpresa(['cnpj' => '11.222.333/0001-81']))
        ->assertSessionHasNoErrors();

    expect($user->company()->value('cnpj'))->toBe('11222333000181');
});

it('recusa CNPJ com DV inválido', function () {
    actingAs(fornecedorSemEmpresa())
        ->post(route('fornecedor.empresa.store'), dadosEmpresa(['cnpj' => '12.ABC.345/01DE-36']))
        ->assertSessionHasErrors(['cnpj' => 'O CNPJ informado não é válido.']);

    expect(Company::query()->count())->toBe(0);
});

it('valida a chave Pix pelo tipo', function (string $tipo, string $chave, bool $valida) {
    $resposta = actingAs(fornecedorSemEmpresa())
        ->post(route('fornecedor.empresa.store'), dadosEmpresa(['pix_key_type' => $tipo, 'pix_key' => $chave]));

    $valida ? $resposta->assertSessionHasNoErrors() : $resposta->assertSessionHasErrors('pix_key');
})->with([
    'CPF válido' => ['cpf', '529.982.247-25', true],
    'CPF inválido' => ['cpf', '529.982.247-26', false],
    'CNPJ alfanumérico' => ['cnpj', '12.ABC.345/01DE-35', true],
    'CNPJ inválido' => ['cnpj', '12.ABC.345/01DE-36', false],
    'e-mail' => ['email', 'pix@exemplo.com.br', true],
    'e-mail inválido' => ['email', 'pix@', false],
    'telefone' => ['telefone', '+55 (11) 91234-5678', true],
    'telefone sem DDD' => ['telefone', '91234-5678', false],
    'aleatória' => ['aleatoria', '123e4567-e89b-42d3-a456-426614174000', true],
    'aleatória inválida' => ['aleatoria', 'nao-e-uuid', false],
]);

it('exige todos os campos obrigatórios, inclusive Pix e tipo de conta', function () {
    actingAs(fornecedorSemEmpresa())
        ->post(route('fornecedor.empresa.store'), [])
        ->assertSessionHasErrors([
            'cnpj', 'legal_name', 'bank', 'agency', 'account', 'account_type',
            'pix_key_type', 'pix_key', 'bank_holder_declaration',
        ])
        ->assertSessionDoesntHaveErrors('trade_name');
});

it('recusa tipo de conta fora da lista', function () {
    actingAs(fornecedorSemEmpresa())
        ->post(route('fornecedor.empresa.store'), dadosEmpresa(['account_type' => 'investimento']))
        ->assertSessionHasErrors('account_type');
});

// --- Declaração de titularidade -------------------------------------------------

it('não salva a empresa sem a declaração de titularidade', function () {
    actingAs(fornecedorSemEmpresa())
        ->post(route('fornecedor.empresa.store'), dadosEmpresa(['bank_holder_declaration' => null]))
        ->assertSessionHasErrors('bank_holder_declaration');

    expect(Company::query()->count())->toBe(0);
});

it('volta a exigir a declaração quando muda o CNPJ ou a conta de recebimento', function (array $mudanca) {
    $user = User::factory()->comEmpresa()->create();
    $empresa = $user->company()->firstOrFail();
    $antes = $empresa->only(['cnpj', 'agency', 'account', 'bank_name', 'pix_key']);

    actingAs($user)
        ->put(route('fornecedor.empresa.update'), dadosDe($empresa, [...$mudanca, 'bank_holder_declaration' => null]))
        ->assertSessionHasErrors('bank_holder_declaration');

    expect($empresa->fresh()?->only(array_keys($antes)))->toBe($antes);
})->with([
    'CNPJ' => [['cnpj' => '11.222.333/0001-81']],
    'banco' => [['bank' => '001 · Banco do Brasil']],
    'agência' => [['agency' => '9999']],
    'conta' => [['account' => '11111-1']],
    'tipo de conta' => [['account_type' => 'poupanca']],
    'tipo de Pix' => [['pix_key_type' => 'cnpj', 'pix_key' => '11.222.333/0001-81']],
    'chave Pix' => [['pix_key' => '00000000-0000-4000-8000-000000000000']],
]);

it('não exige nova declaração quando só muda a razão social ou o nome fantasia', function () {
    $user = User::factory()->comEmpresa()->create();
    $empresa = $user->company()->firstOrFail();
    $declaradaEm = $empresa->bank_holder_declared_at;

    actingAs($user)
        ->put(route('fornecedor.empresa.update'), dadosDe($empresa, ['legal_name' => 'Novo Nome Ltda', 'trade_name' => '', 'bank_holder_declaration' => null]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('fornecedor.empresa.edit'));

    $empresa->refresh();
    expect($empresa->legal_name)->toBe('Novo Nome Ltda')
        ->and($empresa->trade_name)->toBeNull()
        ->and($empresa->bank_holder_declared_at?->equalTo($declaradaEm))->toBeTrue();
});

it('grava a nova declaração quando a conta muda com a declaração marcada', function () {
    $user = User::factory()->comEmpresa()->create();
    $empresa = $user->company()->firstOrFail();
    $empresa->forceFill(['bank_holder_declared_at' => now()->subMonth(), 'bank_holder_declaration_version' => 'antiga'])->save();

    actingAs($user)
        ->put(route('fornecedor.empresa.update'), dadosDe($empresa, ['account' => '22222-2']))
        ->assertSessionHasNoErrors();

    $empresa->refresh();
    expect($empresa->account)->toBe('22222-2')
        ->and($empresa->bank_holder_declared_at?->isToday())->toBeTrue()
        ->and($empresa->bank_holder_declaration_version)->toBe(TextoVersionado::declaracaoTitularidade()->versao);
});

// --- Unicidade do CNPJ ------------------------------------------------------------

it('recusa CNPJ já usado por outro usuário no cadastro', function () {
    Company::factory()->create(['cnpj' => '12ABC34501DE35']);

    actingAs(fornecedorSemEmpresa())
        ->post(route('fornecedor.empresa.store'), dadosEmpresa(['cnpj' => '12.abc.345/01de-35']))
        ->assertSessionHasErrors(['cnpj' => 'Este CNPJ já está cadastrado por outro usuário.']);

    expect(Company::query()->count())->toBe(1);
});

it('recusa CNPJ já usado por outro usuário na edição', function () {
    Company::factory()->create(['cnpj' => '11222333000181']);
    $user = User::factory()->comEmpresa()->create();
    $empresa = $user->company()->firstOrFail();

    actingAs($user)
        ->put(route('fornecedor.empresa.update'), dadosDe($empresa, ['cnpj' => '11.222.333/0001-81']))
        ->assertSessionHasErrors(['cnpj' => 'Este CNPJ já está cadastrado por outro usuário.']);

    expect($empresa->fresh()?->cnpj)->not->toBe('11222333000181');
});

it('deixa o fornecedor salvar mantendo o próprio CNPJ', function () {
    $user = User::factory()->comEmpresa()->create();
    $empresa = $user->company()->firstOrFail();

    actingAs($user)
        ->put(route('fornecedor.empresa.update'), dadosDe($empresa))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Nenhum dado foi alterado.');

    expect(CompanyChange::query()->count())->toBe(0);
});

// --- Histórico e auditoria ----------------------------------------------------------

it('registra a edição em company_changes com antes/depois, autor, data e IP', function () {
    $user = User::factory()->comEmpresa()->create();
    $empresa = $user->company()->firstOrFail();
    $contaAntiga = $empresa->account;

    actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->put(route('fornecedor.empresa.update'), dadosDe($empresa, ['account' => '33333-3', 'legal_name' => 'Outra Razão Ltda']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Dados da empresa atualizados.');

    $mudanca = CompanyChange::query()->sole();

    expect($mudanca->company_id)->toBe($empresa->id)
        ->and($mudanca->actor_type)->toBe($user->getMorphClass())
        ->and($mudanca->actor_id)->toBe($user->id)
        ->and($mudanca->ip_address)->toBe('203.0.113.7')
        ->and($mudanca->created_at)->not->toBeNull()
        ->and($mudanca->changed_fields)->toEqualCanonicalizing(['account', 'legal_name'])
        ->and($mudanca->before)->toBe(['legal_name' => $empresa->legal_name, 'account' => $contaAntiga])
        ->and($mudanca->after)->toBe(['legal_name' => 'Outra Razão Ltda', 'account' => '33333-3']);

    // Antes/depois ficam criptografados no banco.
    $bruto = DB::table('company_changes')->where('id', $mudanca->id)->first();
    expect($bruto->before)->not->toContain($contaAntiga)
        ->and($bruto->after)->not->toContain('33333-3')
        ->and(json_decode(Crypt::decryptString($bruto->after), true))->toBe($mudanca->after);

    // Sem troca de CNPJ, não há auditoria de CNPJ.
    expect(AuditLog::query()->where('action', 'company.cnpj_changed')->exists())->toBeFalse();
});

it('registra a troca de CNPJ em company_changes e na auditoria própria', function () {
    $user = User::factory()->comEmpresa()->create();
    $empresa = $user->company()->firstOrFail();
    $cnpjAntigo = $empresa->cnpj;

    actingAs($user)
        ->put(route('fornecedor.empresa.update'), dadosDe($empresa, ['cnpj' => '11.222.333/0001-81']))
        ->assertSessionHasNoErrors();

    expect($empresa->fresh()?->cnpj)->toBe('11222333000181');

    $mudanca = CompanyChange::query()->sole();
    expect($mudanca->before)->toBe(['cnpj' => $cnpjAntigo])
        ->and($mudanca->after)->toBe(['cnpj' => '11222333000181']);

    $auditoria = AuditLog::query()->where('action', 'company.cnpj_changed')->sole();
    expect($auditoria->subject_id)->toBe($empresa->id)
        ->and($auditoria->actor_id)->toBe($user->id)
        ->and($auditoria->metadata)->toMatchArray([
            'cnpj_anterior' => $cnpjAntigo,
            'cnpj_novo' => '11222333000181',
            'company_change_id' => $mudanca->id,
        ]);
});

it('não deixa alterar nem excluir o histórico', function () {
    $user = User::factory()->comEmpresa()->create();
    $empresa = $user->company()->firstOrFail();

    actingAs($user)->put(route('fornecedor.empresa.update'), dadosDe($empresa, ['legal_name' => 'X Ltda']));
    $mudanca = CompanyChange::query()->sole();

    expect(fn () => $mudanca->update(['ip_address' => '1.1.1.1']))->toThrow(LogicException::class)
        ->and(fn () => $mudanca->delete())->toThrow(LogicException::class);
});

// --- Criptografia ---------------------------------------------------------------

it('grava agência, conta e chave Pix criptografadas no banco', function () {
    $user = fornecedorSemEmpresa();

    actingAs($user)->post(route('fornecedor.empresa.store'), dadosEmpresa([
        'agency' => '4321', 'account' => '98765-4', 'pix_key' => 'pix@exemplo.com.br',
    ]))->assertSessionHasNoErrors();

    $bruto = DB::table('companies')->where('user_id', $user->id)->first();

    expect($bruto->agency)->not->toContain('4321')
        ->and($bruto->account)->not->toContain('98765')
        ->and($bruto->pix_key)->not->toContain('pix@exemplo')
        ->and(Crypt::decryptString($bruto->agency))->toBe('4321')
        ->and(Crypt::decryptString($bruto->account))->toBe('98765-4')
        ->and(Crypt::decryptString($bruto->pix_key))->toBe('pix@exemplo.com.br');

    // O CNPJ fica em claro (é público e precisa do índice único).
    expect($bruto->cnpj)->toBe('12ABC34501DE35');
});

// --- Tela "Minha empresa" -------------------------------------------------------

it('mostra a tela "Minha empresa" preenchida e pronta para o celular', function () {
    $user = User::factory()->comEmpresa()->create();
    $empresa = $user->company()->firstOrFail();

    actingAs($user)
        ->get(route('fornecedor.empresa.edit'))
        ->assertOk()
        ->assertSee('Minha empresa')
        ->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1"', false)
        ->assertSee('value="'.$empresa->cnpjFormatado().'"', false)
        ->assertSee('value="'.$empresa->bancoRotulo().'"', false)
        ->assertSee('value="'.$empresa->agency.'"', false)
        ->assertSee('name="_method" value="PUT"', false);
});

/**
 * Dados do formulário de edição a partir da empresa atual.
 *
 * @param  array<string, mixed>  $sobrescrever
 * @return array<string, mixed>
 */
function dadosDe(Company $empresa, array $sobrescrever = []): array
{
    return [
        'cnpj' => $empresa->cnpjFormatado(),
        'legal_name' => $empresa->legal_name,
        'trade_name' => $empresa->trade_name,
        'bank' => $empresa->bancoRotulo(),
        'agency' => $empresa->agency,
        'account' => $empresa->account,
        'account_type' => $empresa->account_type->value,
        'pix_key_type' => $empresa->pix_key_type->value,
        'pix_key' => $empresa->pix_key,
        'bank_holder_declaration' => '1',
        ...$sobrescrever,
    ];
}
