@php
    $user = auth()->user();
    $nav = [
        ['route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'layout-dashboard', 'label' => 'Painel', 'id' => 'nav-dashboard'],
        ['route' => 'contracts.index', 'match' => 'contracts.*', 'icon' => 'file-text', 'label' => 'Contratos', 'id' => 'nav-contracts'],
        ['route' => 'documents.index', 'match' => 'documents.index', 'icon' => 'files', 'label' => 'Documentos', 'id' => 'nav-documents'],
        ['route' => 'documents.create', 'match' => 'documents.create', 'icon' => 'upload', 'label' => 'Enviar documentos', 'id' => 'nav-upload'],
        ['route' => 'help', 'match' => 'help', 'icon' => 'circle-help', 'label' => 'Como usar', 'id' => 'nav-help'],
    ];
    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
@endphp
<!DOCTYPE html>
<html lang="pt-BR" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Painel') · Equilibra.gov</title>
    <link rel="preload" href="{{ asset('fonts/inter-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
    @livewireStyles
</head>
<body class="min-h-full">
<a href="#conteudo" class="sr-only-focusable btn fixed left-4 top-4 z-[60]">Pular para o conteúdo</a>

<div x-data="{ collapsed: $persist(false).as('eq-sidebar-collapsed'), open: false }" @keydown.escape.window="open = false" class="min-h-screen lg:flex">
    {{-- Mobile top bar --}}
    <header class="sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-line bg-white/90 px-4 py-3 backdrop-blur lg:hidden">
        <button type="button" class="btn ghost small" @click="open = true" aria-controls="menu-lateral" :aria-expanded="open.toString()">
            <x-icon name="menu" /><span class="sr-only">Abrir menu</span>
        </button>
        <a href="{{ route('dashboard') }}" class="flex items-center gap-2 font-display text-base font-bold text-slate-900 no-underline">
            <span class="grid h-8 w-8 place-items-center rounded-xl bg-brand-gradient text-ink-950"><x-icon name="scale" class="h-4 w-4" /></span>
            <span>Equilibra<span class="text-brand-700">.gov</span></span>
        </a>
        <span class="w-10"></span>
    </header>

    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-ink-950/60 lg:hidden" @click="open = false"></div>

    {{-- Sidebar --}}
    <aside id="menu-lateral" aria-label="Menu lateral"
        class="fixed inset-y-0 left-0 z-50 flex w-72 -translate-x-full flex-col bg-ink-850 text-ink-200 shadow-lift transition-[transform,width] duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 lg:shadow-none"
        :class="{ '!translate-x-0': open, 'lg:!w-20': collapsed }">
        <div class="flex items-center justify-between gap-2 px-4 pb-4 pt-5">
            <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3 text-white no-underline hover:no-underline" title="Equilibra.gov">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand-gradient text-ink-950 shadow-glow"><x-icon name="scale" class="h-5 w-5" /></span>
                <span class="truncate font-display text-lg font-bold" :class="collapsed && 'lg:sr-only'">Equilibra<span class="text-accent-300">.gov</span></span>
            </a>
            <button type="button" class="rounded-lg p-1.5 text-ink-300 hover:bg-white/10 hover:text-white lg:hidden" @click="open = false"><x-icon name="x" /><span class="sr-only">Fechar menu</span></button>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3" aria-label="Principal">
            @foreach ($nav as $item)
                <a id="{{ $item['id'] }}" href="{{ route($item['route']) }}" class="nav-link" title="{{ $item['label'] }}" @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                    <x-icon :name="$item['icon']" /><span :class="collapsed && 'lg:sr-only'">{{ $item['label'] }}</span>
                </a>
            @endforeach
            @if ($user->isAdmin())
                <p class="px-3 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-wider text-ink-300" :class="collapsed && 'lg:sr-only'">Administração</p>
                <a href="{{ route('admin.tax.index') }}" class="nav-link" title="Parâmetros tributários" @if (request()->routeIs('admin.tax.*')) aria-current="page" @endif>
                    <x-icon name="landmark" /><span :class="collapsed && 'lg:sr-only'">Parâmetros tributários</span>
                </a>
                <a href="{{ route('admin.municipal.index') }}" class="nav-link" title="Regras municipais" @if (request()->routeIs('admin.municipal.*')) aria-current="page" @endif>
                    <x-icon name="building-2" /><span :class="collapsed && 'lg:sr-only'">Regras municipais</span>
                </a>
            @endif
        </nav>

        <div class="border-t border-white/10 p-3">
            <div class="flex items-center gap-3 rounded-xl px-2 py-2">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-ink-600 text-xs font-bold text-white" aria-hidden="true">{{ $initials }}</span>
                <div class="min-w-0 flex-1" :class="collapsed && 'lg:sr-only'">
                    <p class="m-0 truncate text-sm font-semibold text-white">{{ $user->name }}</p>
                    <p class="m-0 truncate text-xs text-ink-300">{{ $user->tenant->legal_name }}</p>
                </div>
            </div>
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button type="submit" class="nav-link w-full" title="Sair"><x-icon name="log-out" /><span :class="collapsed && 'lg:sr-only'">Sair</span></button>
            </form>
            <button type="button" class="nav-link mt-1 hidden w-full lg:flex" @click="collapsed = ! collapsed" :aria-expanded="(! collapsed).toString()" aria-controls="menu-lateral" :title="collapsed ? 'Expandir menu' : 'Recolher menu'">
                <span class="inline-flex transition-transform" :class="collapsed && 'rotate-180'"><x-icon name="chevron-left" /></span>
                <span :class="collapsed && 'lg:sr-only'" x-text="collapsed ? 'Expandir menu' : 'Recolher menu'">Recolher menu</span>
            </button>
        </div>
    </aside>

    <main id="conteudo" tabindex="-1" class="min-w-0 flex-1 px-4 py-6 outline-none sm:px-6 lg:px-10 lg:py-8">
        <div class="mx-auto max-w-[1440px]">
            @include('web.partials.flash')
            @yield('content')
        </div>
    </main>
</div>

@livewireScripts
@stack('scripts')
</body>
</html>
