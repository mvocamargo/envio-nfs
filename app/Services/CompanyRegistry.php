<?php

namespace App\Services;

use App\Facades\Audit;
use App\Models\Company;
use App\Models\CompanyChange;
use App\Models\User;
use App\Support\TextoVersionado;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cria e altera a empresa do fornecedor, registrando a declaração de
 * titularidade (A16), o histórico em company_changes e a auditoria.
 */
class CompanyRegistry
{
    /**
     * @param  array<string, mixed>  $dados
     */
    public function criar(User $user, array $dados): Company
    {
        return DB::transaction(function () use ($user, $dados): Company {
            $empresa = new Company($dados);
            $empresa->user()->associate($user);
            $this->registrarDeclaracao($empresa);
            $empresa->save();

            Audit::log('company.created', $empresa, ['cnpj' => $empresa->cnpj]);

            return $empresa;
        });
    }

    /**
     * Aplica as alterações. Devolve o registro de company_changes, ou null se
     * nada mudou.
     *
     * @param  array<string, mixed>  $dados
     */
    public function atualizar(Company $empresa, array $dados, bool $declarou, ?Model $actor = null): ?CompanyChange
    {
        return DB::transaction(function () use ($empresa, $dados, $declarou, $actor): ?CompanyChange {
            $empresa->fill($dados);

            $alterados = array_values(array_filter(
                Company::CAMPOS_AUDITADOS,
                fn (string $campo) => $empresa->isDirty($campo),
            ));

            if ($declarou) {
                $this->registrarDeclaracao($empresa);
            }

            if ($alterados === []) {
                $empresa->save();

                return null;
            }

            $antes = [];
            $depois = [];
            foreach ($alterados as $campo) {
                $antes[$campo] = $this->valor($empresa->getOriginal($campo));
                $depois[$campo] = $this->valor($empresa->getAttribute($campo));
            }

            $empresa->save();

            $actor ??= auth()->user();
            $actor = $actor instanceof Model ? $actor : null;
            $request = request();

            $mudanca = $empresa->historico()->create([
                'actor_type' => $actor?->getMorphClass(),
                'actor_id' => $actor?->getKey(),
                'changed_fields' => $alterados,
                'before' => $antes,
                'after' => $depois,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent() === null ? null : Str::limit($request->userAgent(), 509),
            ]);

            if (in_array('cnpj', $alterados, true)) {
                Audit::log('company.cnpj_changed', $empresa, [
                    'cnpj_anterior' => $antes['cnpj'],
                    'cnpj_novo' => $depois['cnpj'],
                    'company_change_id' => $mudanca->id,
                ], $actor);
            }

            return $mudanca;
        });
    }

    private function registrarDeclaracao(Company $empresa): void
    {
        $empresa->bank_holder_declared_at = now();
        $empresa->bank_holder_declaration_version = TextoVersionado::declaracaoTitularidade()->versao;
    }

    private function valor(mixed $valor): mixed
    {
        return $valor instanceof BackedEnum ? $valor->value : $valor;
    }
}
