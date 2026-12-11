<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if (! empty($autoRefresh))<meta http-equiv="refresh" content="{{ $autoRefresh }}">@endif
    <title>@yield('title', 'Painel') · Equilibra.gov</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="topbar">
    <div class="inner">
        <a class="brand" href="{{ route('dashboard') }}">Equilibra<span>.gov</span></a>
        <nav class="nav" aria-label="Principal">
            <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Painel</a>
            <a href="{{ route('contracts.index') }}" @class(['active' => request()->routeIs('contracts.*')])>Contratos</a>
            <a href="{{ route('documents.index') }}" @class(['active' => request()->routeIs('documents.index')])>Documentos</a>
            <a href="{{ route('documents.create') }}" @class(['active' => request()->routeIs('documents.create')])>Enviar documentos</a>
            @if (auth()->user()->isAdmin())<a href="{{ route('admin.tax.index') }}" @class(['active' => request()->routeIs('admin.*')])>Admin</a>@endif
        </nav>
        <div class="who">
            <span>{{ auth()->user()->name }} · {{ auth()->user()->tenant->legal_name }}</span>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sair</button></form>
        </div>
    </div>
</header>
<main class="page">
    @include('web.partials.flash')
    @yield('content')
</main>
</body>
</html>
