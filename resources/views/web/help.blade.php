@php use App\Support\ReportFormat as F; @endphp
@extends('web.layout')
@section('title', 'Como usar')
@section('content')
@php $company = auth()->user()->tenant?->isCompany() ?? false; @endphp
@if ($company)
    @include('web.help-company')
@else
<div class="page-head">
    <div>
        <p class="eyebrow">Guia do sistema</p>
        <h1>Como usar o Equilibra.gov</h1>
        <p class="muted">Do PDF do contrato ao relatório com a recomendação, em quatro passos. Os resultados apoiam a decisão do órgão e não substituem a análise jurídica.</p>
    </div>
    @unless (auth()->user()->isSuperAdmin())
    <div class="actions">
        <a class="btn secondary" href="{{ route('dashboard', ['tour' => 1]) }}"><x-icon name="play" /> Rever o tour guiado</a>
        @can('create', App\Models\ContractDocument::class)<a class="btn" href="{{ route('documents.create') }}"><x-icon name="upload" /> Enviar documentos</a>@endcan
    </div>
    @endunless
</div>

{{-- Step by step --}}
<section aria-labelledby="passos-titulo">
    <h2 id="passos-titulo" class="sr-only">Passo a passo</h2>
    <ol class="m-0 grid list-none gap-5 p-0 md:grid-cols-2 2xl:grid-cols-4">
        {{-- 1 --}}
        <li class="card flex flex-col" data-testid="passo-1">
            <div class="mb-4 rounded-xl bg-gradient-to-br from-brand-50 to-accent-50 p-4" aria-hidden="true">
                <div class="rounded-xl border-2 border-dashed border-brand-300 bg-white/80 p-4 text-center">
                    <span class="mx-auto mb-2 grid h-10 w-10 place-items-center rounded-full bg-brand-600 text-white"><x-icon name="upload" class="h-5 w-5" /></span>
                    <div class="mx-auto flex max-w-[180px] flex-col gap-1.5">
                        @foreach (['contrato.pdf', 'aditivo-01.pdf', 'bdi.pdf'] as $file)
                            <div class="flex items-center gap-2 rounded-md bg-white px-2 py-1 text-left text-[11px] text-slate-700 shadow-sm"><x-icon name="file-text" class="h-3.5 w-3.5 text-brand-600" />{{ $file }}</div>
                        @endforeach
                    </div>
                </div>
            </div>
            <p class="eyebrow m-0">Passo 1</p>
            <h3 class="mt-1">Envie os documentos</h3>
            <p class="muted">Contrato, aditivos, planilha de custos, BDI, proposta, edital ou extrato, em PDF com texto ou digitalizado. Os arquivos enviados juntos formam um único rascunho.</p>
            <ul class="mt-auto list-disc space-y-1 pl-5 text-sm text-slate-700">
                <li>A triagem lê só a 1ª página e pula projetos, memoriais, pareceres, avisos de sessão, relatórios do próprio Equilibra.gov e documentos que não são da contratação.</li>
                <li>Arquivo repetido (mesmo conteúdo) é recusado.</li>
            </ul>
        </li>

        {{-- 2 --}}
        <li class="card flex flex-col" data-testid="passo-2">
            <div class="mb-4 grid grid-cols-2 gap-2 rounded-xl bg-slate-100 p-3" aria-hidden="true">
                <div class="rounded-lg bg-white p-2 shadow-sm">
                    <div class="mb-1 h-1.5 w-3/4 rounded bg-slate-200"></div>
                    <div class="mb-1 h-1.5 w-full rounded bg-slate-200"></div>
                    <div class="mb-1 h-1.5 w-2/3 rounded bg-amber-300"></div>
                    <div class="h-1.5 w-5/6 rounded bg-slate-200"></div>
                </div>
                <div class="space-y-1.5">
                    <div class="rounded-md border-l-4 border-emerald-600 bg-emerald-50 px-2 py-1 text-[10px] font-semibold text-emerald-900">Valor global ✓</div>
                    <div class="rounded-md border-l-4 border-amber-500 bg-amber-50 px-2 py-1 text-[10px] font-semibold text-amber-900">Regime</div>
                    <div class="rounded-md border-l-4 border-rose-600 bg-rose-50 px-2 py-1 text-[10px] font-semibold text-rose-900">ISS</div>
                </div>
            </div>
            <p class="eyebrow m-0">Passo 2</p>
            <h3 class="mt-1">Confira campo a campo</h3>
            <p class="muted">O PDF fica à esquerda e os campos à direita. Clicar num campo leva à página da evidência e destaca o trecho.</p>
            <ul class="mt-auto list-disc space-y-1 pl-5 text-sm text-slate-700">
                <li>Cor pela confiança: verde alta, amarela média, vermelha baixa.</li>
                <li>Receita Federal (CNPJ, Simples/MEI) e IBGE completam dados sozinhos; o que você confere nunca muda.</li>
            </ul>
        </li>

        {{-- 3 --}}
        <li class="card flex flex-col" data-testid="passo-3">
            <div class="mb-4 rounded-xl bg-ink-850 p-4" aria-hidden="true">
                <div class="flex items-end justify-center gap-2">
                    <div class="w-8 rounded-t bg-ink-600" style="height: 52px"></div>
                    <div class="w-8 rounded-t bg-brand-gradient" style="height: 38px"></div>
                    <div class="flex flex-col items-center text-accent-300"><x-icon name="trending-down" class="h-6 w-6" /><span class="font-display text-sm font-bold text-white">−3,52%</span></div>
                </div>
                <p class="m-0 mt-2 text-center text-[11px] text-ink-200">carga antes (2026) × depois (2027)</p>
            </div>
            <p class="eyebrow m-0">Passo 3</p>
            <h3 class="mt-1">Marque como conferido e analise</h3>
            <p class="muted">O motor compara a carga tributária efetiva embutida no preço antes e depois, nos cenários Senado e TCU, e calcula a jornada quando há mão de obra.</p>
            <ul class="mt-auto list-disc space-y-1 pl-5 text-sm text-slate-700">
                <li>A base é o saldo a executar a partir de 01/01/2027, nunca o valor global.</li>
                <li>Quando falta um dado, o sistema diz qual e não troca uma alíquota pela outra.</li>
            </ul>
        </li>

        {{-- 4 --}}
        <li class="card flex flex-col" data-testid="passo-4">
            <div class="mb-4 rounded-xl bg-gradient-to-br from-emerald-50 to-brand-50 p-4" aria-hidden="true">
                <div class="rounded-lg bg-white p-3 shadow-sm">
                    <span class="verdict-badge verdict-reduzir_de_oficio"><x-icon name="trending-down" />Reduzir de ofício</span>
                    <div class="mt-2 space-y-1 text-[11px] text-slate-700">
                        <div class="flex items-center gap-1"><x-icon name="square-check" class="h-3.5 w-3.5 text-emerald-700" />Requisitar documentos</div>
                        <div class="flex items-center gap-1"><x-icon name="square" class="h-3.5 w-3.5 text-slate-500" />Instaurar o processo (art. 375)</div>
                    </div>
                </div>
            </div>
            <p class="eyebrow m-0">Passo 4</p>
            <h3 class="mt-1">Siga o relatório</h3>
            <p class="muted">Recomendação, rito, documentos a pedir, próximos passos com datas e a memória de cálculo. Baixe em PDF para juntar ao processo.</p>
            <ul class="mt-auto list-disc space-y-1 pl-5 text-sm text-slate-700">
                <li>Contrato com saldo abaixo de {{ F::money($threshold) }} tem prioridade baixa (custo de instrução de {{ F::money($instructionCost) }}), mas a revisão de ofício continua devida.</li>
            </ul>
        </li>
    </ol>
