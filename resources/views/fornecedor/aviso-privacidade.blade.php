<x-layouts::app title="Aviso de privacidade">
    <x-slot:navigation>
        @if ($jaAceito)
            <x-fornecedor.nav />
        @else
            <x-fornecedor.sair />
        @endif
    </x-slot:navigation>

    <x-alertas />

    <section class="mx-auto max-w-2xl rounded-lg border border-zinc-200 bg-white p-6 shadow-sm sm:p-8">
        <article class="aviso-privacidade space-y-4 text-zinc-800 [&_h1]:text-2xl [&_h1]:font-semibold [&_h1]:tracking-tight [&_h2]:mt-6 [&_h2]:text-lg [&_h2]:font-semibold [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-5 [&_blockquote]:rounded-md [&_blockquote]:border [&_blockquote]:border-amber-200 [&_blockquote]:bg-amber-50 [&_blockquote]:p-3 [&_blockquote]:text-sm [&_blockquote]:text-amber-900">
            {{ $aviso->html() }}
        </article>

        <p class="mt-6 text-xs text-zinc-500">Versão do texto: {{ $aviso->versao }}</p>

        @unless ($jaAceito)
            <form method="POST" action="{{ route('fornecedor.privacidade.aceitar') }}" class="mt-6 space-y-4">
                @csrf
                <label class="flex items-start gap-3 rounded-md border border-zinc-200 p-3">
                    <input type="checkbox" name="aceite" value="1" class="mt-1 size-5 shrink-0" required
                           @error('aceite') aria-invalid="true" @enderror>
                    <span>Li e aceito o aviso de privacidade.</span>
                </label>

                <button type="submit"
                        class="w-full rounded-md bg-zinc-900 px-4 py-3 text-base font-medium text-white hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-zinc-900 focus-visible:ring-offset-2 sm:w-auto">
                    Aceitar e continuar
                </button>
            </form>
        @endunless
    </section>
</x-layouts::app>
