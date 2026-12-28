<x-layouts::app title="Novo envio">
    <x-slot:navigation>
        <x-fornecedor.nav />
    </x-slot:navigation>

    <div class="mx-auto max-w-3xl">
        <h1 class="text-2xl font-semibold tracking-tight">Novo envio de faturamento</h1>
        <p class="mt-2 text-zinc-600">
            Informe o mês de referência e as NFs do faturamento, cada uma com o seu valor e o PDF.
            Antes de gravar, você confere tudo num resumo.
        </p>

        <div class="mt-6">
            @livewire(\App\Livewire\Fornecedor\NovoEnvio::class)
        </div>
    </div>
</x-layouts::app>
