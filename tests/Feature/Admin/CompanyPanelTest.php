<?php

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\HistoricoRelationManager;
use App\Models\Admin;
use App\Models\Company;
use App\Models\CompanyChange;
use App\Models\User;
use App\Services\CompanyRegistry;
use App\Support\Cnpj;
use App\Support\TextoVersionado;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function adminNoPainelDeEmpresas(): Admin
{
    $admin = Admin::factory()->withMfa()->create();
    actingAs($admin, 'admin');

    return $admin;
}

/**
 * Altera a empresa como o fornecedor faria (T2), gerando company_changes.
 *
 * @param  array<string, mixed>  $dados
 */
function alterarEmpresa(Company $empresa, array $dados): CompanyChange
{
    $mudanca = app(CompanyRegistry::class)->atualizar($empresa, $dados, true, $empresa->user);

    expect($mudanca)->toBeInstanceOf(CompanyChange::class);

    return $mudanca;
}

// --- Lista e busca ------------------------------------------------------------

it('lista as empresas no painel', function () {
    adminNoPainelDeEmpresas();
    $empresas = Company::factory()->count(3)->create();

    Livewire::test(ListCompanies::class)
        ->assertOk()
        ->assertCanSeeTableRecords($empresas)
        ->assertTableColumnFormattedStateSet('cnpj', $empresas[0]->cnpjFormatado(), $empresas[0]);
});

it('busca por razão social e nome fantasia', function () {
    adminNoPainelDeEmpresas();
    $acme = Company::factory()->create(['legal_name' => 'Acme Serviços Ltda', 'trade_name' => 'Acme']);
    $beta = Company::factory()->create(['legal_name' => 'Beta Consultoria ME', 'trade_name' => 'Fantasia Beta']);

    Livewire::test(ListCompanies::class)
        ->searchTable('acme serviços')
        ->assertCanSeeTableRecords([$acme])
        ->assertCanNotSeeTableRecords([$beta])
        ->searchTable('Fantasia Beta')
        ->assertCanSeeTableRecords([$beta])
        ->assertCanNotSeeTableRecords([$acme]);
});

it('busca por CNPJ numérico com e sem máscara', function (string $termo) {
    adminNoPainelDeEmpresas();
    $alvo = Company::factory()->create(['cnpj' => '11222333000181']);
    $outra = Company::factory()->create(['cnpj' => '45723174000110']);

    Livewire::test(ListCompanies::class)
        ->searchTable($termo)
        ->assertCanSeeTableRecords([$alvo])
        ->assertCanNotSeeTableRecords([$outra]);
})->with([
    'sem máscara' => '11222333000181',
    'com máscara' => '11.222.333/0001-81',
    'máscara com espaços' => ' 11.222.333 / 0001-81 ',
    'só a raiz, com máscara' => '11.222.333',
]);

it('busca por CNPJ alfanumérico com e sem máscara, em qualquer caixa', function (string $formato) {
    adminNoPainelDeEmpresas();
    $base = '12ABC34501DE';
    $alvo = Company::factory()->create(['cnpj' => $base.Cnpj::digitosVerificadores($base)]);
    $outra = Company::factory()->create(['cnpj' => '11222333000181']);

    expect(Cnpj::valido($alvo->cnpj))->toBeTrue();

    Livewire::test(ListCompanies::class)
        ->searchTable(match ($formato) {
            'cru' => $alvo->cnpj,
            'minúsculas' => strtolower($alvo->cnpj),
            'máscara' => Cnpj::formatar($alvo->cnpj),
            default => strtolower(Cnpj::formatar($alvo->cnpj)),
        })
        ->assertCanSeeTableRecords([$alvo])
        ->assertCanNotSeeTableRecords([$outra]);
})->with(['cru', 'minúsculas', 'máscara', 'máscara em minúsculas']);

