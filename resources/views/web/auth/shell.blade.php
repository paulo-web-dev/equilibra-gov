<!DOCTYPE html>
<html lang="pt-BR" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Equilibra.gov</title>
    <link rel="preload" href="{{ asset('fonts/inter-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="min-h-full bg-surface">
<main class="flex min-h-screen items-center justify-center px-4 py-10 sm:px-8">
    <div class="w-full max-w-md">
        <a href="{{ route('login') }}" class="mb-8 flex items-center gap-3 no-underline">
            <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand-gradient text-ink-950"><x-icon name="scale" class="h-5 w-5" /></span>
            <span class="font-display text-xl font-bold text-slate-900">Equilibra<span class="text-brand-700">.gov</span></span>
        </a>
        <div class="card p-7 sm:p-8">
            @if (session('status'))
                <div class="alert ok" role="status"><x-icon name="circle-check" /><div>{{ session('status') }}</div></div>
            @endif
            @yield('content')
        </div>
        <p class="muted mt-5 text-center"><a href="{{ route('login') }}">Voltar para o login</a></p>
    </div>
</main>
</body>
</html>
