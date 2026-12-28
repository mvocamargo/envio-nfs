@if (session('status'))
    <div role="status" class="mb-6 rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-800">
        {{ session('status') }}
    </div>
@endif

@if ($errors->any())
    <div role="alert" class="mb-6 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">
        <p class="font-medium">Confira os campos destacados:</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach ($errors->all() as $erro)
                <li>{{ $erro }}</li>
            @endforeach
        </ul>
    </div>
@endif
