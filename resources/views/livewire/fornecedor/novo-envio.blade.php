@php
    /** @var \App\Models\Company $empresa */
    $campo = 'mt-1 block w-full rounded-md border border-zinc-300 bg-white px-3 py-2.5 text-base shadow-sm focus:border-zinc-900 focus:outline-none focus:ring-1 focus:ring-zinc-900 aria-[invalid=true]:border-red-500';
    $rotulo = 'block text-sm font-medium text-zinc-800';
    $ajuda = 'mt-1 text-sm text-zinc-500';
    $erroCls = 'mt-1 text-sm text-red-700';
    $botao = 'inline-flex items-center justify-center rounded-md px-4 py-2.5 text-sm font-semibold shadow-sm focus:outline-none focus:ring-2 focus:ring-zinc-900 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60';
    $botaoPrimario = $botao.' bg-zinc-900 text-white hover:bg-zinc-700';
    $botaoSecundario = $botao.' border border-zinc-300 bg-white text-zinc-800 hover:bg-zinc-50';
@endphp

<div>
    @if ($errors->any())
        <div role="alert" class="mb-6 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">
            <p class="font-medium">Confira o envio:</p>
            <ul class="mt-1 list-inside list-disc">
                @foreach ($errors->all() as $erro)
                    <li>{{ $erro }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($etapa === 'formulario')
        <form wire:submit="revisar" class="space-y-6" novalidate>
            <fieldset class="space-y-4 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:p-6">
                <legend class="px-1 text-lg font-semibold">Mês de referência</legend>
                <div class="max-w-xs">
                    <label for="mes" class="{{ $rotulo }}">Mês do faturamento</label>
                    <input id="mes" type="month" wire:model="mes" max="{{ $mesMaximo }}" required
                           aria-describedby="mes-ajuda @error('mes') mes-erro @enderror"
                           @error('mes') aria-invalid="true" @enderror
                           class="{{ $campo }}">
                    <p id="mes-ajuda" class="{{ $ajuda }}">Não pode ser um mês futuro.</p>
                    @error('mes') <p id="mes-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                </div>
            </fieldset>

            @foreach ($notas as $i => $nota)
                <fieldset wire:key="nota-{{ $i }}" class="space-y-4 rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:p-6">
                    <legend class="px-1 text-lg font-semibold">NF {{ $i + 1 }}</legend>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="numero-{{ $i }}" class="{{ $rotulo }}">Número da NF</label>
                            <input id="numero-{{ $i }}" type="text" wire:model="notas.{{ $i }}.numero" required
                                   maxlength="{{ \App\Support\NumeroNota::TAMANHO_MAXIMO }}" autocomplete="off" spellcheck="false"
                                   @error("notas.$i.numero") aria-invalid="true" aria-describedby="numero-{{ $i }}-erro" @enderror
                                   class="{{ $campo }} font-mono">
                            @error("notas.$i.numero") <p id="numero-{{ $i }}-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="valor-{{ $i }}" class="{{ $rotulo }}">Valor (R$)</label>
                            <input id="valor-{{ $i }}" type="text" inputmode="decimal" wire:model="notas.{{ $i }}.valor" required
                                   x-data x-mask:dynamic="$money($input, ',', '.', 2)" placeholder="0,00" autocomplete="off"
                                   @error("notas.$i.valor") aria-invalid="true" aria-describedby="valor-{{ $i }}-erro" @enderror
                                   class="{{ $campo }} text-right tabular-nums">
                            @error("notas.$i.valor") <p id="valor-{{ $i }}-erro" class="{{ $erroCls }}">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="arquivos-{{ $i }}" class="{{ $rotulo }}">PDF(s) da NF</label>
                        <input id="arquivos-{{ $i }}" type="file" multiple accept="application/pdf,.pdf"
                               wire:model="notas.{{ $i }}.arquivos"
                               aria-describedby="arquivos-{{ $i }}-ajuda"
                               @error("notas.$i.arquivos") aria-invalid="true" @enderror
                               class="mt-1 block w-full text-sm text-zinc-700 file:mr-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-zinc-200">
                        <p id="arquivos-{{ $i }}-ajuda" class="{{ $ajuda }}">
                            Selecione de uma vez todos os PDFs desta NF (até {{ $maxMb }} MB cada).
                        </p>
                        <p wire:loading wire:target="notas.{{ $i }}.arquivos" class="mt-1 text-sm text-zinc-600">Enviando arquivo…</p>

                        @if (! empty($nota['arquivos']))
                            <ul class="mt-2 divide-y divide-zinc-100 rounded-md border border-zinc-200">
                                @foreach ($nota['arquivos'] as $j => $arquivo)
                                    <li wire:key="nota-{{ $i }}-arquivo-{{ $j }}" class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                        <span class="min-w-0 truncate">{{ $arquivo->getClientOriginalName() }}</span>
                                        <button type="button" wire:click="removerArquivo({{ $i }}, {{ $j }})" class="shrink-0 text-zinc-600 underline underline-offset-4 hover:text-zinc-900">
                                            Remover<span class="sr-only"> {{ $arquivo->getClientOriginalName() }}</span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @error("notas.$i.arquivos") <p class="{{ $erroCls }}">{{ $message }}</p> @enderror
                        @foreach ($errors->get("notas.$i.arquivos.*") as $mensagens)
                            @foreach ($mensagens as $mensagem)
                                <p class="{{ $erroCls }}">{{ $mensagem }}</p>
                            @endforeach
                        @endforeach
                    </div>

                    @if (count($notas) > 1)
                        <div class="text-right">
                            <button type="button" wire:click="removerNota({{ $i }})" class="text-sm text-red-700 underline underline-offset-4 hover:text-red-900">
                                Remover NF {{ $i + 1 }}
                            </button>
                        </div>
                    @endif
                </fieldset>
            @endforeach

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="text-sm text-zinc-600">
                    {{ count($notas) }} de {{ $maxNotas }} NFs · {{ $totalArquivos }} de {{ $maxPdfs }} PDFs no envio
                    @error('arquivos') <p class="{{ $erroCls }}">{{ $message }}</p> @enderror
                </div>
                @if (count($notas) < $maxNotas)
                    <button type="button" wire:click="adicionarNota" class="{{ $botaoSecundario }}">Adicionar NF</button>
                @endif
            </div>

            <div class="flex justify-end border-t border-zinc-200 pt-6">
                <button type="submit" class="{{ $botaoPrimario }}" wire:loading.attr="disabled">Revisar envio</button>
            </div>
        </form>
    @else
        <div class="space-y-6">
            @if ($avisoMesmoMes)
                <div role="status" class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    Você já fez um envio para {{ $mesRotulo }}. Se este é um envio a mais, pode seguir; se for correção, confira antes de confirmar.
                </div>
            @endif

            @if ($numerosJaEnviados !== [])
                <div role="status" class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                    A empresa já enviou antes {{ count($numerosJaEnviados) === 1 ? 'a NF' : 'as NFs' }}
                    <strong>{{ implode(', ', $numerosJaEnviados) }}</strong>. Confira se não é um envio repetido.
                </div>
            @endif

            <section class="rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:p-6">
                <h2 class="text-lg font-semibold">Empresa</h2>
                <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    <div><dt class="text-zinc-500">Razão social</dt><dd>{{ $empresa->legal_name }}</dd></div>
                    <div><dt class="text-zinc-500">CNPJ</dt><dd class="font-mono">{{ $empresa->cnpjFormatado() }}</dd></div>
                    <div><dt class="text-zinc-500">Banco</dt><dd>{{ $empresa->bancoRotulo() }}</dd></div>
                    <div><dt class="text-zinc-500">Agência e conta</dt><dd class="font-mono">{{ $empresa->agency }} · {{ $empresa->contaMascarada() }} ({{ $empresa->account_type->rotulo() }})</dd></div>
                </dl>
                <p class="mt-3 text-sm text-zinc-600">
                    @if ($empresa->bank_holder_declared_at)
                        Você declarou que a conta é de titularidade da empresa em {{ $empresa->bank_holder_declared_at->timezone(config('app.timezone'))->format('d/m/Y') }}.
                    @endif
                    Algo errado? <a href="{{ route('fornecedor.empresa.edit') }}" class="underline underline-offset-4">Atualize a empresa</a> antes de confirmar.
                </p>
            </section>

            <section class="rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:p-6">
                <h2 class="text-lg font-semibold">Faturamento de {{ $mesRotulo }}</h2>
                <table class="mt-3 w-full text-left text-sm">
                    <thead class="border-b border-zinc-200 text-zinc-500">
                        <tr>
                            <th scope="col" class="py-2 pr-3 font-medium">NF</th>
                            <th scope="col" class="py-2 pr-3 font-medium">Arquivos</th>
                            <th scope="col" class="py-2 text-right font-medium">Valor</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                        @foreach ($notas as $i => $nota)
                            <tr>
                                <td class="py-2 pr-3 align-top font-mono">{{ \App\Support\NumeroNota::limpar($nota['numero']) }}</td>
                                <td class="py-2 pr-3 align-top">
                                    <ul>
                                        @foreach ($nota['arquivos'] as $arquivo)
                                            <li class="break-all">{{ $arquivo->getClientOriginalName() }}</li>
                                        @endforeach
                                    </ul>
                                </td>
                                <td class="py-2 text-right align-top tabular-nums">{{ $valores[$i] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t border-zinc-300">
                        <tr>
                            <th scope="row" colspan="2" class="py-2 pr-3 text-right">Total</th>
                            <td class="py-2 text-right font-semibold tabular-nums">{{ $total }}</td>
                        </tr>
                    </tfoot>
                </table>
            </section>

            <form wire:submit="confirmar" class="flex flex-wrap justify-end gap-3 border-t border-zinc-200 pt-6">
                <button type="button" wire:click="voltar" class="{{ $botaoSecundario }}" wire:loading.attr="disabled">Voltar e corrigir</button>
                <button type="submit" class="{{ $botaoPrimario }}" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="confirmar">Confirmar envio</span>
                    <span wire:loading wire:target="confirmar">Enviando…</span>
                </button>
            </form>
        </div>
    @endif
</div>
