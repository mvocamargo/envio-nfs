<x-layouts::app title="Área do fornecedor">
    <x-slot:navigation>
        <x-fornecedor.nav />
    </x-slot:navigation>

    <x-alertas />

    <section class="rounded-lg border border-zinc-200 bg-white p-6 shadow-sm sm:p-8">
        <div class="flex items-center gap-4">
            @if (auth()->user()?->avatar)
                <img src="{{ auth()->user()->avatar }}" alt="" class="size-12 rounded-full" referrerpolicy="no-referrer">
            @endif
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight">Olá, {{ auth()->user()?->name }}</h1>
                <p class="break-all text-zinc-600">{{ auth()->user()?->email }}</p>
            </div>
        </div>

        @if ($empresa = auth()->user()?->company)
            <p class="mt-6 text-zinc-700">
                Empresa: <strong>{{ $empresa->legal_name }}</strong> · CNPJ {{ $empresa->cnpjFormatado() }}
                · <a href="{{ route('fornecedor.empresa.edit') }}" class="underline underline-offset-4">editar</a>
            </p>
        @endif

        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('fornecedor.envios.create') }}" class="inline-flex items-center rounded-md bg-zinc-900 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-zinc-700">Enviar faturamento</a>
            <a href="{{ route('fornecedor.envios.index') }}" class="inline-flex items-center rounded-md border border-zinc-300 bg-white px-4 py-2.5 text-sm font-semibold text-zinc-800 shadow-sm hover:bg-zinc-50">Meus envios</a>
        </div>
    </section>
</x-layouts::app>
