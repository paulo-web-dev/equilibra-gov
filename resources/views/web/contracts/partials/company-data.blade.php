{{-- Business module: what the company keeps about the contract it executes. --}}
@php
    $canEdit = auth()->user()->can('update', $contract);
    $lucroReal = $contract->supplier?->tax_regime === \App\Enums\TaxRegime::RealProfit;
@endphp
<details class="card mb-6" data-testid="dados-da-empresa" @if ($errors->companyData->any() || ! $contract->contracting_party_name) open @endif>
    <summary class="card-title cursor-pointer"><x-icon name="briefcase-business" class="h-5 w-5 text-brand-700" /> Órgão contratante, equipe e regime das receitas</summary>
    @if ($errors->companyData->any())<div class="alert impeditivo"><x-icon name="circle-x" /><div>{{ $errors->companyData->first() }}</div></div>@endif
    <form method="POST" action="{{ route('contracts.company-data', $contract) }}" class="mt-3">
        @csrf @method('PUT')
        <fieldset @disabled(! $canEdit) class="m-0 border-0 p-0">
            <div class="two">
                <div class="field">
                    <label for="contracting_party_name">Órgão contratante</label>
                    <input id="contracting_party_name" name="contracting_party_name" value="{{ old('contracting_party_name', $contract->contracting_party_name) }}" placeholder="Ex.: Prefeitura Municipal de …">
                    <p class="muted m-0 mt-1 text-xs">Lido do documento na extração e conferido; corrija aqui se precisar. É o destinatário do pedido ou da manifestação.</p>
                </div>
                <div class="field">
                    <label for="contracting_party_cnpj">CNPJ do órgão</label>
                    <input id="contracting_party_cnpj" name="contracting_party_cnpj" value="{{ old('contracting_party_cnpj', $contract->contracting_party_cnpj ? \App\Support\Cnpj::format($contract->contracting_party_cnpj) : '') }}">
                </div>
                <div class="field">
                    <label for="employee_count">Empregados alocados no contrato</label>
                    <input id="employee_count" name="employee_count" type="number" min="0" value="{{ old('employee_count', $contract->employee_count) }}">
                    <p class="muted m-0 mt-1 text-xs">Para a jornada (6x1). Mais de zero responde "possui empregado na execução".</p>
                </div>
                <div class="field">
                    <label for="real_profit_cumulative_revenue">PIS/Cofins das receitas deste contrato</label>
                    <select id="real_profit_cumulative_revenue" name="real_profit_cumulative_revenue" @disabled(! $lucroReal)>
                        <option value="">{{ $lucroReal ? 'Regime do lucro real (não cumulativo)' : 'Segue o regime da empresa' }}</option>
                        <option value="1" @selected(old('real_profit_cumulative_revenue', $contract->real_profit_cumulative_revenue === true ? '1' : '') === '1')>Cumulativo (art. 10 da Lei 10.833/2003)</option>
                        <option value="0" @selected(old('real_profit_cumulative_revenue', $contract->real_profit_cumulative_revenue === false ? '0' : '') === '0')>Não cumulativo (confirmado)</option>
                    </select>
                    <p class="muted m-0 mt-1 text-xs">Só no lucro real: algumas receitas ficam no regime cumulativo (3,65%). Muda o cálculo.</p>
                </div>
            </div>
            @if ($canEdit)<button class="btn secondary" type="submit"><x-icon name="check" /> Salvar</button>@endif
        </fieldset>
    </form>
</details>
