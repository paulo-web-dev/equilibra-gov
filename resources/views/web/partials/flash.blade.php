@if (session('status'))
    <div class="flash ok" role="status">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div class="flash bad" role="alert">{{ session('error') }}</div>
@endif
@if (session('refused'))
    <div class="flash bad" role="alert">Arquivos não aceitos:
        <ul>@foreach (session('refused') as $line)<li>{{ $line }}</li>@endforeach</ul>
    </div>
@endif
@if ($errors->any() && ! collect($errors->keys())->contains(fn ($k) => str_starts_with($k, 'field.')))
    <div class="flash bad" role="alert">
        <ul>@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
