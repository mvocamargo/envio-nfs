@php /** @var \App\Models\Submission $envio */ @endphp
<x-layouts::app :title="'Envio '.$envio->protocol">
    <x-slot:navigation>
        <x-fornecedor.nav />
    </x-slot:navigation>

    <div class="mx-auto max-w-3xl space-y-6">
        @if (session('envio_concluido') === $envio->protocol)
            <section role="status" class="rounded-lg border border-green-200 bg-green-50 p-6 text-green-900">
                <h1 class="text-2xl font-semibold tracking-tight">Envio recebido</h1>
                <p class="mt-2">Guarde o número do protocolo:</p>
                <p class="mt-1 font-mono text-3xl font-semibold tracking-wider">{{ $envio->protocol }}</p>
            </section>
        @else
            <h1 class="text-2xl font-semibold tracking-tight">Envio <span class="font-mono">{{ $envio->protocol }}</span></h1>
        @endif

        <section class="rounded-lg border border-zinc-200 bg-white p-4 shadow-sm sm:p-6">
            <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
                <div><dt class="text-zinc-500">Protocolo</dt><dd class="font-mono">{{ $envio->protocol }}</dd></div>
                <div><dt class="text-zinc-500">Mês de referência</dt><dd>{{ $envio->mesReferenciaRotulo() }}</dd></div>
                <div><dt class="text-zinc-500">Enviado em</dt><dd>{{ $envio->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</dd></div>
            </dl>

            <table class="mt-6 w-full text-left text-sm">
                <thead class="border-b border-zinc-200 text-zinc-500">
                    <tr>
                        <th scope="col" class="py-2 pr-3 font-medium">NF</th>
                        <th scope="col" class="py-2 pr-3 font-medium">Arquivos</th>
                        <th scope="col" class="py-2 text-right font-medium">Valor</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100">
                    @foreach ($envio->invoices as $nf)
                        <tr>
                            <td class="py-2 pr-3 align-top font-mono">{{ $nf->number }}</td>
                            <td class="py-2 pr-3 align-top">
                                <ul>
                                    @foreach ($nf->files as $arquivo)
                                        <li>
                                            <a href="{{ route('fornecedor.envios.arquivos.download', [$envio, $arquivo]) }}" class="break-all underline underline-offset-4">{{ $arquivo->original_name }}</a>
                                            <span class="text-zinc-500">({{ $arquivo->tamanhoFormatado() }})</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </td>
                            <td class="py-2 text-right align-top tabular-nums">{{ $nf->valorFormatado() }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-zinc-300">
                    <tr>
                        <th scope="row" colspan="2" class="py-2 pr-3 text-right">Total</th>
                        <td class="py-2 text-right font-semibold tabular-nums">{{ $envio->totalFormatado() }}</td>
                    </tr>
                </tfoot>
            </table>
        </section>

        <div class="flex flex-wrap gap-4 text-sm">
            <a href="{{ route('fornecedor.envios.index') }}" class="underline underline-offset-4">Ver meus envios</a>
            <a href="{{ route('fornecedor.envios.create') }}" class="underline underline-offset-4">Fazer outro envio</a>
        </div>
    </div>
</x-layouts::app>