</section>

{{-- Verdicts --}}
<section class="mt-10" aria-labelledby="vereditos-titulo">
    <h2 id="vereditos-titulo" class="text-xl">O que cada veredito significa</h2>
    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach (\App\Enums\ReportCategory::cases() as $category)
            <div class="verdict-{{ $category->value }} verdict-line rounded-2xl border bg-white p-5 shadow-card">
                <x-verdict-badge :category="$category" />
                <p class="mb-0 mt-3 text-sm text-slate-700">{{ $category->description() }}</p>
            </div>
        @endforeach
    </div>
</section>

@endif

{{-- Profiles, users and subscription --}}
<section class="mt-10" aria-labelledby="perfis-titulo" data-testid="ajuda-perfis">
    <h2 id="perfis-titulo" class="text-xl">Perfis, usuários e assinatura</h2>
    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach (\App\Enums\UserRole::cases() as $role)
            <div class="card-tight">
                <p class="m-0 flex items-center gap-2 font-display text-base font-semibold text-slate-900"><x-icon :name="match ($role->value) { 'super_admin' => 'shield-check', 'gestor' => 'user-cog', 'analista' => 'file-search', default => 'eye' }" /> {{ $role->label() }}</p>
                <p class="m-0 mt-1 text-sm text-slate-700">{{ $role->description() }}</p>
            </div>
        @endforeach
    </div>
    <ul class="mt-4 list-disc space-y-1 pl-5 text-sm text-slate-700">
        <li><strong>Convite:</strong> o gestor convida em <em>Usuários</em>; o convidado recebe um e-mail com o link para definir a senha (vale 7 dias; o gestor pode reenviar). Esqueceu a senha? Use "Esqueci a senha" na tela de login.</li>
        @if ($company)
            <li><strong>Planos da empresa:</strong> Gratuito (1 contrato), Pro e Terceirização, com limite de contratos cadastrados (rascunhos incluídos) e de usuários. No limite, o envio de um contrato novo ou o convite ficam bloqueados com o aviso.</li>
            <li><strong>Assinatura:</strong> suspensa ou vencida deixa a empresa só com leitura (painel, contratos, pleitos e documentos continuam abertos). A situação, o plano e o uso aparecem em <em>Minha empresa</em>.</li>
        @else
        <li><strong>Limites do plano:</strong> número de usuários (ativos e convites pendentes) e de contratos analisados no ano. No limite, o convite ou a análise de um contrato novo ficam bloqueados com o aviso; reanalisar um contrato já contado no ano não consome o limite.</li>
        <li><strong>Assinatura:</strong> suspensa ou vencida deixa o órgão só com leitura (painel, contratos e relatórios continuam abertos). A situação, o plano e o uso aparecem em <em>Meu órgão</em>.</li>
        @endif
        <li><strong>Auditoria:</strong> cadastro, plano, convites, mudanças de perfil, desativações e os acessos do suporte da plataforma ("entrar como", só visualização) ficam registrados com quem, o quê e quando.</li>
    </ul>
