<?php

/*
| Legal parameters of the calculation engine that are not IBS/CBS rates
| (those live in parametros_tributarios). Law, not code: change here, with
| the source, and the engine follows.
*/
return [

    // PIS/Cofins of the current system: the "antes" of the rebalancing (%).
    'legacy_taxes' => [
        'cumulative' => [
            'pis' => '0.65',
            'cofins' => '3.00',
            'source' => 'Lei 9.718/1998',
        ],
        'non_cumulative' => [
            'pis' => '1.65',
            'cofins' => '7.60',
            'source' => 'Leis 10.637/2002 e 10.833/2003',
        ],
    ],

    'rebalancing' => [
        // |variação tributária| ≤ margem (pontos percentuais) → neutro.
        'neutral_margin' => env('EQUILIBRA_NEUTRAL_MARGIN', '0.10'),

        // Publicação da LC 214/2025: propostas posteriores já deveriam precificar a reforma.
        'reform_publication_date' => '2025-01-16',

        // Formação de preço do Acórdão 3.290/2026-TCU-Plenário, Apêndice B (Tabela B.1).
        'method_source' => 'Acórdão 3.290/2026-TCU-Plenário, Apêndice B (Tabela B.1)',

        // K = 1 + custos indiretos + lucro, sobre os custos diretos (premissa da Tabela B.1).
        'default_markup' => '1.15',

        // ICMS médio embutido nas compras de materiais em 2026, % (premissa da Tabela B.1).
        'materials_icms_rate' => '18',

        // Município sem regra cadastrada: ISS com IBS/CBS na base (coluna padrão da Tabela B.1),
        // sempre com alerta para confirmar com a Fazenda municipal.
        'default_iss_includes_ibs_cbs' => true,
    ],

    // Weekly working-hour limit (EC 141/2026 — fim da escala 6x1), without salary reduction.
    'workweek' => [
        'baseline_weekly_hours' => '44',
        'baseline_source' => 'CF, art. 7º, XIII',
        'stages' => [
            ['from' => '2026-12-16', 'max_weekly_hours' => '42', 'source' => 'EC 141/2026 — 1ª etapa (44h → 42h)'],
            ['from' => '2027-12-16', 'max_weekly_hours' => '40', 'source' => 'EC 141/2026 — 2ª etapa (42h → 40h)'],
        ],
    ],

    // Extraction of contract data with the Claude API (official SDK). The key comes
    // from ANTHROPIC_API_KEY; without it the SDK falls back to an `ant auth login` profile.
    'extraction' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('EQUILIBRA_EXTRACTION_MODEL', 'claude-sonnet-5-5'),
        'max_tokens' => (int) env('EQUILIBRA_EXTRACTION_MAX_TOKENS', 16000),
        // low | medium | high | xhigh | max; null = default of the model (high on Sonnet 5.5).
        'effort' => env('EQUILIBRA_EXTRACTION_EFFORT'),
        // Server-side fallback ("default") when the model declines for policy reasons.
        'server_side_fallback' => (bool) env('EQUILIBRA_EXTRACTION_FALLBACK', true),
        // Request limit is 32 MB; base64 inflates the file by 4/3.
        'max_upload_kb' => (int) env('EQUILIBRA_UPLOAD_MAX_KB', 20480),
        'disk' => env('EQUILIBRA_DOCUMENTS_DISK', 'local'),
        'queue' => env('EQUILIBRA_EXTRACTION_QUEUE', 'default'),
        // US$ per million tokens, for the cost estimate shown per document (claude-sonnet-5-5).
        'pricing' => [
            'input' => '2.00',
            'output' => '10.00',
            'cache_read' => '0.10',
            'cache_write' => '2.50',
        ],
        // Queue flow: Message Batches API (half the price, answer within 24 h). The
        // interactive command (equilibra:extrair) always calls the API directly.
        'batch' => (bool) env('EQUILIBRA_EXTRACTION_BATCH', true),
        'batch_discount' => '0.50',           // price multiplier of the Batch API
        'batch_poll_seconds' => (int) env('EQUILIBRA_BATCH_POLL_SECONDS', 60),
        'batch_max_poll_seconds' => 900,      // backoff ceiling between checks
        'batch_give_up_hours' => 26,          // batches expire after 24 h
        // Output tokens assumed per document in estimates (equilibra:extrair --estimar):
        // 33 fields with excerpts, plus adaptive thinking.
        'estimated_output_tokens' => (int) env('EQUILIBRA_ESTIMATED_OUTPUT_TOKENS', 8000),
    ],

    /*
    | Triage before the extraction: a small model reads only the first page and
    | skips engineering projects, memorials, opinions and session notices.
    */
    'triage' => [
        'enabled' => (bool) env('EQUILIBRA_TRIAGE', true),
        'model' => env('EQUILIBRA_TRIAGE_MODEL', 'claude-haiku-5-5'),
        'max_tokens' => (int) env('EQUILIBRA_TRIAGE_MAX_TOKENS', 2048),
        'effort' => env('EQUILIBRA_TRIAGE_EFFORT', 'low'),
        // Above this size the first page is not isolated (the parser loads the whole file).
        'max_text_mb' => (int) env('EQUILIBRA_TRIAGE_MAX_TEXT_MB', 5),
        // Fewer non-space characters on the first page = scanned: the PDF goes instead.
        'min_text_chars' => 200,
        // claude-haiku-5-5, US$ per million tokens; prompts above 100K tokens cost more.
        'pricing' => ['input' => '0.10', 'output' => '0.50'],
        'pricing_long' => ['input' => '0.50', 'output' => '2.50'],
        'long_prompt_tokens' => 100000,
    ],

    /*
    | Report and recommendation (deterministic rules, no AI). Legal deadlines
    | and criteria with their source; the rite follows LC 214/2025, arts.
    | 373–377 (texto compilado do Planalto).
    */
    'report' => [
        // Prioritization criterion of the Acórdão 3.290/2026-TCU-Plenário: balance
        // below R$ 500 mil = low priority; instruction cost = 80 h × R$ 173,88.
        // Source checked against the acórdão on 2026-12-11.
        'priority_balance_threshold' => '500000.00',
        'instruction_hours' => '80',
        'instruction_hourly_cost' => '173.88',
        'instruction_cost' => '13910.40',
        'priority_source' => 'Acórdão 3.290/2026-TCU-Plenário',
        'priority_source_verified_on' => '2026-12-11',
        // First competence with CBS/IBS effects on the contract price.
        'reform_start' => '2027-01-01',
        // LC 214/2025, art. 376, § 1º: final decision on the contractor's request.
        'decision_days' => 90,
        // Workweek amendment deadline (EC 141/2026, art. 9º). Source checked on 2026-12-11.
        'labor_amendment_deadline' => '2027-10-16',
        'labor_amendment_source' => 'EC 141/2026, art. 9º',
        'labor_amendment_source_verified_on' => '2026-12-11',
    ],

    /*
    | Business module: deadlines of the company's filings (request and reply).
    | Estimates for the follow-up: the contract, a regulation of the public
    | body or a suspension (request for more documents) may change them.
    | Shown with the label below and the source; the documents cite the source.
    */
    'claims' => [
        'estimate_label' => 'estimado, confira no contrato e na lei',
        // Decision on the request, counted from the filing (prorrogável uma vez; suspended while
        // the company does not answer a request for complementation).
        'decision_days' => (int) env('EQUILIBRA_CLAIM_DECISION_DAYS', 90),
        'decision_source' => 'LC 214/2025, art. 376, § 1º',
        // Appeal or request for reconsideration of a denial, counted from the notice; estimated
        // from the decision date, weekends skipped (holidays are not known).
        'appeal_working_days' => (int) env('EQUILIBRA_CLAIM_APPEAL_WORKING_DAYS', 3),
        'appeal_source' => 'Lei 14.133/2021, art. 165',
    ],

    // Years and scenarios the engine runs when a contract is reviewed (only those with parameters).
    'analysis' => [
        'first_year' => 2027,
        'last_year' => 2033,
    ],

    /*
    | Automatic enrichment of a contract draft after the extraction (no AI):
    | CNPJ in the Receita registry through BrasilAPI, IBGE code from city + UF.
    | A failure never breaks the flow: it becomes an alert on the draft.
    */
    'enrichment' => [
        'cnpj' => [
            'url' => env('EQUILIBRA_BRASILAPI_CNPJ_URL', 'https://brasilapi.com.br/api/cnpj/v1/'),
            'timeout' => (int) env('EQUILIBRA_BRASILAPI_TIMEOUT', 5),           // seconds, whole request
            'connect_timeout' => (int) env('EQUILIBRA_BRASILAPI_CONNECT_TIMEOUT', 3),
            'cache_days' => (int) env('EQUILIBRA_BRASILAPI_CACHE_DAYS', 30),
        ],
    ],

    /*
    | Commercial plans: default limits copied to the client when the plan is
    | chosen (the super admin may change them per client). null = no limit.
    | Users = active + pending invitations; analyses = distinct contracts
    | analyzed in the calendar year (re-running one already counted is free);
    | contracts = contracts registered in the account (business plans).
    */
    'plans' => [
        'ate_10_mil' => ['max_users' => 5, 'max_analyses_per_year' => 30],
        'de_10_a_50_mil' => ['max_users' => 10, 'max_analyses_per_year' => 80],
        'acima_50_mil' => ['max_users' => 25, 'max_analyses_per_year' => 250],
        'camara' => ['max_users' => 4, 'max_analyses_per_year' => 15],
        // Business module: contracts = contracts registered in the account (drafts included).
        'empresa_gratuito' => ['max_users' => 1, 'max_analyses_per_year' => null, 'max_contracts' => 1],
        'empresa_pro' => ['max_users' => 3, 'max_analyses_per_year' => null, 'max_contracts' => 20],
        'empresa_terceirizacao' => ['max_users' => 10, 'max_analyses_per_year' => null, 'max_contracts' => 150],
        'personalizado' => ['max_users' => null, 'max_analyses_per_year' => null],
    ],

    // Platform admin: subscriptions ending within these days show on the ADM dashboard.
    'platform' => [
        'expiring_days' => 30,
    ],

    /*
    | Demo seeders (DemoMoncoesSeeder, DemoCompanySeeder, PlatformAdminSeeder):
    | password of every demo user. Outside "local"/"testing" the default is
    | refused, so a public server never gets the well-known "password".
    */
    'demo' => [
        'password' => env('EQUILIBRA_DEMO_PASSWORD', 'password'),
    ],

];
