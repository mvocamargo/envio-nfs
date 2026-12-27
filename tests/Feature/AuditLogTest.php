<?php

use App\Facades\Audit;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;

it('grava o registro com o usuário autenticado como autor', function () {
    $user = User::factory()->create();
    $subject = User::factory()->create();

    actingAs($user);

    $log = Audit::log('fornecedor.atualizado', $subject, ['campo' => 'email']);

    expect($log->exists)->toBeTrue()
        ->and($log->action)->toBe('fornecedor.atualizado')
        ->and($log->actor_type)->toBe($user->getMorphClass())
        ->and($log->actor_id)->toBe($user->id)
        ->and($log->subject_type)->toBe($subject->getMorphClass())
        ->and($log->subject_id)->toBe($subject->id)
        ->and($log->created_at)->not->toBeNull();

    $stored = AuditLog::query()->sole();

    expect($stored->metadata)->toBe(['campo' => 'email'])
        ->and($stored->actor?->is($user))->toBeTrue()
        ->and($stored->subject?->is($subject))->toBeTrue();
});

it('aceita um autor explícito', function () {
    $actor = User::factory()->create();

    $log = Audit::log('sistema.importacao', actor: $actor);

    expect($log->actor_id)->toBe($actor->id)
        ->and($log->subject_type)->toBeNull()
        ->and($log->subject_id)->toBeNull()
        ->and($log->metadata)->toBeNull();
});

it('grava sem autor quando não há usuário autenticado', function () {
    $log = Audit::log('sistema.tarefa_agendada');

    expect($log->actor_type)->toBeNull()
        ->and($log->actor_id)->toBeNull();

    assertDatabaseHas('audit_logs', [
        'action' => 'sistema.tarefa_agendada',
        'actor_id' => null,
    ]);
});

it('registra IP e user agent da requisição atual', function () {
    app()->instance('request', Request::create('/', 'GET', server: [
        'REMOTE_ADDR' => '203.0.113.10',
        'HTTP_USER_AGENT' => 'PestBrowser/1.0',
    ]));

    $log = Audit::log('login.sucesso');

    expect($log->ip_address)->toBe('203.0.113.10')
        ->and($log->user_agent)->toBe('PestBrowser/1.0');
});

it('não permite alterar nem excluir registros', function () {
    $log = Audit::log('registro.imutavel');

    expect(fn () => $log->update(['action' => 'outro']))
        ->toThrow(LogicException::class, 'Registros de auditoria não podem ser alterados.');

    expect(fn () => $log->delete())
        ->toThrow(LogicException::class, 'Registros de auditoria não podem ser excluídos.');

    expect(AuditLog::query()->sole()->action)->toBe('registro.imutavel');
});
