<?php

namespace App\Http\Controllers\Auth;

use App\Facades\Audit;
use App\Http\Controllers\Controller;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\LoginRecusado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class GoogleController extends Controller
{
    /**
     * Envia o usuário ao Google. O `hd` aqui é só dica visual; a validação real
     * acontece no callback.
     */
    public function redirect(): SymfonyRedirect
    {
        /** @var GoogleProvider $driver */
        $driver = Socialite::driver('google');

        return $driver
            ->with([
                'hd' => config('faturamento.dominio_permitido'),
                'prompt' => 'select_account',
            ])
            ->redirect();
    }

    public function callback(Request $request, GoogleLogin $googleLogin): RedirectResponse
    {
        try {
            try {
                $googleUser = Socialite::driver('google')->user();
            } catch (Throwable $e) {
                report($e);

                throw new LoginRecusado(LoginRecusado::FALHA_OAUTH);
            }

            $user = $googleLogin->autenticar($googleUser);
        } catch (LoginRecusado $recusa) {
            Audit::log('login.recusado', metadata: array_filter([
                'motivo' => $recusa->motivo,
                'email' => $recusa->email,
                'hd' => $recusa->hd,
            ], fn ($valor) => $valor !== null));

            return redirect()->route('login')->with('erro', $recusa->mensagem());
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        Audit::log('login.sucesso', $user, ['metodo' => 'google'], $user);

        return redirect()->intended(route('fornecedor.inicio'));
    }
}
