<x-layouts::app title="Início">
    <section class="rounded-lg border border-zinc-200 bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">Portal de Faturamento</h1>
        <p class="mt-3 max-w-prose text-zinc-600">
            Envie suas notas fiscais e acompanhe o andamento do faturamento com a Agência VISIA.
        </p>
        <a href="{{ auth()->check() ? route('fornecedor.inicio') : route('login') }}"
           class="mt-6 inline-flex rounded-md bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700">
            {{ auth()->check() ? 'Ir para a minha área' : 'Entrar' }}
        </a>
    </section>
</x-layouts::app>
