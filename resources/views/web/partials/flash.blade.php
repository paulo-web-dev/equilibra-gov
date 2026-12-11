@if (session('status'))
    <div class="alert ok" role="status"><x-icon name="circle-check" /><div>{{ session('status') }}</div></div>
@endif
@if (session('error'))
    <div class="alert error" role="alert"><x-icon name="triangle-alert" /><div>{{ session('error') }}</div></div>
@endif
@if (session('refused'))
    <div class="alert error" role="alert"><x-icon name="file-warning" />
        <div>Arquivos não aceitos:
            <ul class="mt-1 list-disc pl-5">@foreach (session('refused') as $line)<li>{{ $line }}</li>@endforeach</ul>
        </div>
    </div>
@endif
@if ($errors->any() && ! collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'field.')))
    <div class="alert error" role="alert"><x-icon name="triangle-alert" />
        <ul class="list-disc pl-5">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