it('não devolve todas as empresas quando o termo só tem pontuação', function () {
    adminNoPainelDeEmpresas();
    $empresas = Company::factory()->count(2)->create();

    Livewire::test(ListCompanies::class)
        ->searchTable('./-')
        ->assertCanNotSeeTableRecords($empresas);
});

it('filtra as empresas que trocaram de CNPJ', function () {
    adminNoPainelDeEmpresas();
    $trocou = Company::factory()->create();
    $naoTrocou = Company::factory()->create();
    alterarEmpresa($trocou, ['cnpj' => '11222333000181']);
    alterarEmpresa($naoTrocou, ['legal_name' => 'Outro Nome Ltda']);

    Livewire::test(ListCompanies::class)
        ->assertTableColumnStateSet('trocou_cnpj', true, $trocou)
        ->assertTableColumnStateSet('trocou_cnpj', false, $naoTrocou)
        ->filterTable('trocou_cnpj')
        ->assertCanSeeTableRecords([$trocou])
        ->assertCanNotSeeTableRecords([$naoTrocou]);
});

// --- Detalhe ------------------------------------------------------------------

it('mostra o detalhe com dados bancários, declaração de titularidade e aceite do aviso', function () {
    adminNoPainelDeEmpresas();
    $versaoAviso = TextoVersionado::avisoPrivacidade()->versao;
    $usuario = User::factory()->create([
        'email' => 'financeiro@fornecedor.com.br',
    ]);
    $usuario->forceFill([
        'privacy_notice_accepted_at' => '2027-01-05 14:30:00',
        'privacy_notice_version' => $versaoAviso,
    ])->save();
    $empresa = Company::factory()->for($usuario)->create([
        'cnpj' => '11222333000181',
        'legal_name' => 'Acme Serviços Ltda',
        'agency' => '1234',
        'account' => '98765-4',
        'pix_key' => 'pix@acme.com.br',
        'bank_holder_declared_at' => '2027-01-05 14:35:00',
    ]);

    Livewire::test(ViewCompany::class, ['record' => $empresa->getRouteKey()])
        ->assertOk()
        ->assertSee('Acme Serviços Ltda')
        ->assertSee('11.222.333/0001-81')
        ->assertSee('financeiro@fornecedor.com.br')
        ->assertSee('341 · Itaú Unibanco')
        ->assertSee('1234')
        ->assertSee('98765-4')
        ->assertSee('Conta corrente')
        ->assertSee('Chave aleatória')
        ->assertSee('pix@acme.com.br')
        ->assertSee('05/01/2027 14:35')
        ->assertSee($empresa->bank_holder_declaration_version)
        ->assertSee('05/01/2027 14:30')
        ->assertSee($versaoAviso)
        ->assertDontSee('Esta empresa trocou de CNPJ');
});

it('abre o detalhe pela URL do painel e recusa quem não é admin', function () {
    $empresa = Company::factory()->create(['legal_name' => 'Acme Serviços Ltda']);

    actingAs($empresa->user, 'web')
        ->get(CompanyResource::getUrl('view', ['record' => $empresa]))
        ->assertRedirect('/admin/login');

    adminNoPainelDeEmpresas();

    get(CompanyResource::getUrl('index'))->assertOk()->assertSee('Acme Serviços Ltda');
    get(CompanyResource::getUrl('view', ['record' => $empresa]))->assertOk()->assertSee('Acme Serviços Ltda');
});

// --- Histórico e troca de CNPJ destacada -------------------------------------

