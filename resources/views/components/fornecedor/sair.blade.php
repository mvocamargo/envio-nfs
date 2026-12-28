{{-- Só "Sair": telas obrigatórias antes da empresa (aviso de privacidade e primeiro preenchimento). --}}
<form method="POST" action="{{ route('logout') }}">
    @csrf
    <button type="submit" class="py-2 text-zinc-600 underline-offset-4 hover:underline">Sair</button>
</form>
