<x-layouts::app title="Área do fornecedor">
    <x-slot:navigation>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="text-zinc-600 underline-offset-4 hover:underline">Sair</button>
        </form>
    </x-slot:navigation>

    <section class="rounded-lg border border-zinc-200 bg-white p-6 shadow-sm sm:p-8">
        <div class="flex items-center gap-4">
            @if (auth()->user()?->avatar)
                <img src="{{ auth()->user()->avatar }}" alt="" class="size-12 rounded-full" referrerpolicy="no-referrer">
            @endif
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">Olá, {{ auth()->user()?->name }}</h1>
                <p class="text-zinc-600">{{ auth()->user()?->email }}</p>
            </div>
        </div>
    </section>
</x-layouts::app>
