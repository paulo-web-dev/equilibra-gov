@props(['name', 'class' => 'h-5 w-5', 'label' => null])
{{ \App\Support\Icon::svg($name, $class, $label) }}
