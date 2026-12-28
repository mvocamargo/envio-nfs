<?php

use App\Http\Middleware\EnsureCompanyRegistered;
use App\Http\Middleware\EnsurePrivacyNoticeAccepted;
use App\Http\Middleware\StrictTransportSecurity;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(StrictTransportSecurity::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('fornecedor.inicio'));
        $middleware->alias([
            'aviso-privacidade' => EnsurePrivacyNoticeAccepted::class,
            'empresa' => EnsureCompanyRegistered::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
