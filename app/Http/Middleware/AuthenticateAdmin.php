<?php

namespace App\Http\Middleware;

use App\Facades\Audit;
use App\Models\Admin;
use Closure;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autenticação do painel. Além do que o Filament já faz, derruba a sessão de um
 * admin desativado no primeiro request depois da desativação (o `Authenticate`
 * do Filament só devolveria 403 e manteria a sessão aberta).
 *
 * É uma subclasse, e não um middleware separado, porque a prioridade de middleware
 * do Laravel sempre põe o `Authenticate` na frente.
 */
class AuthenticateAdmin extends Authenticate
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle($request, Closure $next, ...$guards): mixed
    {
        $admin = Filament::auth()->user();

        if ($admin instanceof Admin && ! $this->isStillActive($admin)) {
            return $this->revoke($request, $admin);
        }

        return parent::handle($request, $next, ...$guards);
    }

    private function isStillActive(Admin $admin): bool
    {
        // Relê do banco: o modelo da sessão pode estar em memória no guard.
        return (bool) Admin::query()->whereKey($admin->getKey())->value('active');
    }

    private function revoke(Request $request, Admin $admin): Response
    {
        Audit::log('admin.session_revoked', $admin, ['reason' => 'inactive'], $admin);

        Filament::auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Notification::make()
            ->title('Sua conta de administrador está desativada.')
            ->danger()
            ->persistent()
            ->send();

        return redirect()->to(Filament::getLoginUrl());
    }
}
