@props(['icon' => 'inbox', 'title', 'action' => null, 'actionUrl' => null, 'actionIcon' => 'arrow-right'])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center']) }} data-testid="estado-vazio">
    <span class="mb-4 grid h-14 w-14 place-items-center rounded-2xl bg-brand-50 text-brand-700"><x-icon :name="$icon" class="h-7 w-7" /></span>
    <h2 class="m-0 text-lg">{{ $title }}</h2>
    <div class="mt-2 max-w-xl text-sm text-slate-600">{{ $slot }}</div>
    @if ($action && $actionUrl)
        <a class="btn mt-5" href="{{ $actionUrl }}">{{ $action }} <x-icon :name="$actionIcon" /></a>
    @endif
</div>
