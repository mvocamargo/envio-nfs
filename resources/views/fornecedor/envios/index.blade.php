@php /** @var \Illuminate\Pagination\LengthAwarePaginator<int, \App\Models\Submission> $envios */ @endphp
<x-layouts::app title="Meus envios">
    <x-slot:navigation>
        <x-fornecedor.nav />
    </x-slot:navigation>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">Meus envios</h1>
        <a href="{{ route('fornecedor.envios.create') }}" class="inline-flex items-center rounded-md bg-zinc-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-zinc-700">Novo envio</a>
    </div>

    <div class="mt-6">
        <x-alertas />
    </div>

    @if ($envios->isEmpty())
        <p class="rounded-lg border border-zinc-200 bg-white p-6 text-zinc-600 shadow-sm">Você ainda não fez nenhum envio.</p>
    @else
        <div class="overflow-x-auto rounded-lg border border-zinc-200 bg-white shadow-sm">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-zinc-200 bg-zinc-50 text-zinc-600">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Protocolo</th>
                        <th scope="col" class="px-4 py-3 font-medium">Mês de referência</th>
                        <th scope="col" class="px-4 py-3 font-medium">NFs</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Total</th>
                        <th scope="col" class="px-4 py-3 font-medium">Enviado em</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100">
                    @foreach ($envios as $envio)
                        <tr>
                            <td class="px-4 py-3 font-mono">
                                <a href="{{ route('fornecedor.envios.show', $envio) }}" class="underline underline-offset-4">{{ $envio->protocol }}</a>
                            </td>
                            <td class="px-4 py-3">{{ $envio->mesReferenciaRotulo() }}</td>
                            <td class="px-4 py-3">
                                <ul>
                                    @foreach ($envio->invoices as $nf)
                                        <li><span class="font-mono">{{ $nf->number }}</span> · <span class="tabular-nums">{{ $nf->valorFormatado() }}</span></li>
                                    @endforeach
                                </ul>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums">{{ $envio->totalFormatado() }}</td>
                            <td class="px-4 py-3">{{ $envio->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $envios->links() }}</div>
    @endif
</x-layouts::app>
