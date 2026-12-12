{{-- "Como usar" for a company client (Business module). --}}
<div class="page-head">
    <div>
        <p class="eyebrow">Guia do Módulo Empresário</p>
        <h1>Como usar o Equilibra.gov na sua empresa</h1>
        <p class="muted">Para fornecedores do poder público: descubra, contrato a contrato, se a reforma tributária dá direito a pedir aumento, se o órgão pode reduzir o preço de ofício, ou se não há efeito, e gere o pedido ou a manifestação.</p>
    </div>
    <div class="actions">
        @can('create', App\Models\ContractDocument::class)<a class="btn" href="{{ route('documents.create') }}"><x-icon name="upload" /> Enviar contrato</a>@endcan
        <a class="btn secondary" href="{{ route('claims.index') }}"><x-icon name="scale" /> Pleitos e prazos</a>
    </div>
</div>

<section aria-labelledby="passos-empresa-titulo" data-testid="ajuda-empresa">
    <h2 id="passos-empresa-titulo" class="sr-only">Passo a passo</h2>
    <ol class="m-0 grid list-none gap-5 p-0 md:grid-cols-2 2xl:grid-cols-5">
        @foreach ([
            ['briefcase-business', 'Informe o seu regime', 'Em <em>Minha empresa</em>, consulte a Receita Federal (situação, CNAE, Simples/MEI) e informe o regime tributário. Ele vale para os contratos executados pelo CNPJ da empresa.'],
            ['upload', 'Envie os contratos', 'Envie o PDF de cada contrato com órgão público (vários órgãos e municípios) e, se tiver, a planilha de custos e o BDI da proposta. A IA extrai os dados; você confere campo a campo.'],
            ['landmark', 'Complete o contrato', 'Na página do contrato, informe o órgão contratante, os empregados alocados (para a jornada 6x1) e, no lucro real, se as receitas do contrato ficam no regime cumulativo do PIS/Cofins.'],
            ['scale', 'Veja o veredito', '"Você tem direito a pedir aumento", "O órgão pode reduzir de ofício: prepare-se" ou "Sem efeito", com o percentual e o valor sobre o saldo a executar a partir de 2027, nos cenários Senado e TCU.'],
            ['file-pen', 'Gere o documento e acompanhe', 'Gere o pedido de reequilíbrio ou a manifestação (DOCX e PDF), ajuste os campos, reúna as provas pelo checklist, protocole e registre a situação: os prazos aparecem no painel.'],
        ] as $i => [$icon, $title, $text])
            <li class="card flex flex-col" data-testid="passo-empresa-{{ $i + 1 }}">
                <span class="mb-3 grid h-10 w-10 place-items-center rounded-full bg-brand-600 text-white"><x-icon :name="$icon" class="h-5 w-5" /></span>
                <p class="eyebrow m-0">Passo {{ $i + 1 }}</p>
                <h3 class="m-0 text-base">{{ $title }}</h3>
                <p class="mb-0 mt-2 text-sm text-slate-700">{!! $text !!}</p>
            </li>
        @endforeach
    </ol>
</section>

<section class="mt-10" aria-labelledby="vereditos-empresa-titulo">
    <h2 id="vereditos-empresa-titulo" class="text-xl">O que cada veredito significa para a empresa</h2>
    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach (\App\Enums\ReportCategory::cases() as $category)
            <div class="verdict-{{ $category->value }} verdict-line rounded-2xl border bg-white p-5 shadow-card">
                <x-verdict-badge :category="$category" :company="true" />
                <p class="mb-0 mt-3 text-sm font-semibold text-slate-900">{{ $category->contractorHeadline() }}</p>
                <p class="mb-0 mt-1 text-sm text-slate-700">{{ $category->contractorDescription() }}</p>
            </div>
        @endforeach
    </div>
</section>

<section class="mt-10" aria-labelledby="prazos-empresa-titulo">
    <h2 id="prazos-empresa-titulo" class="text-xl">Pedido, manifestação e prazos</h2>
    <ul class="mt-4 list-disc space-y-1 pl-5 text-sm text-slate-700">
        <li><strong>Pedido de reequilíbrio (aumento):</strong> protocole durante a vigência do contrato e antes de eventual prorrogação, instruído com o cálculo (LC 214/2025, art. 376, II e IV). O órgão decide em até {{ config('equilibra.claims.decision_days') }} dias do protocolo ({{ config('equilibra.claims.decision_source') }}; {{ config('equilibra.claims.estimate_label') }}), prazo prorrogável uma vez e suspenso enquanto a empresa não atende a pedidos de complementação. Pode haver ajuste provisório (§§ 4º e 5º).</li>
        <li><strong>Manifestação (redução de ofício):</strong> a LC 214 assegura a manifestação da contratada (art. 375), mas não fixa prazo: vale o da notificação do órgão. Registre a data recebida e o prazo na tela do pleito. Os pontos a contestar mais comuns são os créditos efetivamente tomados, a participação real de materiais e o regime real; o documento mostra quanto a variação muda em cada caso.</li>
        <li><strong>Jornada (6x1):</strong> com empregados no contrato, a repactuação pela nova jornada segue o art. 135 da Lei 14.133/2021, com aditivo até {{ \App\Support\ReportFormat::date($amendmentDeadline) }} (EC 141/2026, art. 9º).</li>
        <li><strong>Situação:</strong> a protocolar, protocolado (com data e número), em análise, deferido ou indeferido. Indeferido: confira com o jurídico o recurso ou o pedido de reconsideração ({{ config('equilibra.claims.appeal_source') }}; {{ config('equilibra.claims.appeal_working_days') }} dias úteis da intimação; {{ config('equilibra.claims.estimate_label') }}).</li>
        <li><strong>O documento é um modelo:</strong> o texto é fixo e preenchido com a análise; nada é escrito por IA. Confira com o jurídico e com a contabilidade antes de protocolar.</li>
    </ul>
</section>
