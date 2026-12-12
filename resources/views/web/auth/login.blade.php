<!DOCTYPE html>
<html lang="pt-BR" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar · Equilibra.gov</title>
    <link rel="preload" href="{{ asset('fonts/inter-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="min-h-full bg-white">
<div class="grid min-h-screen lg:grid-cols-[1.1fr_1fr]">
    {{-- Art --}}
    <section class="relative hidden overflow-hidden bg-hero px-12 py-12 text-ink-200 lg:flex lg:flex-col lg:justify-between" aria-label="Sobre o Equilibra.gov">
        <svg class="pointer-events-none absolute inset-0 h-full w-full opacity-[0.12]" aria-hidden="true">
            <defs><pattern id="grade" width="44" height="44" patternUnits="userSpaceOnUse"><path d="M44 0H0V44" fill="none" stroke="#97A3B8" stroke-width="0.6"/></pattern></defs>
            <rect width="100%" height="100%" fill="url(#grade)"/>
        </svg>
        <div class="pointer-events-none absolute -right-24 top-1/3 h-80 w-80 rounded-full bg-accent-500/25 blur-3xl" aria-hidden="true"></div>

        <div class="relative flex items-center gap-3">
            <span class="grid h-11 w-11 place-items-center rounded-xl bg-brand-gradient text-ink-950 shadow-glow"><x-icon name="scale" class="h-6 w-6" /></span>
            <span class="font-display text-xl font-bold text-white">Equilibra<span class="text-accent-300">.gov</span></span>
        </div>

        <div class="relative max-w-xl">
            <p class="mb-4 inline-flex items-center gap-2 rounded-full border border-accent-300/40 bg-accent-500/10 px-3 py-1 text-xs font-semibold text-accent-100">
                <x-icon name="sparkles" class="h-4 w-4" /> LC 214/2025 · EC 141/2026
            </p>
            <h1 class="font-display text-4xl font-bold leading-tight text-white xl:text-[2.6rem]">
                O impacto da reforma tributária e do fim da escala 6x1 em cada contrato do órgão.
            </h1>
            <p class="mt-4 text-base text-ink-200">Envie o contrato, confira o que a IA extraiu e receba o relatório com a recomendação, o rito e a memória de cálculo.</p>

            <ul class="mt-8 space-y-4">
                @foreach ([
                    ['file-search', 'Extração com evidência', 'Cada campo vem com o trecho e a página do documento.'],
                    ['scale', 'Carga tributária efetiva', 'Método do Acórdão 3.290/2026-TCU, cenários Senado e TCU.'],
                    ['list-checks', 'Rito e prazos', 'Reduzir de ofício, aguardar pedido ou repactuar a jornada.'],
                ] as [$icon, $title, $text])
                    <li class="flex gap-3">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-white/10 bg-white/5 text-accent-300"><x-icon :name="$icon" /></span>
                        <span><strong class="block text-white">{{ $title }}</strong><span class="text-sm text-ink-300">{{ $text }}</span></span>
                    </li>
                @endforeach
            </ul>
        </div>

        <p class="relative text-xs text-ink-300">Os resultados não substituem a análise jurídica do órgão.</p>
    </section>

    {{-- Form --}}
    <main class="flex items-center justify-center bg-surface px-4 py-10 sm:px-8">
        <div class="w-full max-w-md">
            <div class="mb-8 flex items-center gap-3 lg:hidden">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-brand-gradient text-ink-950"><x-icon name="scale" class="h-5 w-5" /></span>
                <span class="font-display text-xl font-bold text-slate-900">Equilibra<span class="text-brand-700">.gov</span></span>
            </div>

            <div class="card p-7 sm:p-8">
                <h2 class="m-0 text-2xl">Entrar</h2>
                <p class="muted mt-1">Acesse a carteira de contratos do seu órgão.</p>
                @if (session('status'))
                    <div class="alert ok mt-4" role="status"><x-icon name="circle-check" /><div>{{ session('status') }}</div></div>
                @endif

                <form method="POST" action="{{ route('login.store') }}" class="mt-6">
                    @csrf
                    <div class="field">
                        <label for="email">E-mail</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-500"><x-icon name="mail" class="h-4 w-4" /></span>
                            <input id="email" type="email" name="email" value="{{ old('email') }}" class="pl-10" required autofocus autocomplete="username" @error('email') aria-invalid="true" aria-describedby="email-erro" @enderror>
                        </div>
                        @error('email')<p class="error" id="email-erro">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="password">Senha</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-500"><x-icon name="lock" class="h-4 w-4" /></span>
                            <input id="password" type="password" name="password" class="pl-10" required autocomplete="current-password" @error('password') aria-invalid="true" aria-describedby="senha-erro" @enderror>
                        </div>
                        @error('password')<p class="error" id="senha-erro">{{ $message }}</p>@enderror
                    </div>
                    <div class="field flex items-center justify-between gap-3">
                        <label class="check"><input type="checkbox" name="remember" value="1"> Manter conectado</label>
                        <a href="{{ route('password.request') }}" class="text-sm">Esqueci a senha</a>
                    </div>
                    <button class="btn gradient w-full py-3 text-base" type="submit">Entrar <x-icon name="arrow-right" /></button>
                </form>
            </div>

            @if (app()->environment('local'))
                <p class="muted mt-5 text-center">Demonstração local (senha <code>password</code>): <code>superadmin@equilibra.gov.test</code> (plataforma), <code>demo@equilibra.gov.test</code> (Prefeitura) ou <code>demo-camara@equilibra.gov.test</code> (Câmara). Monções: <code>gestor.camara@moncoes.demo.test</code>, <code>analista.camara@…</code>, <code>leitor.camara@…</code>.</p>
            @endif
        </div>
    </main>
</div>
</body>
</html>
