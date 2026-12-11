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

];
