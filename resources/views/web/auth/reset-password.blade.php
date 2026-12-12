@extends('web.auth.shell')
@section('title', 'Redefinir senha')
@section('content')
<h1 class="m-0 text-2xl">Redefinir senha</h1>
<p class="muted mt-1">Escolha a nova senha de acesso.</p>
<form method="POST" action="{{ route('password.update') }}" class="mt-6">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="field">
        <label for="email">E-mail</label>
        <input id="email" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username" @error('email') aria-invalid="true" aria-describedby="email-erro" @enderror>
        @error('email')<p class="error" id="email-erro">{{ $message }}</p>@enderror
    </div>
    @include('web.auth.password-fields')
    <button class="btn gradient w-full py-3" type="submit"><x-icon name="key-round" /> Salvar nova senha</button>
</form>
@endsection
