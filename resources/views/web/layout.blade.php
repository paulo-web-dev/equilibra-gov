@php
    use App\Models\ContractDocument;
    use App\Models\User;
    $user = auth()->user();
    $tenant = $user->tenant;
    $impersonation = app(\App\Services\Platform\Impersonation::class);
    $impersonator = $impersonation->impersonator();
    if ($user->isSuperAdmin()) {
        $nav = [
            ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'icon' => 'gauge', 'label' => 'Painel ADM', 'id' => 'nav-admin'],
            ['route' => 'admin.tenants.index', 'match' => 'admin.tenants.*', 'icon' => 'building-2', 'label' => 'Clientes', 'id' => 'nav-tenants'],
            ['route' => 'admin.tax.index', 'match' => 'admin.tax.*', 'icon' => 'landmark', 'label' => 'Parâmetros tributários', 'id' => 'nav-tax'],
            ['route' => 'admin.municipal.index', 'match' => 'admin.municipal.*', 'icon' => 'scale', 'label' => 'Regras municipais', 'id' => 'nav-municipal'],
            ['route' => 'help', 'match' => 'help', 'icon' => 'circle-help', 'label' => 'Como usar', 'id' => 'nav-help'],
        ];
    } else {
        $nav = array_values(array_filter([
            ['route' => 'dashboard', 'match' => 'dashboard', 'icon' => 'layout-dashboard', 'label' => 'Painel', 'id' => 'nav-dashboard'],
            ['route' => 'contracts.index', 'match' => 'contracts.*', 'icon' => 'file-text', 'label' => $tenant?->isCompany() ? 'Meus contratos' : 'Contratos', 'id' => 'nav-contracts'],
            // Business module: requests and replies with their deadlines.
            $tenant?->isCompany() ? ['route' => 'claims.index', 'match' => 'claims.*', 'icon' => 'scale', 'label' => 'Pleitos e prazos', 'id' => 'nav-claims'] : null,
            ['route' => 'documents.index', 'match' => 'documents.index', 'icon' => 'files', 'label' => 'Documentos', 'id' => 'nav-documents'],
            $user->can('create', ContractDocument::class) ? ['route' => 'documents.create', 'match' => 'documents.create', 'icon' => 'upload', 'label' => 'Enviar documentos', 'id' => 'nav-upload'] : null,
            ['route' => 'help', 'match' => 'help', 'icon' => 'circle-help', 'label' => 'Como usar', 'id' => 'nav-help'],
        ]));
    }
    $manageNav = ! $user->isSuperAdmin() && $user->can('viewAny', User::class) ? [
        ['route' => 'users.index', 'match' => 'users.*', 'icon' => 'users', 'label' => 'Usuários', 'id' => 'nav-users'],
        $tenant?->isCompany()
            ? ['route' => 'company.show', 'match' => 'company.*', 'icon' => 'briefcase-business', 'label' => 'Minha empresa', 'id' => 'nav-company']
            : ['route' => 'organization.show', 'match' => 'organization.*', 'icon' => 'building-2', 'label' => 'Meu órgão', 'id' => 'nav-organization'],
    ] : [];
    $status = $tenant?->subscriptionStatus();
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
        <a href="{{ route($user->isSuperAdmin() ? 'admin.dashboard' : 'dashboard') }}" class="flex items-center gap-2 font-display text-base font-bold text-slate-900 no-underline">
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
            <a href="{{ route($user->isSuperAdmin() ? 'admin.dashboard' : 'dashboard') }}" class="flex min-w-0 items-center gap-3 text-white no-underline hover:no-underline" title="Equilibra.gov">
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
            @if ($manageNav !== [])
                <p class="px-3 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-wider text-ink-300" :class="collapsed && 'lg:sr-only'">{{ $tenant?->isCompany() ? 'Gestão da empresa' : 'Gestão do órgão' }}</p>
                @foreach ($manageNav as $item)
                    <a id="{{ $item['id'] }}" href="{{ route($item['route']) }}" class="nav-link" title="{{ $item['label'] }}" @if (request()->routeIs($item['match'])) aria-current="page" @endif>
                        <x-icon :name="$item['icon']" /><span :class="collapsed && 'lg:sr-only'">{{ $item['label'] }}</span>
                    </a>
                @endforeach
            @endif
        </nav>

        <div class="border-t border-white/10 p-3">
            <div class="flex items-center gap-3 rounded-xl px-2 py-2">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-ink-600 text-xs font-bold text-white" aria-hidden="true">{{ $initials }}</span>
                <div class="min-w-0 flex-1" :class="collapsed && 'lg:sr-only'">
                    <p class="m-0 truncate text-sm font-semibold text-white">{{ $user->name }}</p>
                    <p class="m-0 truncate text-xs text-ink-300">{{ $tenant?->legal_name ?? 'Plataforma Equilibra.gov' }}</p>
                    <p class="m-0 truncate text-[11px] text-ink-300">{{ $user->role->label() }}</p>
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
            @if ($impersonator)
                <div class="alert warn mb-4 flex-wrap items-center" role="status" data-testid="faixa-ver-como">
                    <x-icon name="eye" />
                    <div class="flex-1"><strong>Você está vendo como {{ $user->name }}</strong> ({{ $user->role->label() }}) · {{ $tenant?->legal_name }}.
                        Só visualização: alterações ficam bloqueadas neste modo.</div>
                    <form method="POST" action="{{ route('impersonation.stop') }}">@csrf<button class="btn small" type="submit"><x-icon name="log-out" /> Voltar ao ADM</button></form>
                </div>
            @endif
            @if ($tenant && $status?->isReadOnly())
                <div class="alert error mb-4" role="status" data-testid="faixa-somente-leitura"><x-icon name="lock" /><div>{{ $tenant->readOnlyMessage() }}</div></div>
            @elseif ($tenant && $status === \App\Enums\SubscriptionStatus::Trial)
                <div class="alert info mb-4" role="status"><x-icon name="info" /><div>Período de teste{{ $tenant->subscription_ends_on ? ' até '.$tenant->subscription_ends_on->format('d/m/Y') : '' }}.</div></div>
            @endif
            @include('web.partials.flash')
            @yield('content')
        </div>
    </main>
</div>

@livewireScripts
@stack('scripts')
</body>
</html>
