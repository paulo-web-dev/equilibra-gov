@extends('web.layout')
@section('title', 'Usuários')
@section('content')
<div class="page-head">
    <div>
        <p class="eyebrow">Gestão do órgão</p>
        <h1>Usuários</h1>
        <p class="muted">Convide quem vai usar o Equilibra.gov no {{ $tenant->legal_name }} e defina o perfil de cada um. O convidado recebe um e-mail com o link para definir a senha.</p>
    </div>
    <div class="actions"><a class="btn secondary" href="{{ route('organization.show') }}"><x-icon name="building-2" /> Meu órgão</a></div>
</div>

<div class="grid gap-4 lg:grid-cols-[1fr_1.4fr]">
    <section class="card" aria-labelledby="convidar">
        <h2 id="convidar" class="mt-0 flex items-center gap-2"><x-icon name="user-plus" /> Convidar usuário</h2>
        <p class="muted" data-testid="uso-usuarios">{{ $seats }} {{ $tenant->max_users !== null ? 'de '.$tenant->max_users : '' }} usuário(s) no plano{{ $tenant->max_users === null ? ' (sem limite)' : '' }} · ativos e convites pendentes contam.</p>
        @if ($limitMessage)
            <div class="alert warn" role="status" data-testid="limite-usuarios"><x-icon name="triangle-alert" /><div>{{ $limitMessage }}</div></div>
        @elseif (! $canManage)
            <div class="alert warn" role="status"><x-icon name="lock" /><div>{{ $denial }}</div></div>
        @endif
        <form method="POST" action="{{ route('users.invite') }}">
            @csrf
            <fieldset @disabled($limitMessage || ! $canManage)>
                <div class="field"><label for="name">Nome</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="off">@error('name')<p class="error">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="email">E-mail</label><input id="email" type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="off">@error('email')<p class="error">{{ $message }}</p>@enderror</div>
                <div class="field">
                    <label for="role">Perfil</label>
                    <select id="role" name="role">
                        @foreach ($roles as $role)<option value="{{ $role->value }}" @selected(old('role', 'analista') === $role->value)>{{ $role->label() }} — {{ $role->description() }}</option>@endforeach
                    </select>
                </div>
                <button class="btn" type="submit"><x-icon name="send" /> Enviar convite</button>
            </fieldset>
        </form>
    </section>

    <section class="card" aria-labelledby="perfis">
        <h2 id="perfis" class="mt-0">Perfis</h2>
        <ul class="m-0 space-y-2 pl-0">
            @foreach ($roles as $role)
                <li class="flex gap-3"><span class="badge info shrink-0">{{ $role->label() }}</span><span>{{ $role->description() }}</span></li>
            @endforeach
        </ul>
        <p class="muted mt-3">O órgão precisa de pelo menos um gestor ativo. Ninguém altera o próprio perfil nem desativa a si mesmo.</p>
    </section>
</div>

<h2 class="mb-3 mt-8">Equipe</h2>
<div class="table-wrap">
    <table class="list" data-testid="equipe">
        <thead><tr><th>Nome</th><th>Perfil</th><th>Situação</th><th>Convite</th><th>Ações</th></tr></thead>
        <tbody>
        @foreach ($members as $member)
            @php $self = $member->is(auth()->user()); @endphp
            <tr>
                <td><strong>{{ $member->name }}</strong>@if ($self) <span class="muted">(você)</span>@endif<div class="muted">{{ $member->email }}</div></td>
                <td>
                    @if ($canManage && ! $self && ! $member->isDeactivated())
                        <form method="POST" action="{{ route('users.role', $member->id) }}" class="flex items-center gap-2">
                            @csrf @method('PUT')
                            <label class="sr-only" for="role-{{ $member->id }}">Perfil de {{ $member->name }}</label>
                            <select id="role-{{ $member->id }}" name="role" class="w-auto">
                                @foreach ($roles as $role)<option value="{{ $role->value }}" @selected($member->role === $role)>{{ $role->label() }}</option>@endforeach
                            </select>
                            <button class="btn small secondary" type="submit">Salvar</button>
                        </form>
                    @else
                        {{ $member->role->label() }}
                    @endif
                </td>
                <td><span @class(['badge', 'ok' => $member->isActive(), 'warn' => $member->isPendingInvitation() && ! $member->isDeactivated(), 'bad' => $member->isDeactivated()])>{{ $member->statusLabel() }}</span></td>
                <td class="text-sm">
                    @if ($member->invited_at)
                        {{ $member->invited_at->format('d/m/Y') }}@if ($member->inviter) <div class="muted">por {{ $member->inviter->name }}</div>@endif
                    @else
                        <span class="muted">—</span>
                    @endif
                </td>
                <td>
                    @if ($canManage && ! $self)
                        <div class="flex flex-wrap gap-2">
                            @if ($member->isPendingInvitation() && ! $member->isDeactivated())
                                <form method="POST" action="{{ route('users.resend', $member->id) }}">@csrf<button class="btn small secondary" type="submit"><x-icon name="send" /> Reenviar convite</button></form>
                            @endif
                            @if ($member->isDeactivated())
                                <form method="POST" action="{{ route('users.reactivate', $member->id) }}">@csrf<button class="btn small secondary" type="submit"><x-icon name="user-check" /> Reativar</button></form>
                            @else
                                <form method="POST" action="{{ route('users.deactivate', $member->id) }}">@csrf<button class="btn small danger" type="submit"><x-icon name="user-x" /> Desativar</button></form>
                            @endif
                        </div>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>

<h2 class="mb-3 mt-8">Histórico de usuários</h2>
@include('web.partials.audit', ['history' => $history])
@endsection
