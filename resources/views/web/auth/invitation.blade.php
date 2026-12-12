@extends('web.auth.shell')
@section('title', 'Convite')
@section('content')
@if ($invited === null)
    <h1 class="m-0 text-2xl">Convite inválido</h1>
    <div class="alert error mt-4" role="alert"><x-icon name="triangle-alert" /><div>Este convite venceu, já foi usado ou não existe. Peça ao gestor do seu órgão que reenvie o convite, ou use <a href="{{ route('password.request') }}">Esqueci a senha</a>.</div></div>
@else
    <h1 class="m-0 text-2xl">Bem-vindo(a), {{ $invited->name }}</h1>
    <p class="muted mt-1">{{ $invited->tenant?->legal_name ?? 'Plataforma Equilibra.gov' }} · perfil <strong>{{ $invited->role->label() }}</strong>. {{ $invited->role->description() }}</p>
    <form method="POST" action="{{ route('invitation.accept') }}" class="mt-6">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="email" value="{{ $email }}">
        <div class="field">
            <label for="email-ro">E-mail de acesso</label>
            <input id="email-ro" type="email" value="{{ $email }}" readonly autocomplete="username">
            @error('email')<p class="error">{{ $message }}</p>@enderror
        </div>
        @include('web.auth.password-fields')
        <button class="btn gradient w-full py-3" type="submit"><x-icon name="key-round" /> Definir senha e entrar</button>
    </form>
@endif
@endsection
