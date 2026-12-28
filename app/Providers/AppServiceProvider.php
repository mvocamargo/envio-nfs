<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Senha forte (admins do painel). Em produção também recusa senhas vazadas
        // (consulta k-anonymity à API do Have I Been Pwned).
        Password::defaults(function (): Password {
            $rule = Password::min(12)->letters()->mixedCase()->numbers()->symbols();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        RateLimiter::for('login-google', fn (Request $request) => Limit::perMinute(10)
            ->by('login-google|'.$request->ip())
            ->response(fn () => response()->view('auth.login', [
                'erroLimite' => 'Muitas tentativas de login. Aguarde um minuto e tente de novo.',
            ], 429)));
    }
}
