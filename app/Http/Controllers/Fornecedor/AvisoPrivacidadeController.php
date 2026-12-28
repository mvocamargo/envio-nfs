<?php

namespace App\Http\Controllers\Fornecedor;

use App\Facades\Audit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\TextoVersionado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Aviso de privacidade no primeiro acesso e a cada nova versão do texto (H3).
 */
class AvisoPrivacidadeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if (! config('faturamento.aviso_privacidade.ativo')) {
            return redirect()->route('fornecedor.inicio');
        }

        return view('fornecedor.aviso-privacidade', [
            'aviso' => TextoVersionado::avisoPrivacidade(),
            'jaAceito' => $request->user() instanceof User && $request->user()->aceitouAvisoPrivacidade(),
        ]);
    }

    public function aceitar(Request $request): RedirectResponse
    {
        $request->validate(
            ['aceite' => ['accepted']],
            ['aceite.accepted' => 'Para continuar, marque que leu e aceita o aviso de privacidade.'],
        );

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $versao = TextoVersionado::avisoPrivacidade()->versao;

        $user->forceFill([
            'privacy_notice_accepted_at' => now(),
            'privacy_notice_version' => $versao,
        ])->save();

        Audit::log('privacy_notice.accepted', $user, ['versao' => $versao], $user);

        return redirect()->intended(route('fornecedor.inicio'));
    }
}
