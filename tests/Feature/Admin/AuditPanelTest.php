<?php

use App\Facades\Audit;
use App\Filament\Resources\AuditLogs\AuditLogResource;
use App\Filament\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Filament\Resources\AuditLogs\Tables\AuditLogsTable;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function adminNaAuditoria(): Admin
{
    $admin = Admin::factory()->withMfa()->create(['email' => 'auditora@agenciavisia.com.br']);
    actingAs($admin, 'admin');

    return $admin;
}

/**
 * Grava um registro de auditoria numa data específica.
 *
 * @param  array<string, mixed>  $metadata
 */
function auditarEm(string $quando, string $acao, ?Model $ator = null, array $metadata = []): AuditLog
{
    travelTo(Carbon::parse($quando));
    $registro = Audit::log($acao, null, $metadata, $ator);
    travelTo(Carbon::parse('2027-01-20 12:00:00'));

    return $registro;
}

it('lista os registros de auditoria com ator, alvo e detalhes', function () {
    $admin = adminNaAuditoria();
    $empresa = Company::factory()->create(['cnpj' => '11222333000181']);
    $registro = Audit::log('company.cnpj_changed', $empresa, ['cnpj_anterior' => '45723174000110'], $empresa->user);

    Livewire::test(ListAuditLogs::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$registro])
        ->assertTableColumnStateSet('ator', 'Fornecedor · '.$empresa->user->email, $registro)
        ->assertTableColumnStateSet('alvo', 'Empresa · 11.222.333/0001-81', $registro)
        ->assertSee('cnpj_anterior: 45723174000110');

    get(AuditLogResource::getUrl('index'))->assertOk()->assertSee('company.cnpj_changed');

    expect($admin)->toBeInstanceOf(Admin::class);
});

it('filtra a auditoria por ação', function () {
    adminNaAuditoria();
    $login = auditarEm('2027-01-10 09:00', 'admin.login');
    $troca = auditarEm('2027-01-10 10:00', 'company.cnpj_changed');
    $aviso = auditarEm('2027-01-10 11:00', 'privacy_notice.accepted');

    Livewire::test(ListAuditLogs::class)
        ->filterTable('action', ['company.cnpj_changed'])
        ->assertCanSeeTableRecords([$troca])
        ->assertCanNotSeeTableRecords([$login, $aviso])
        ->filterTable('action', ['admin.login', 'privacy_notice.accepted'])
        ->assertCanSeeTableRecords([$login, $aviso])
        ->assertCanNotSeeTableRecords([$troca]);
});

it('filtra a auditoria por período, incluindo o dia final inteiro', function () {
    adminNaAuditoria();
    $antes = auditarEm('2027-01-09 23:59:59', 'admin.login');
    $inicio = auditarEm('2027-01-10 00:00:00', 'admin.login');
    $fim = auditarEm('2027-01-12 23:59:00', 'admin.login');
    $depois = auditarEm('2027-01-13 00:00:01', 'admin.login');

    Livewire::test(ListAuditLogs::class)
        ->filterTable('periodo', ['de' => '2027-01-10', 'ate' => '2027-01-12'])
        ->assertCanSeeTableRecords([$inicio, $fim])
        ->assertCanNotSeeTableRecords([$antes, $depois])
        ->filterTable('periodo', ['de' => '2027-01-12'])
        ->assertCanSeeTableRecords([$fim, $depois])
        ->assertCanNotSeeTableRecords([$antes, $inicio]);
});

it('filtra a auditoria por ator, inclusive registros sem ator', function () {
    adminNaAuditoria();
    $outroAdmin = Admin::factory()->create(['email' => 'outra@agenciavisia.com.br']);
    $fornecedor = User::factory()->create(['email' => 'contato@fornecedor.com.br']);

    $doAdmin = auditarEm('2027-01-10 09:00', 'admin.updated', $outroAdmin);
    $doFornecedor = auditarEm('2027-01-10 10:00', 'company.created', $fornecedor);
    // Sem ator (ex.: senha errada no login): grava direto, sem o usuário logado do teste.
    $semAtor = AuditLog::query()->create(['action' => 'admin.login_failed']);

    $opcoes = AuditLogsTable::opcoesDeAtor();
    $chaveFornecedor = $fornecedor->getMorphClass().':'.$fornecedor->id;

    expect($opcoes)
        ->toHaveKey($chaveFornecedor, 'Fornecedor · contato@fornecedor.com.br')
        ->toHaveKey($outroAdmin->getMorphClass().':'.$outroAdmin->id, 'Admin · outra@agenciavisia.com.br')
        ->toHaveKey(AuditLogsTable::SEM_ATOR);

    Livewire::test(ListAuditLogs::class)
        ->filterTable('ator', $chaveFornecedor)
        ->assertCanSeeTableRecords([$doFornecedor])
        ->assertCanNotSeeTableRecords([$doAdmin, $semAtor])
        ->filterTable('ator', AuditLogsTable::SEM_ATOR)
        ->assertCanSeeTableRecords([$semAtor])
        ->assertCanNotSeeTableRecords([$doAdmin, $doFornecedor]);
});

it('não permite criar, editar nem excluir registros de auditoria pelo painel', function () {
    adminNaAuditoria();
    $registro = Audit::log('admin.login');

    expect(AuditLogResource::canCreate())->toBeFalse()
        ->and(AuditLogResource::canEdit($registro))->toBeFalse()
        ->and(AuditLogResource::canDelete($registro))->toBeFalse()
        ->and(AuditLogResource::canDeleteAny())->toBeFalse()
        ->and(AuditLogResource::hasPage('create'))->toBeFalse()
        ->and(AuditLogResource::hasPage('edit'))->toBeFalse();

    Livewire::test(ListAuditLogs::class)
        ->assertActionDoesNotExist('create')
        ->assertActionDoesNotExist(TestAction::make('edit')->table($registro))
        ->assertActionDoesNotExist(TestAction::make('delete')->table($registro));
});

it('não deixa fornecedor abrir a auditoria', function () {
    $fornecedor = User::factory()->create();

    actingAs($fornecedor, 'web')
        ->get(AuditLogResource::getUrl('index'))
        ->assertRedirect('/admin/login');
});
