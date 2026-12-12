<div class="field">
    <label for="password">Nova senha</label>
    <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password" aria-describedby="senha-dica @error('password') senha-erro @enderror" @error('password') aria-invalid="true" @enderror>
    <p class="muted m-0 mt-1 text-xs" id="senha-dica">Mínimo de 8 caracteres.</p>
    @error('password')<p class="error" id="senha-erro">{{ $message }}</p>@enderror
</div>
<div class="field">
    <label for="password_confirmation">Repita a nova senha</label>
    <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
</div>
