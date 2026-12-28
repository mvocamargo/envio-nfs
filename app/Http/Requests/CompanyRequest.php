<?php

namespace App\Http\Requests;

use App\Enums\AccountType;
use App\Enums\PixKeyType;
use App\Models\Company;
use App\Models\User;
use App\Rules\ChavePixValida;
use App\Rules\CnpjValido;
use App\Support\Bancos;
use App\Support\Cnpj;
use BackedEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dados da empresa do fornecedor (criação e edição).
 */
class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    protected function prepareForValidation(): void
    {
        $normalizados = [];

        if (is_string($this->input('cnpj'))) {
            $normalizados['cnpj'] = Cnpj::normalizar($this->input('cnpj'));
        }

        foreach (['agency', 'account'] as $campo) {
            if (is_string($this->input($campo))) {
                $normalizados[$campo] = strtoupper((string) preg_replace('/\s+/', '', $this->input($campo)));
            }
        }

        $tipoPix = $this->tipoPix();
        if ($tipoPix !== null && is_string($this->input('pix_key'))) {
            $normalizados['pix_key'] = $tipoPix->normalizar($this->input('pix_key'));
        }

        $this->merge($normalizados);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cnpj' => [
                'required', 'string', new CnpjValido,
                Rule::unique('companies', 'cnpj')->ignore($this->empresaAtual()?->id),
            ],
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'bank' => ['required', 'string', 'max:255'],
            'agency' => ['required', 'string', 'regex:/^\d{1,6}(-?[0-9X])?$/'],
            'account' => ['required', 'string', 'regex:/^\d{1,20}(-?[0-9X])?$/'],
            'account_type' => ['required', Rule::enum(AccountType::class)],
            'pix_key_type' => ['required', Rule::enum(PixKeyType::class)],
            'pix_key' => ['required', 'string', 'max:140', new ChavePixValida($this->tipoPix())],
            'bank_holder_declaration' => $this->declaracaoExigida() ? ['accepted'] : ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cnpj.unique' => 'Este CNPJ já está cadastrado por outro usuário.',
            'agency.regex' => 'Informe a agência só com números (com o dígito, se houver).',
            'account.regex' => 'Informe a conta só com números e o dígito (ex.: 12345-6).',
            'bank_holder_declaration.accepted' => 'Marque a declaração de que a conta e a chave Pix são da própria empresa.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'cnpj' => 'CNPJ',
            'legal_name' => 'razão social',
            'trade_name' => 'nome fantasia',
            'bank' => 'banco',
            'agency' => 'agência',
            'account' => 'conta',
            'account_type' => 'tipo de conta',
            'pix_key_type' => 'tipo de chave Pix',
            'pix_key' => 'chave Pix',
            'bank_holder_declaration' => 'declaração de titularidade',
        ];
    }

    /**
     * Dados prontos para gravar na empresa (banco já resolvido pela lista).
     *
     * @return array<string, mixed>
     */
    public function dadosEmpresa(): array
    {
        /** @var array{cnpj: string, legal_name: string, trade_name: string|null, bank: string, agency: string, account: string, account_type: string, pix_key_type: string, pix_key: string} $dados */
        $dados = $this->validated();

        return [
            'cnpj' => $dados['cnpj'],
            'legal_name' => trim($dados['legal_name']),
            'trade_name' => filled($dados['trade_name'] ?? null) ? trim((string) $dados['trade_name']) : null,
            ...Bancos::resolver($dados['bank']),
            'agency' => $dados['agency'],
            'account' => $dados['account'],
            'account_type' => AccountType::from($dados['account_type']),
            'pix_key_type' => PixKeyType::from($dados['pix_key_type']),
            'pix_key' => $dados['pix_key'],
        ];
    }

    public function declarou(): bool
    {
        return $this->boolean('bank_holder_declaration');
    }

    /**
     * A declaração de titularidade (A16) é exigida no primeiro cadastro, quando
     * a empresa ainda não tem declaração e quando muda o CNPJ, o banco, a
     * agência, a conta, o tipo de conta ou o Pix.
     */
    public function declaracaoExigida(): bool
    {
        $empresa = $this->empresaAtual();

        if ($empresa === null || $empresa->bank_holder_declared_at === null) {
            return true;
        }

        $banco = Bancos::resolver((string) $this->input('bank', ''));
        $novo = [
            'cnpj' => $this->input('cnpj'),
            'bank_code' => $banco['bank_code'],
            'bank_name' => $banco['bank_name'],
            'agency' => $this->input('agency'),
            'account' => $this->input('account'),
            'account_type' => $this->input('account_type'),
            'pix_key_type' => $this->input('pix_key_type'),
            'pix_key' => $this->input('pix_key'),
        ];

        foreach (Company::CAMPOS_DA_DECLARACAO as $campo) {
            $atual = $empresa->getAttribute($campo);
            $atual = $atual instanceof BackedEnum ? $atual->value : $atual;

            if ((string) $atual !== (string) ($novo[$campo] ?? '')) {
                return true;
            }
        }

        return false;
    }

    private function empresaAtual(): ?Company
    {
        $user = $this->user();

        return $user instanceof User ? $user->company : null;
    }

    private function tipoPix(): ?PixKeyType
    {
        $tipo = $this->input('pix_key_type');

        return is_string($tipo) ? PixKeyType::tryFrom($tipo) : null;
    }
}
