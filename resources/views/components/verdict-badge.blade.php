@props(['category' => null])
@php
    $category = $category instanceof \App\Enums\ReportCategory ? $category : \App\Enums\ReportCategory::tryFrom((string) $category);
    $icons = ['reduzir_de_oficio' => 'trending-down', 'aguardar_pedido' => 'trending-up', 'sem_efeito' => 'circle-minus', 'faltam_dados' => 'circle-dashed'];
@endphp
@if ($category)
    <span {{ $attributes->merge(['class' => 'verdict-badge verdict-'.$category->value]) }} data-verdict="{{ $category->value }}"><x-icon :name="$icons[$category->value]" />{{ $category->label() }}</span>
@else
    <span {{ $attributes->merge(['class' => 'badge']) }}>Sem análise</span>
@endif
