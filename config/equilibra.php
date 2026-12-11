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

];
