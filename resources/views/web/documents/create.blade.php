@php use App\Support\UploadLimits; @endphp
@extends('web.layout')
@section('title', 'Enviar documentos')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Passo 1 de 4</p>
        <h1>Enviar documentos</h1>
        <p class="muted">PDF com texto ou digitalizado. Os arquivos enviados juntos formam um único rascunho: para cada campo vale o documento mais adequado (contrato, aditivo, BDI, planilha, proposta), com a página de origem.</p>
    </div>
</div>

@if ($tooLarge)
    <div class="alert error" role="alert" data-testid="envio-grande"><x-icon name="file-warning" /><div><strong>Arquivo grande demais.</strong> {{ $tooLarge }}</div></div>
@endif

<div class="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
    <form class="card" method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data"
        x-data="uploadForm({{ $perFileBytes }}, {{ $perRequestBytes }})" @submit="if (problem) { $event.preventDefault(); } else { sending = true; }">
        @csrf
        <div class="field">
            <label for="files">Arquivos PDF</label>
            <input id="files" x-ref="input" type="file" name="files[]" accept="application/pdf,.pdf" multiple required class="peer sr-only" @change="pick($event.target.files)" aria-describedby="arquivos-ajuda">
            <label for="files" class="peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 peer-focus-visible:ring-offset-2 flex cursor-pointer flex-col items-center rounded-2xl border-2 border-dashed border-brand-300 bg-brand-50/50 px-6 py-10 text-center font-normal transition hover:border-brand-500 hover:bg-brand-50"
                :class="dragging && 'border-brand-600 bg-brand-100'" @dragover.prevent="dragging = true" @dragleave.prevent="dragging = false" @drop.prevent="dragging = false; drop($event)">
                <span class="mb-3 grid h-12 w-12 place-items-center rounded-full bg-brand-600 text-white"><x-icon name="upload" class="h-6 w-6" /></span>
                <span class="font-semibold text-slate-900">Arraste os PDFs para cá ou clique para escolher</span>
                <span class="mt-1 text-sm text-slate-600">Até 20 arquivos por envio · cada PDF até {{ UploadLimits::human($perFileBytes) }}@if ($perRequestBytes > 0) · {{ UploadLimits::human($perRequestBytes) }} no total @endif</span>
            </label>
            <p class="muted mt-2" id="arquivos-ajuda">Arquivo já enviado (mesmo conteúdo) é recusado.</p>

            <ul x-show="files.length" x-cloak class="mt-3 divide-y divide-slate-100 rounded-xl border border-line text-sm">
                <template x-for="file in files" :key="file.name + file.size">
                    <li class="flex items-center justify-between gap-3 px-3 py-2">
                        <span class="truncate" x-text="file.name"></span>
                        <span class="shrink-0 tabular-nums" :class="file.size > perFile ? 'font-semibold text-rose-700' : 'text-slate-600'" x-text="mb(file.size)"></span>
                    </li>
                </template>
            </ul>
            <p x-show="problem" x-cloak class="error" role="alert" x-text="problem"></p>
            @error('files')<p class="error">{{ $message }}</p>@enderror
            @foreach ($errors->get('files.*') as $messages)@foreach ($messages as $message)<p class="error">{{ $message }}</p>@endforeach @endforeach
        </div>

        <div class="two">
            <div class="field">
                <label for="type">Tipo do documento</label>
                <select id="type" name="type" aria-describedby="tipo-ajuda">
                    <option value="">Identificar pela IA (recomendado)</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}" @selected(old('type') === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
                <p class="muted mt-1" id="tipo-ajuda">Informe só se todos os arquivos forem do mesmo tipo.</p>
            </div>
            <div class="field">
                <label for="contract_id">Juntar a um rascunho existente</label>
                <select id="contract_id" name="contract_id">
                    <option value="">Novo rascunho</option>
                    @foreach ($drafts as $draft)
                        <option value="{{ $draft->id }}" @selected((int) old('contract_id', $selectedContract) === $draft->id)>Rascunho #{{ $draft->id }}{{ $draft->number ? ' — '.$draft->number : '' }}</option>
                    @endforeach
                </select>
                @error('contract_id')<p class="error">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="field">
            <label class="check"><input type="checkbox" name="force" value="1" @checked(old('force'))> Extrair mesmo que a triagem indique que o arquivo não traz dados do contrato</label>
        </div>
        <button class="btn" type="submit" :disabled="!!problem || sending">
            <span x-show="!sending" class="inline-flex items-center gap-2"><x-icon name="upload" /> Enviar</span>
            <span x-show="sending" x-cloak class="inline-flex items-center gap-2"><x-icon name="loader-circle" class="h-4 w-4 animate-spin" /> Enviando…</span>
        </button>
    </form>

    <aside class="space-y-4">
        <div class="card-tight">
            <h2 class="card-title"><x-icon name="list-checks" class="h-5 w-5 text-brand-700" /> O que enviar</h2>
            <ul class="m-0 list-disc space-y-1 pl-5 text-sm text-slate-700">
                <li><strong>Contrato</strong> (ou o assinado digitalizado): identificação, valores e vigência.</li>
                <li><strong>Aditivos</strong>: valores e prazos atualizados.</li>
                <li><strong>Planilha de custos e BDI</strong>: materiais, mão de obra, alíquotas e o regime da contratada.</li>
                <li><strong>Proposta</strong>: a data da proposta decide se o Capítulo IV da LC 214 se aplica.</li>
            </ul>
        </div>
        <div class="card-tight">
            <h2 class="card-title"><x-icon name="shield-check" class="h-5 w-5 text-brand-700" /> O que a triagem pula</h2>
            <p class="m-0 text-sm text-slate-700">Projetos de engenharia, memoriais, pareceres, avisos de sessão, relatórios gerados pelo próprio Equilibra.gov e documentos que não são da contratação. Eles ficam guardados; dá para extrair mesmo assim na lista de documentos.</p>
        </div>
    </aside>
</div>
@endsection

@push('head')
<script>
    // Size check before sending: a request over the server limit would be lost.
    function uploadForm(perFile, perRequest) {
        return {
            files: [], problem: '', dragging: false, sending: false, perFile, perRequest,
            mb(bytes) { return (bytes / 1048576).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + ' MB'; },
            drop(event) {
                if (!event.dataTransfer || !event.dataTransfer.files.length) return;
                this.$refs.input.files = event.dataTransfer.files;
                this.pick(event.dataTransfer.files);
            },
            pick(list) {
                this.files = Array.from(list || []);
                const total = this.files.reduce((sum, f) => sum + f.size, 0);
                const big = this.files.filter((f) => f.size > this.perFile);
                this.problem = '';
                if (this.files.length > 20) this.problem = 'Envie no máximo 20 arquivos de cada vez.';
                else if (big.length) this.problem = big.map((f) => f.name).join(', ') + ': acima de ' + this.mb(this.perFile) + ' por PDF. Divida o documento ou envie uma versão menor.';
                else if (this.perRequest > 0 && total > this.perRequest) this.problem = 'Os arquivos somam ' + this.mb(total) + ', acima do limite de ' + this.mb(this.perRequest) + ' por envio. Envie em partes.';
            },
        };
    }
</script>
@endpush
