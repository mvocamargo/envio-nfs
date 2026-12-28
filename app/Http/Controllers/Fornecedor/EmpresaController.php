<?php

namespace App\Http\Controllers\Fornecedor;

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyRegistry;
use App\Support\Bancos;
use App\Support\TextoVersionado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Empresa do fornecedor: primeiro preenchimento e tela "Minha empresa".
 */
class EmpresaController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if ($this->usuario($request)->company()->exists()) {
            return redirect()->route('fornecedor.empresa.edit');
        }

        return view('fornecedor.empresa.form', $this->dadosDaTela(null));
    }

    public function store(CompanyRequest $request, CompanyRegistry $registry): RedirectResponse
    {
        $user = $this->usuario($request);

        if ($user->company()->exists()) {
            return redirect()->route('fornecedor.empresa.edit');
        }

        $registry->criar($user, $request->dadosEmpresa());

        return redirect()->route('fornecedor.inicio')->with('status', 'Empresa salva.');
    }

    public function edit(Request $request): View
    {
        return view('fornecedor.empresa.form', $this->dadosDaTela($this->empresa($request)));
    }

    public function update(CompanyRequest $request, CompanyRegistry $registry): RedirectResponse
    {
        $mudanca = $registry->atualizar($this->empresa($request), $request->dadosEmpresa(), $request->declarou());

        return redirect()->route('fornecedor.empresa.edit')
            ->with('status', $mudanca === null ? 'Nenhum dado foi alterado.' : 'Dados da empresa atualizados.');
    }

    /**
     * @return array<string, mixed>
     */
    private function dadosDaTela(?Company $empresa): array
    {
        return [
            'empresa' => $empresa,
            'bancos' => Bancos::todos(),
            'tiposConta' => AccountType::cases(),
            'tiposPix' => PixKeyType::cases(),
            'declaracao' => TextoVersionado::declaracaoTitularidade(),
        ];
    }

    private function usuario(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function empresa(Request $request): Company
    {
        // A rota passa pelo middleware "empresa": a empresa existe.
        return $this->usuario($request)->company ?? abort(404);
    }
}