</section>

{{-- Glossary --}}
<section class="mt-10" aria-labelledby="glossario-titulo">
    <h2 id="glossario-titulo" class="text-xl">Glossário</h2>
    <dl class="mt-4 grid gap-4 md:grid-cols-2">
        @foreach ([
            ['cbs', 'CBS', 'Contribuição sobre Bens e Serviços, federal, criada pela reforma tributária do consumo (LC 214/2025). Substitui o PIS e a Cofins. É cobrada "por fora" do preço e não cumulativa: o fornecedor abate o que pagou nas compras.'],
            ['ibs', 'IBS', 'Imposto sobre Bens e Serviços, de estados e municípios. Substitui aos poucos o ICMS e o ISS, que caem para 90%, 80%, 70% e 60% do nível original de 2029 a 2032. Também é cobrado por fora e é não cumulativo.'],
            ['redutor', 'Redutor de compras governamentais', 'Redução da alíquota de CBS e IBS nas compras do poder público (LC 214/2025, arts. 373 a 377). A alíquota efetiva no contrato é a alíquota cheia × (1 − redutor). Os valores vigentes de cada cenário ficam em Parâmetros tributários.'],
            ['carga', 'Carga tributária efetiva', 'Quanto de tributo o preço do contrato realmente carrega, considerando base de cálculo, créditos do fornecedor, regime e redutor. O impacto vem da comparação da carga antes (2026) e depois, nunca da troca de uma alíquota pela outra.'],
            ['virada', 'Ponto de virada', 'Percentual de materiais (sobre os custos diretos) em que um contrato no regime cumulativo deixa de ter aumento e passa a ter redução. Acima dele, os créditos de CBS/IBS nos materiais compensam a alíquota nova.'],
            ['cumulativo', 'Cumulativo e não cumulativo', 'Regimes do PIS/Cofins hoje. Cumulativo (3,65%, em geral lucro presumido): sem créditos. Não cumulativo (9,25%, lucro real): com créditos nas compras. Quem é cumulativo tende a ter aumento; quem é não cumulativo, redução.'],
            ['6x1', 'Fim da escala 6x1', 'EC 141/2026: o limite da jornada cai de 44h para 42h em 16/12/2026 e para 40h em 16/12/2027, sem redução salarial. Manter a cobertura do posto exige mais mão de obra; a repactuação é feita por termo aditivo até '.F::date($amendmentDeadline).'.'],
            ['oficio', 'Reduzir de ofício (art. 375)', 'Quando a carga cai, a Administração reduz o preço por iniciativa própria, assegurada a manifestação da contratada.'],
            ['pedido', 'Pedido da contratada (art. 376)', 'Quando a carga sobe, a contratada pede o reequilíbrio durante a vigência, instruído com o cálculo; a decisão sai em até 90 dias do protocolo, prorrogáveis uma vez.'],
            ['saldo', 'Saldo a executar', 'Parte do contrato executada a partir de 01/01/2027, início da CBS. É a base do reequilíbrio; sem o saldo informado, o sistema estima pelo valor mensal ou pela proporção de dias.'],
            ['cenarios', 'Cenários Senado e TCU', 'Senado (principal): alíquotas e redutor aprovados pelo Senado para 2027. TCU (alternativo): os do Acórdão 3.290/2026-TCU-Plenário. O relatório mostra os dois lado a lado.'],
            ['bdi', 'BDI', 'Benefícios e Despesas Indiretas: a parte do preço com tributos, administração e lucro. As alíquotas de PIS e Cofins do BDI ajudam a identificar o regime da contratada.'],
        ] as [$id, $term, $text])
            <div class="card-tight" id="glossario-{{ $id }}">
                <dt class="font-display text-base font-semibold text-slate-900">{{ $term }}</dt>
                <dd class="m-0 mt-1 text-sm text-slate-700">{{ $text }}</dd>
            </div>
        @endforeach
    </dl>
</section>
@endsection