it('mostra o histórico de alterações com antes, depois, quem e quando', function () {
    adminNoPainelDeEmpresas();
    $empresa = Company::factory()->create(['legal_name' => 'Nome Antigo Ltda', 'agency' => '1111']);
    $mudanca = alterarEmpresa($empresa, ['legal_name' => 'Nome Novo Ltda', 'agency' => '2222']);

    Livewire::test(HistoricoRelationManager::class, [
        'ownerRecord' => $empresa,
        'pageClass' => ViewCompany::class,
    ])
        ->assertOk()
        ->assertCanSeeTableRecords([$mudanca])
        ->assertTableColumnStateSet('tipo', 'Alteração', $mudanca)
        ->assertSee('Razão social: Nome Antigo Ltda → Nome Novo Ltda')
        ->assertSee('Agência: 1111 → 2222')
        ->assertSee('Fornecedor · '.$empresa->user->email);
});

it('destaca a troca de CNPJ no histórico e no detalhe', function () {
    adminNoPainelDeEmpresas();
    $empresa = Company::factory()->create(['cnpj' => '11222333000181']);
    $base = '12ABC34501DE';
    $novo = $base.Cnpj::digitosVerificadores($base);

    $outra = alterarEmpresa($empresa, ['legal_name' => 'Só o Nome Ltda']);
    $troca = alterarEmpresa($empresa, ['cnpj' => $novo]);

    Livewire::test(HistoricoRelationManager::class, [
        'ownerRecord' => $empresa,
        'pageClass' => ViewCompany::class,
    ])
        ->assertCanSeeTableRecords([$troca, $outra], inOrder: true)
        ->assertTableColumnStateSet('tipo', 'Troca de CNPJ', $troca)
        ->assertTableColumnStateSet('tipo', 'Alteração', $outra)
        ->assertTableColumnStateSet('cnpj', '11.222.333/0001-81 → '.Cnpj::formatar($novo), $troca)
        ->assertTableColumnStateNotSet('cnpj', '11.222.333/0001-81 → '.Cnpj::formatar($novo), $outra)
        ->filterTable('trocou_cnpj')
        ->assertCanSeeTableRecords([$troca])
        ->assertCanNotSeeTableRecords([$outra]);

    Livewire::test(ViewCompany::class, ['record' => $empresa->getRouteKey()])
        ->assertSee('Esta empresa trocou de CNPJ')
        ->assertSee('1 troca.')
        ->assertSee('11.222.333/0001-81 → '.Cnpj::formatar($novo));
});

// --- Somente leitura ----------------------------------------------------------

it('não permite criar, editar nem excluir empresa pelo painel', function () {
    adminNoPainelDeEmpresas();
    $empresa = Company::factory()->create();

    expect(CompanyResource::canCreate())->toBeFalse()
        ->and(CompanyResource::canEdit($empresa))->toBeFalse()
        ->and(CompanyResource::canDelete($empresa))->toBeFalse()
        ->and(CompanyResource::canDeleteAny())->toBeFalse()
        ->and(CompanyResource::hasPage('create'))->toBeFalse()
        ->and(CompanyResource::hasPage('edit'))->toBeFalse();

    Livewire::test(ListCompanies::class)
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($empresa))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($empresa))
        ->assertActionVisible(TestAction::make('view')->table($empresa));

    Livewire::test(ViewCompany::class, ['record' => $empresa->getRouteKey()])
        ->assertActionDoesNotExist('edit')
        ->assertActionDoesNotExist('delete');

    get('/admin/companies/create')->assertNotFound();
    get('/admin/companies/'.$empresa->getRouteKey().'/edit')->assertNotFound();
});

it('não permite criar, editar nem excluir o histórico pelo painel', function () {
    adminNoPainelDeEmpresas();
    $empresa = Company::factory()->create();
    $mudanca = alterarEmpresa($empresa, ['legal_name' => 'Outro Nome Ltda']);

    Livewire::test(HistoricoRelationManager::class, [
        'ownerRecord' => $empresa,
        'pageClass' => ViewCompany::class,
    ])
        ->assertActionDoesNotExist(TestAction::make('create')->table())
        ->assertActionDoesNotExist(TestAction::make('edit')->table($mudanca))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($mudanca));

    expect((new HistoricoRelationManager)->isReadOnly())->toBeTrue();
});
