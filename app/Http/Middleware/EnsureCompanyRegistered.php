<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fornecedor sem empresa é levado ao formulário da empresa em qualquer rota
 * da área do fornecedor.
 */
class EnsureCompanyRegistered
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->company()->exists()) {
            return redirect()->route('fornecedor.empresa.create');
        }

        return $next($request);
    }
}
