<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Entrar · Equilibra.gov</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<main class="login">
    <div class="card">
        <p class="brand">Equilibra<span>.gov</span></p>
        <p class="muted">Reequilíbrio de contratos públicos: reforma tributária (LC 214/2025) e fim da escala 6x1 (EC 141/2026).</p>
        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <div class="field">
                <label for="email">E-mail</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
                @error('email')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="password">Senha</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
                @error('password')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="field"><label class="check"><input type="checkbox" name="remember" value="1"> Manter conectado</label></div>
            <button class="btn" type="submit">Entrar</button>
        </form>
    </div>
    @if (app()->environment('local'))
        <p class="muted">Demonstração local: <code>demo@equilibra.gov.test</code> (Prefeitura) ou <code>demo-camara@equilibra.gov.test</code> (Câmara), senha <code>password</code>.</p>
    @endif
</main>
</body>
</html>
