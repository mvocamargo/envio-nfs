<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sem aceitar a versão atual do aviso de privacidade (H3), o fornecedor só vê
 * a tela do aviso. Pode ser desligado por configuração.
 */
class EnsurePrivacyNoticeAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (config('faturamento.aviso_privacidade.ativo')
            && $user instanceof User
            && ! $user->aceitouAvisoPrivacidade()) {
            return redirect()->guest(route('fornecedor.privacidade.show'));
        }

        return $next($request);
    }
}
