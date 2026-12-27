<?php

namespace App\Listeners;

use App\Facades\Audit;
use App\Models\Admin;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Str;

/**
 * Auditoria de login/logout do painel (guard `admin`). Eventos de outros guards são ignorados.
 *
 * Registrado pela descoberta automática de eventos do Laravel (métodos `handle*`).
 */
class AuditAdminAuthentication
{
    public const GUARD = 'admin';

    public function handleLogin(Login $event): void
    {
        if ($event->guard !== self::GUARD || ! $event->user instanceof Admin) {
            return;
        }

        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        Audit::log('admin.login', $event->user, [], $event->user);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->guard !== self::GUARD || ! $event->user instanceof Admin) {
            return;
        }

        Audit::log('admin.logout', $event->user, [], $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        if ($event->guard !== self::GUARD) {
            return;
        }

        $admin = $event->user instanceof Admin ? $event->user : null;

        Audit::log('admin.login_failed', $admin, [
            'email' => Str::limit(Str::lower((string) ($event->credentials['email'] ?? '')), 255),
            'reason' => match (true) {
                $admin === null => 'unknown_email',
                ! $admin->active => 'inactive',
                default => 'invalid_password',
            },
        ]);
    }
}
