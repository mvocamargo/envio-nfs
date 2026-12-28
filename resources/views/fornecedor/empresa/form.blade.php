@php
    /** @var \App\Models\Company|null $empresa */
    $editando = $empresa !== null;
    $campo = 'mt-1 block w-full rounded-md border border-zinc-300 bg-white px-3 py-2.5 text-base shadow-sm focus:border-zinc-900 focus:outline-none focus:ring-1 focus:ring-zinc-900 aria-[invalid=true]:border-red-500';
    $rotulo = 'block text-sm font-medium text-zinc-800';
    $ajuda = 'mt-1 text-sm text-zinc-500';
    $erroCls = 'mt-1 text-sm text-red-700';
@endphp

<x-layouts::app :title="$editando ? 'Minha empresa' : 'Dados da empresa'">
    <x-slot:navigation>
        @if ($editando)
            <x-fornecedor.nav />
        @else
            <x-fornecedor.sair />
        @endif
    </x-slot:navigation>

    <div class="mx-auto max-w-2xl">
        <h1 class="text-2xl font-semibold tracking-tight">{{ $editando ? 'Minha empresa' : 'Dados da empresa' }}</h1>
        <p class="mt-2 text-zinc-600">
            @if ($editando)
                Mantenha os dados da empresa e da conta de recebimento atualizados.
            @else
                Antes de enviar notas fiscais, informe os dados da empresa e da conta onde você recebe os pagamentos.
            @endif
        </p>

        <div class="mt-6">
            <x-alertas />
        </div>

        <form method="POST"
              action="{{ $editando ? route('fornecedor.empresa.update') : route('fornecedor.empresa.store') }}"
              class="space-y-6"
              novalidate>
            @csrf
            @if ($editando)
                @method('PUT')
            @endif

            {{-- Empresa --}}
            <fieldset class="space-y-4 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:p-6">
                <legend class="px-1 text-lg font-semibold">Empresa</legend>

                <div>
                    <label for="cnpj" class="{{ $rotulo }}">CNPJ</label>
                    <input id="cnpj" name="cnpj" type="text" required
                           value="{{ old('cnpj', $empresa?->cnpjFormatado()) }}"
                           data-mascara="cnpj" maxlength="18" inputmode="text"
                           autocapitalize="characters" autocomplete="off" spellcheck="false"
                           placeholder="00.000.000/0000-00"
                           aria-describedby="cnpj-ajuda @error('cnpj') cnpj-erro @enderror"
                           @error('cnpj') aria-invalid="true" @enderror
                           class="{{ $campo }} font-mono uppercase">
                    <p id="cnpj-ajuda" class="{{ $ajuda }}">Aceita o CNPJ só com números ou o novo CNPJ com letras (ex.: 12.ABC.345/01DE-35).</p>
                    @error('cnpj') <p id="cnpj-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="legal_name" class="{{ $rotulo }}">Razão social</label>
                    <input id="legal_name" name="legal_name" type="text" required maxlength="255"
                           value="{{ old('legal_name', $empresa?->legal_name) }}" autocomplete="organization"
                           @error('legal_name') aria-invalid="true" aria-describedby="legal_name-erro" @enderror
                           class="{{ $campo }}">
                    @error('legal_name') <p id="legal_name-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="trade_name" class="{{ $rotulo }}">Nome fantasia <span class="font-normal text-zinc-500">(opcional)</span></label>
                    <input id="trade_name" name="trade_name" type="text" maxlength="255"
                           value="{{ old('trade_name', $empresa?->trade_name) }}"
                           @error('trade_name') aria-invalid="true" aria-describedby="trade_name-erro" @enderror
                           class="{{ $campo }}">
                    @error('trade_name') <p id="trade_name-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                </div>
            </fieldset>

            {{-- Conta de recebimento --}}
            <fieldset class="space-y-4 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:p-6">
                <legend class="px-1 text-lg font-semibold">Conta de recebimento</legend>

                <div>
                    <label for="bank" class="{{ $rotulo }}">Banco</label>
                    <input id="bank" name="bank" type="text" required maxlength="255" list="bancos"
                           value="{{ old('bank', $empresa?->bancoRotulo()) }}" autocomplete="off"
                           placeholder="Digite o código ou o nome"
                           aria-describedby="bank-ajuda @error('bank') bank-erro @enderror"
                           @error('bank') aria-invalid="true" @enderror
                           class="{{ $campo }}">
                    <datalist id="bancos">
                        @foreach ($bancos as $banco)
                            <option value="{{ \App\Support\Bancos::rotulo($banco) }}"></option>
                        @endforeach
                    </datalist>
                    <p id="bank-ajuda" class="{{ $ajuda }}">Escolha na lista ou, se o seu banco não aparecer, escreva o nome dele.</p>
                    @error('bank') <p id="bank-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="agency" class="{{ $rotulo }}">Agência</label>
                        <input id="agency" name="agency" type="text" required maxlength="10" inputmode="numeric"
                               value="{{ old('agency', $empresa?->agency) }}" autocomplete="off" placeholder="0000"
                               @error('agency') aria-invalid="true" aria-describedby="agency-erro" @enderror
                               class="{{ $campo }} font-mono">
                        @error('agency') <p id="agency-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="account" class="{{ $rotulo }}">Conta com dígito</label>
                        <input id="account" name="account" type="text" required maxlength="25"
                               value="{{ old('account', $empresa?->account) }}" autocomplete="off" placeholder="12345-6"
                               @error('account') aria-invalid="true" aria-describedby="account-erro" @enderror
                               class="{{ $campo }} font-mono">
                        @error('account') <p id="account-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                    </div>
                </div>

                <fieldset>
                    <legend class="{{ $rotulo }}">Tipo de conta</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-3">
                        @foreach ($tiposConta as $tipo)
                            <label class="flex items-center gap-3 rounded-md border border-zinc-300 px-3 py-3 has-[:checked]:border-zinc-900 has-[:checked]:bg-zinc-50">
                                <input type="radio" name="account_type" value="{{ $tipo->value }}" class="size-5" required
                                       @checked(old('account_type', $empresa?->account_type->value) === $tipo->value)>
                                <span>{{ $tipo->rotulo() }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('account_type') <p class="{{ $erroCls }}">{{ $message }}</p> @enderror
                </fieldset>

                <div class="grid gap-4 sm:grid-cols-[minmax(0,12rem)_1fr]">
                    <div>
                        <label for="pix_key_type" class="{{ $rotulo }}">Tipo de chave Pix</label>
                        <select id="pix_key_type" name="pix_key_type" required data-pix-tipo
                                @error('pix_key_type') aria-invalid="true" aria-describedby="pix_key_type-erro" @enderror
                                class="{{ $campo }}">
                            <option value="">Selecione</option>
                            @foreach ($tiposPix as $tipo)
                                <option value="{{ $tipo->value }}" data-exemplo="{{ $tipo->exemplo() }}"
                                        @selected(old('pix_key_type', $empresa?->pix_key_type->value) === $tipo->value)>{{ $tipo->rotulo() }}</option>
                            @endforeach
                        </select>
                        @error('pix_key_type') <p id="pix_key_type-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="pix_key" class="{{ $rotulo }}">Chave Pix</label>
                        <input id="pix_key" name="pix_key" type="text" required maxlength="140" data-pix-chave
                               value="{{ old('pix_key', $empresa?->pix_key) }}" autocomplete="off" spellcheck="false"
                               autocapitalize="off"
                               @error('pix_key') aria-invalid="true" aria-describedby="pix_key-erro" @enderror
                               class="{{ $campo }}">
                        @error('pix_key') <p id="pix_key-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                    </div>
                </div>
            </fieldset>

            {{-- Declaração de titularidade (A16) --}}
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 sm:p-6">
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="bank_holder_declaration" value="1" class="mt-1 size-5 shrink-0"
                           @checked(old('bank_holder_declaration'))
                           @error('bank_holder_declaration') aria-invalid="true" aria-describedby="declaracao-erro" @enderror>
                    <span class="text-sm text-zinc-800">{{ $declaracao->markdown }}</span>
                </label>
                @if ($editando)
                    <p class="mt-2 text-sm text-zinc-600">
                        Obrigatória se você mudar o CNPJ, o banco, a agência, a conta, o tipo de conta ou a chave Pix.
                        @if ($empresa->bank_holder_declared_at)
                            Última declaração em {{ $empresa->bank_holder_declared_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}.
                        @endif
                    </p>
                @endif
                @error('bank_holder_declaration') <p id="declaracao-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
            </div>

            <button type="submit"
                    class="w-full rounded-md bg-zinc-900 px-4 py-3 text-base font-medium text-white hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-900 focus-visible:ring-offset-2 sm:w-auto">
                {{ $editando ? 'Salvar alterações' : 'Salvar e continuar' }}
            </button>
        </form>
    </div>
</x-layouts::app>
