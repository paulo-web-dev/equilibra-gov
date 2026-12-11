@extends('web.layout')
@section('title', 'Enviar documentos')
@section('content')
<div class="page-head">
    <div>
        <h1>Enviar documentos</h1>
        <p class="muted">PDF com texto ou digitalizado. Os arquivos enviados juntos formam um único rascunho: para cada campo vale o documento mais adequado (contrato, aditivo, BDI, planilha, proposta), com a página de origem.</p>
    </div>
</div>

<form class="card" method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data">
    @csrf
    <div class="field">
        <label for="files">Arquivos PDF</label>
        <input id="files" type="file" name="files[]" accept="application/pdf,.pdf" multiple required>
        <p class="muted">Até 20 arquivos de cada vez. Arquivo já enviado (mesmo conteúdo) é recusado.</p>
        @error('files')<p class="error">{{ $message }}</p>@enderror
        @foreach ($errors->get('files.*') as $messages)@foreach ($messages as $message)<p class="error">{{ $message }}</p>@endforeach @endforeach
    </div>
    <div class="two">
        <div class="field">
            <label for="type">Tipo do documento</label>
            <select id="type" name="type">
                <option value="">Identificar pela IA (recomendado)</option>
                @foreach ($types as $type)
                    <option value="{{ $type->value }}" @selected(old('type') === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
            <p class="muted">Informe só se todos os arquivos forem do mesmo tipo.</p>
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
    <button class="btn" type="submit">Enviar</button>
</form>
@endsection
