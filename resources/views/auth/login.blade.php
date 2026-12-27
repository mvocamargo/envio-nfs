<x-layouts::app title="Entrar">
    <section class="mx-auto max-w-md rounded-lg border border-zinc-200 bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-semibold tracking-tight">Entrar no portal</h1>
        <p class="mt-2 text-zinc-600">
            Use a sua conta Google Workspace <strong>{{ '@'.config('faturamento.dominio_permitido') }}</strong>.
        </p>

        @php($erro = $erroLimite ?? session('erro'))

        @if ($erro)
            <div role="alert" class="mt-6 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                {{ $erro }}
            </div>
        @endif

        @if (session('status'))
            <div role="status" class="mt-6 rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-800">
                {{ session('status') }}
            </div>
        @endif

        <a href="{{ route('auth.google.redirect') }}"
           class="mt-6 flex w-full items-center justify-center gap-2 rounded-md bg-zinc-900 px-4 py-3 text-sm font-medium text-white hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-900 focus-visible:ring-offset-2">
            Entrar com Google
        </a>
    </section>
</x-layouts::app>
