<?php

namespace App\Services;

use App\Facades\Audit;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use SensitiveParameter;

/**
 * Operações sobre as contas de administrador. Cada operação grava a auditoria.
 *
 * `$actor` é o admin que executa a ação; `null` quando vem da linha de comando.
 */
class AdminAccounts
{
    public function create(string $name, string $email, #[SensitiveParameter] string $password, ?Admin $actor = null): Admin
    {
        return DB::transaction(function () use ($name, $email, $password, $actor): Admin {
            $admin = Admin::query()->create([
                'name' => $name,
                'email' => Str::lower($email),
                'password' => $password,
                'active' => true,
            ]);

            Audit::log('admin.created', $admin, ['email' => $admin->email, 'via' => $this->via($actor)], $actor);

            return $admin;
        });
    }

    public function deactivate(Admin $admin, ?Admin $actor = null): void
    {
        if ($actor !== null && $actor->is($admin)) {
            throw new LogicException('Um admin não pode desativar a própria conta.');
        }

        if (! $admin->active) {
            return;
        }

        DB::transaction(function () use ($admin, $actor): void {
            $admin->forceFill(['active' => false, 'remember_token' => Str::random(60)])->save();

            Audit::log('admin.deactivated', $admin, ['via' => $this->via($actor)], $actor);
        });
    }

    public function reactivate(Admin $admin, ?Admin $actor = null): void
    {
        if ($admin->active) {
            return;
        }

        DB::transaction(function () use ($admin, $actor): void {
            $admin->forceFill(['active' => true])->save();

            Audit::log('admin.reactivated', $admin, ['via' => $this->via($actor)], $actor);
        });
    }

    /**
     * Troca a senha. As outras sessões do admin caem no próximo request
     * (middleware `AuthenticateSession` do painel compara o hash da senha).
     */
    public function resetPassword(Admin $admin, #[SensitiveParameter] string $password, ?Admin $actor = null): void
    {
        DB::transaction(function () use ($admin, $password, $actor): void {
            $admin->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

            Audit::log('admin.password_reset', $admin, ['via' => $this->via($actor)], $actor);
        });
    }

    /**
     * Remove o MFA (ex.: celular perdido sem códigos de recuperação). No próximo
     * login o admin é obrigado a configurar o app autenticador de novo.
     */
    public function resetMfa(Admin $admin, ?Admin $actor = null): void
    {
        if ($actor !== null && $actor->is($admin)) {
            throw new LogicException('Um admin não pode redefinir o próprio MFA por aqui; use o perfil.');
        }

        DB::transaction(function () use ($admin, $actor): void {
            $admin->forceFill([
                'app_authentication_secret' => null,
                'app_authentication_recovery_codes' => null,
                'remember_token' => Str::random(60),
            ])->save();

            Audit::log('admin.mfa_reset', $admin, ['via' => $this->via($actor)], $actor);
        });
    }

    private function via(?Admin $actor): string
    {
        return $actor === null ? 'cli' : 'painel';
    }
}
