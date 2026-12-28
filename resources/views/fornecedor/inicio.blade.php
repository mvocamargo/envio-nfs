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
    </section>
</x-layouts::app>
