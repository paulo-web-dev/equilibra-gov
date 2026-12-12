{{-- The document blocks (same model as App\Support\DocxWriter): screen preview and PDF. --}}
@foreach ($blocks as $block)
    @switch($block['type'])
        @case('title')
            <h1 class="doc-title">{{ $block['text'] }}</h1>
            @break
        @case('heading')
            <h2 class="doc-heading">{{ $block['text'] }}</h2>
            @break
        @case('paragraph')
            <p class="doc-p doc-{{ $block['align'] ?? 'justify' }}" @if ($block['bold'] ?? false) style="font-weight: 700" @endif>{!! nl2br(e($block['text'])) !!}</p>
            @break
        @case('list')
            <ul class="doc-list">@foreach ($block['items'] as $item)<li>{{ $item }}</li>@endforeach</ul>
            @break
        @case('table')
            <table class="doc-table">
                @if (! empty($block['header']))<thead><tr>@foreach ($block['header'] as $i => $h)<th class="doc-{{ $block['align'][$i] ?? 'left' }}">{{ $h }}</th>@endforeach</tr></thead>@endif
                <tbody>
                    @foreach ($block['rows'] as $r => $row)
                        <tr @if (($block['bold_last'] ?? false) && $loop->last) style="font-weight: 700" @endif>@foreach ($row as $i => $cell)<td class="doc-{{ $block['align'][$i] ?? 'left' }}">{{ $cell }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
            @break
        @case('signature')
            <div class="doc-signature">@foreach ($block['lines'] as $line)<p class="doc-p doc-center" @if ($loop->index === 1) style="font-weight: 700" @endif>{{ $line }}</p>@endforeach</div>
            @break
    @endswitch
@endforeach
