@extends('web.auth.shell')
@section('title', 'Esqueci a senha')
@section('content')
<h1 class="m-0 text-2xl">Esqueci a senha</h1>
<p class="muted mt-1">Informe o e-mail de acesso. Se ele estiver cadastrado e ativo, enviamos um link para definir uma nova senha.</p>
<form method="POST" action="{{ route('password.email') }}" class="mt-6">
    @csrf
    <div class="field">
        <label for="email">E-mail</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" @error('email') aria-invalid="true" aria-describedby="email-erro" @enderror>
        @error('email')<p class="error" id="email-erro">{{ $message }}</p>@enderror
    </div>
    <button class="btn gradient w-full py-3" type="submit"><x-icon name="send" /> Enviar link</button>
</form>
@endsection
