<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HSTS em staging e produção (A18).
 *
 * Só é enviado em respostas HTTPS: navegadores ignoram o cabeçalho em HTTP,
 * e assim um ambiente local sem TLS nunca fica "preso" em HTTPS.
 */
class StrictTransportSecurity
{
    public const HEADER_VALUE = 'max-age=31536000';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isSecure() && app()->environment('staging', 'production')) {
            $response->headers->set('Strict-Transport-Security', self::HEADER_VALUE);
        }

        return $response;
    }
}
