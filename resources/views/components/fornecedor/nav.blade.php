{{-- Navegação da área do fornecedor. --}}
<a href="{{ route('fornecedor.inicio') }}" class="py-2 text-zinc-700 underline-offset-4 hover:underline" @if (request()->routeIs('fornecedor.inicio')) aria-current="page" @endif>Início</a>
<a href="{{ route('fornecedor.envios.create') }}" class="py-2 text-zinc-700 underline-offset-4 hover:underline" @if (request()->routeIs('fornecedor.envios.create')) aria-current="page" @endif>Novo envio</a>
<a href="{{ route('fornecedor.envios.index') }}" class="py-2 text-zinc-700 underline-offset-4 hover:underline" @if (request()->routeIs('fornecedor.envios.index', 'fornecedor.envios.show')) aria-current="page" @endif>Meus envios</a>
<a href="{{ route('fornecedor.empresa.edit') }}" class="py-2 text-zinc-700 underline-offset-4 hover:underline" @if (request()->routeIs('fornecedor.empresa.*')) aria-current="page" @endif>Minha empresa</a>
<form method="POST" action="{{ route('logout') }}">
    @csrf
    <button type="submit" class="py-2 text-zinc-600 underline-offset-4 hover:underline">Sair</button>
</form>
