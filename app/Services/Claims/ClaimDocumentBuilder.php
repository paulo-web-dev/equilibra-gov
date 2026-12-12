<?php

namespace App\Services\Claims;

use App\Domain\Support\Format;
use App\Enums\ClaimKind;
use App\Enums\PisCofinsRegime;
use App\Enums\ReportCategory;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;
use App\Exceptions\BusinessRuleViolation;
use App\Models\Analysis;
use App\Models\Contract;
use App\Models\ContractorClaim;
use App\Models\Tenant;
use App\Services\Contracts\ContractAnalyzer;
use App\Services\Reports\ContractReportBuilder;
use App\Support\Cnpj;
use App\Support\ReportFormat;
use Illuminate\Support\Carbon;

/**
 * The company's documents (Business module), from deterministic templates
 * filled with the latest analysis and the claim's editable texts — no AI:
 *
 * - request for rebalancing (LC 214/2025, arts. 374 a 377; EC 141/2026,
 *   art. 9º, for the workweek): facts, law, calculation (cost sheet before
 *   and after, scenarios, memory), requests and attached documents;
 * - reply to a reduction de ofício (art. 375): the points to contest —
 *   credits actually taken, materials, the real regime, ISS base, workweek —
 *   with what-if variations from the engine, requests and the proof checklist.
 *
 * Output: blocks for the HTML/PDF view and the .docx writer (same model, see
 * App\Support\DocxWriter), plus the checklist and warnings the screen shows.
 */
final class ClaimDocumentBuilder
{
    private const MONTHS = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    public function __construct(
        private readonly ContractReportBuilder $reports,
        private readonly ContractAnalyzer $analyzer,
    ) {}

    /** @return array<string, mixed> */
    public function build(ContractorClaim $claim, ?Carbon $today = null): array
    {
        $contract = Contract::query()->with('supplier')->findOrFail($claim->contract_id);
        $tenant = Tenant::query()->findOrFail($claim->tenant_id);
        $report = $this->reports->build($contract);
        $f = $claim->fields;
        $today ??= Carbon::today();

        $year = collect($report['tax_reform']['years'])->first(
            fn (array $y) => ($y['scenarios']['principal']['calculable'] ?? false) || ($y['scenarios']['alternativo']['calculable'] ?? false),
        );

        if ($year === null) {
            throw new BusinessRuleViolation('O contrato não tem cenário calculado: complete os dados e refaça a análise antes de gerar o documento.', 409);
        }

        $main = ($year['scenarios']['principal']['calculable'] ?? false) ? $year['scenarios']['principal'] : $year['scenarios']['alternativo'];
        $other = $main['scenario'] === 'principal' ? ($year['scenarios']['alternativo'] ?? null) : null;
        $ctx = compact('contract', 'tenant', 'report', 'f', 'year', 'main', 'other', 'today');

        $warnings = [];

        if (ClaimKind::forCategory(ReportCategory::from($report['recommendation']['category'])) !== $claim->kind) {
            $warnings[] = 'A última análise não indica '.($claim->kind === ClaimKind::Request ? 'aumento' : 'redução')
                ." (veredito atual: {$report['contractor_view']['label']}). Confira antes de usar este documento.";
        }

        if (blank($f['contracting_party'] ?? null)) {
            $warnings[] = 'Informe o órgão contratante (destinatário do documento).';
        }

        if (blank($f['signatory_name'] ?? null)) {
            $warnings[] = 'Informe o nome de quem assina.';
        }

        if (! ($main['applicable'] ?? true)) {
            $warnings[] = 'Proposta posterior à LC 214/2025: os valores são só referência e o rito dos arts. 373 a 377, em regra, não se aplica.';
        }

        [$blocks, $checklist, $points] = $claim->kind === ClaimKind::Request ? $this->request($ctx) : $this->defense($ctx);
        $done = (array) ($f['proofs_done'] ?? []);

        return [
            'kind' => $claim->kind->value,
            'kind_label' => $claim->kind->label(),
            'title' => $blocks[0]['text'],
            'filename' => sprintf('%s-contrato-%s', $claim->kind === ClaimKind::Request ? 'pedido-de-reequilibrio' : 'manifestacao-reducao', trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', (string) $contract->number), '-')),
            'blocks' => $blocks,
            'points' => $points,
            'checklist' => array_map(fn (array $item) => [...$item, 'done' => in_array($item['key'], $done, true)], $checklist),
            'warnings' => $warnings,
            'scenario' => [
                'label' => $main['source_label'],
                'year' => $year['year'],
                'percent' => $main['tax_variation']['percent'],
                'amount' => $main['tax_variation']['amount'],
                'base_value' => $report['base']['base_value'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $c
     * @return array{0: list<array<string, mixed>>, 1: list<array{key: string, label: string}>, 2: list<array{title: string, text: string}>}
     */
    private function request(array $c): array
    {
        ['contract' => $contract, 'report' => $report, 'f' => $f, 'main' => $main, 'year' => $year] = $c;
        $workweek = $report['workweek'];
        $stages = array_values(array_filter($workweek['stages'] ?? [], fn (array $s) => $s['applies']));
        $labor = ($f['include_labor'] ?? '1') === '1' && $stages !== [];
        $base = $report['base'];
        $variation = $main['tax_variation'];
        $newValue = bcadd((string) $base['base_value'], (string) $variation['amount'], 2);

        $blocks = [
            ['type' => 'title', 'text' => 'REQUERIMENTO DE REEQUILÍBRIO ECONÔMICO-FINANCEIRO'],
            ...$this->opening($c),
            ['type' => 'paragraph', 'text' => sprintf(
                '%s, inscrita no CNPJ sob o nº %s, contratada no ajuste em referência, por seu representante legal ao final assinado, vem, com fundamento nos arts. 374 a 377 da Lei Complementar nº 214, de 16 de janeiro de 2025, requerer o REEQUILÍBRIO ECONÔMICO-FINANCEIRO do contrato, em razão do aumento da carga tributária efetiva decorrente da reforma tributária do consumo (CBS e IBS)%s, pelos fatos e fundamentos a seguir.',
                $this->companyName($c),
                $this->companyCnpj($c),
                $labor ? ', bem como a REPACTUAÇÃO decorrente da nova jornada de trabalho (Emenda Constitucional nº 141/2026)' : '',
            )],
            ['type' => 'heading', 'text' => '1. Dos fatos'],
            ['type' => 'paragraph', 'text' => $this->contractFacts($c)],
            ['type' => 'paragraph', 'text' => sprintf(
                'A partir de 1º de janeiro de 2027, com o início da cobrança da CBS, a carga tributária efetiva embutida no preço do contrato muda. Pelo método do Acórdão nº 3.290/2026-TCU-Plenário (Apêndice B), a carga efetiva passa de %s do valor (%s) para %s (%s), o que exige a variação de %s (%s) sobre o %s, de %s (cenário %s, ano %d).',
                ReportFormat::percent($main['burden_before']['rate']),
                ReportFormat::money($main['burden_before']['amount']),
                ReportFormat::percent($main['burden_after']['rate']),
                ReportFormat::money($main['burden_after']['amount']),
                ReportFormat::percent($variation['percent'], signed: true),
                ReportFormat::money($variation['amount'], signed: true),
                $base['base_value_source'],
                ReportFormat::money($base['base_value']),
                $main['source_label'],
                $year['year'],
            )],
            ['type' => 'paragraph', 'text' => $this->regimeSentence($c)],
        ];

        if ($labor) {
            $first = $stages[0];
            $blocks[] = ['type' => 'paragraph', 'text' => sprintf(
                'Além disso, a Emenda Constitucional nº 141/2026 reduziu o limite da jornada semanal de trabalho. A convenção coletiva usada no preço prevê %sh semanais%s; mantida a cobertura dos postos e sem redução salarial, a etapa de %sh (a partir de %s) aumenta o custo da mão de obra em %s, ou %s sobre o saldo da etapa.',
                ReportFormat::hours($workweek['cct_weekly_hours']),
                $contract->employee_count ? sprintf(' e o contrato emprega %d %s', $contract->employee_count, $contract->employee_count === 1 ? 'pessoa' : 'pessoas') : '',
                ReportFormat::hours($first['new_weekly_hours']),
                ReportFormat::date($first['from']),
                ReportFormat::percent($first['hours_variation_percent'], signed: true),
                ReportFormat::money($first['cost_increase'], signed: true),
            )];
        }

        $blocks[] = ['type' => 'heading', 'text' => '2. Do direito'];
        $blocks[] = ['type' => 'paragraph', 'text' => 'A Lei Complementar nº 214/2025 disciplina, nos arts. 373 a 377, os contratos administrativos firmados antes da reforma. O art. 374 assegura o reequilíbrio econômico-financeiro quando a mudança da carga tributária efetiva alterar o equilíbrio original, com o repasse integral do IBS e da CBS ao contratante (§ 1º), ainda que a matriz de riscos atribua o risco tributário à contratada (§ 2º).'];
        $blocks[] = ['type' => 'paragraph', 'text' => 'Quando o reequilíbrio aumenta o preço, ele depende de pedido da contratada, apresentado durante a vigência do contrato e antes de eventual prorrogação (art. 376, II), instruído com o cálculo (art. 376, IV), em procedimento específico e prioritário. A Administração decide em até '.self::decisionDays().' dias do protocolo, prazo prorrogável uma vez e suspenso enquanto a contratada não atende a pedido de complementação ('.self::decisionSource().'), preferindo a alteração da remuneração (art. 376, § 2º); enquanto o pedido é analisado, pode conceder ajuste provisório (art. 376, §§ 4º e 5º).'];

        if ($labor) {
            $blocks[] = ['type' => 'paragraph', 'text' => sprintf(
                'A nova jornada é fato superveniente que altera o custo da mão de obra dedicada: a repactuação segue o art. 135 da Lei nº 14.133/2021 e deve ser formalizada por termo aditivo até %s (%s).',
                ReportFormat::date($workweek['amendment_deadline']),
                $workweek['amendment_source'],
            )];
        }

        $blocks[] = ['type' => 'heading', 'text' => '3. Do cálculo'];
        $blocks[] = ['type' => 'paragraph', 'text' => $this->methodSentence($c)];

        if ($sheet = $this->costSheet($c)) {
            $blocks[] = ['type' => 'paragraph', 'text' => sprintf('Planilha de formação do preço, antes (2026) e depois (%d), sobre a base de %s:', $year['year'], ReportFormat::money($base['base_value'])), 'bold' => true];
            $blocks[] = $sheet;
        }

        $blocks[] = ['type' => 'paragraph', 'text' => 'Resultado por cenário:', 'bold' => true];
        $blocks[] = $this->scenarioTable($c);

        if ($labor) {
            $blocks[] = ['type' => 'paragraph', 'text' => 'Mão de obra (EC 141/2026), por etapa:', 'bold' => true];
            $blocks[] = [
                'type' => 'table',
                'header' => ['Etapa', 'Desde', 'Mão de obra antes', 'Depois', 'Acréscimo'],
                'align' => ['left', 'left', 'right', 'right', 'right'],
                'rows' => array_map(fn (array $s) => [
                    $s['legal_source'],
                    ReportFormat::date($s['from']),
                    ReportFormat::money($s['labor_cost']),
                    ReportFormat::money($s['labor_cost_after']),
                    ReportFormat::money($s['cost_increase'], signed: true).' ('.ReportFormat::percent($s['hours_variation_percent'], signed: true).')',
                ], $stages),
            ];
        }

        $blocks[] = ['type' => 'paragraph', 'text' => 'Memória de cálculo:', 'bold' => true];
        $blocks[] = ['type' => 'list', 'items' => array_values(array_filter($main['memory'], fn (string $line) => ! str_starts_with($line, '—')))];

        $requests = [
            'o reconhecimento do desequilíbrio econômico-financeiro do contrato causado pela reforma tributária do consumo (LC 214/2025, art. 374);',
            sprintf(
                'a alteração da remuneração do contrato em %s, passando o saldo a executar de %s para %s, com efeitos a partir das competências de janeiro de %d (LC 214/2025, art. 376, § 2º);',
                ReportFormat::percent($variation['percent'], signed: true),
                ReportFormat::money($base['base_value']),
                ReportFormat::money($newValue),
                $year['year'],
            ),
        ];

        if (($f['provisional_adjustment'] ?? '1') === '1') {
            $requests[] = 'a concessão de ajuste provisório do preço enquanto este pedido é analisado (LC 214/2025, art. 376, §§ 4º e 5º);';
        }

        if ($labor) {
            $requests[] = sprintf('a repactuação do contrato em razão da nova jornada de trabalho (EC 141/2026), por termo aditivo até %s (Lei nº 14.133/2021, art. 135);', ReportFormat::date($workweek['amendment_deadline']));
        }

        $requests[] = 'a decisão no prazo de '.self::decisionDays().' dias do protocolo ('.self::decisionSource().').';

        $blocks[] = ['type' => 'heading', 'text' => '4. Do pedido'];
        $blocks[] = ['type' => 'paragraph', 'text' => 'Diante do exposto, requer:'];
        $blocks[] = ['type' => 'list', 'items' => self::lettered($requests)];

        if (! blank($f['additional_arguments'] ?? null)) {
            $blocks[] = ['type' => 'paragraph', 'text' => $f['additional_arguments']];
        }

        $attachments = array_values(array_unique([
            'Relatório de impacto do contrato (Equilibra.gov), com a memória de cálculo completa dos cenários.',
            ...$report['recommendation']['documents'],
        ]));
        $checklist = array_map(fn (string $text) => ['key' => substr(md5($text), 0, 10), 'label' => $text], $attachments);

        $blocks[] = ['type' => 'heading', 'text' => '5. Documentos anexos'];
        $blocks[] = ['type' => 'list', 'items' => self::numbered(array_column($checklist, 'label'))];

        return [[...$blocks, ...$this->closing($c)], $checklist, []];
    }

    /**
     * @param  array<string, mixed>  $c
     * @return array{0: list<array<string, mixed>>, 1: list<array{key: string, label: string}>, 2: list<array{title: string, text: string}>}
     */
    private function defense(array $c): array
    {
        ['contract' => $contract, 'report' => $report, 'f' => $f, 'main' => $main, 'year' => $year] = $c;
        $variation = $main['tax_variation'];
        $base = $report['base'];
        $regime = $contract->supplier?->tax_regime;
        $scenario = TaxScenario::from($main['scenario']);
        $materials = (string) ($contract->materials_share ?? '0');
        $laborStages = array_values(array_filter($report['workweek']['stages'] ?? [], fn (array $s) => $s['applies']));
        $points = [];

        if (bccomp($materials, '0', 4) > 0) {
            $noCredit = $this->analyzer->variant($contract, $scenario, $year['year'], ['materials_share' => '0.0000']);
            $points[] = ['title' => 'Créditos efetivamente tomados', 'text' => sprintf(
                'A estimativa supõe que todo o IBS/CBS das aquisições de materiais e insumos (%s dos custos diretos, com ICMS de %s embutido em 2026) gera crédito integral para a empresa. Compras de fornecedores do Simples Nacional (crédito limitado ao IBS/CBS recolhido pelo fornecedor nesse regime), itens sem documento fiscal hábil e insumos de uso misto geram crédito menor ou nenhum.%s%s',
                ReportFormat::percent($materials),
                ReportFormat::percent($main['premises']['materials_icms_rate']),
                $noCredit === null ? '' : sprintf(' Sem os créditos dos materiais, a variação seria de %s (%s), e não de %s.', ReportFormat::percent($noCredit->taxVariationPercent, signed: true), ReportFormat::money($noCredit->taxVariationAmount, signed: true), ReportFormat::percent($variation['percent'], signed: true)),
                blank($f['credit_notes'] ?? null) ? '' : ' '.$f['credit_notes'],
            )];
        }

        $actual = (string) ($f['actual_materials_share'] ?? '');
        $actualResult = $actual === '' ? null : $this->analyzer->variant($contract, $scenario, $year['year'], ['materials_share' => $actual]);
        $points[] = ['title' => 'Participação real dos materiais', 'text' => sprintf(
            'A estimativa usa %s dos custos diretos em materiais e insumos.%s A participação deve ser apurada pela planilha de custos e pelas notas fiscais do próprio contrato, não por média.%s',
            ReportFormat::percent($materials),
            $actualResult === null ? '' : sprintf(' Pela planilha da empresa, a participação real é de %s, o que leva a uma variação de %s (%s).', ReportFormat::percent($actual), ReportFormat::percent($actualResult->taxVariationPercent, signed: true), ReportFormat::money($actualResult->taxVariationAmount, signed: true)),
            $main['materials_break_even'] ? sprintf(' Ponto de virada: com %s dos custos diretos em materiais, a variação seria nula.', ReportFormat::percent($main['materials_break_even'])) : '',
        )];

        if ($regime === TaxRegime::RealProfit && $main['pis_cofins_regime'] === PisCofinsRegime::NonCumulative->value) {
            $cumulative = $this->analyzer->variant($contract, $scenario, $year['year'], ['real_profit_cumulative_revenue' => true]);
            $points[] = ['title' => 'Regime real do PIS/Cofins das receitas do contrato', 'text' => sprintf(
                'A estimativa considera o PIS/Cofins no regime não cumulativo (9,25%%, com créditos). Se as receitas deste contrato estiverem no regime cumulativo (art. 10 da Lei nº 10.833/2003), a carga anterior era de 3,65%% sobre a receita%s. O regime das receitas deve ser confirmado pela EFD-Contribuições.',
                $cumulative === null ? '' : sprintf(' e a variação seria de %s (%s)', ReportFormat::percent($cumulative->taxVariationPercent, signed: true), ReportFormat::money($cumulative->taxVariationAmount, signed: true)),
            )];
        } elseif ($regime === TaxRegime::PresumedProfit) {
            $points[] = ['title' => 'Regime real da empresa', 'text' => 'No lucro presumido (PIS/Cofins cumulativo, 3,65%), a carga só cai quando os materiais e insumos com crédito superam o ponto de virada; a participação real dos materiais decide o sentido. O regime deve ser confirmado pela ECF do ano-calendário.'];
        } else {
            $points[] = ['title' => 'Regime real da empresa', 'text' => sprintf('A estimativa usa o regime %s. Confirme-o pela ECF e pela EFD-Contribuições: o regime define a carga anterior à reforma e os créditos.', mb_strtolower($report['header']['supplier']['tax_regime_label']))];
        }

        foreach ($main['alerts'] as $alert) {
            if ($alert['code'] === 'iss_base_unconfirmed') {
                $points[] = ['title' => 'Base do ISS', 'text' => $alert['message']];
            }
        }

        if ($laborStages !== [] && $main['labor_variation']['amount'] !== null) {
            $points[] = ['title' => 'Jornada de trabalho (EC 141/2026) na mesma competência', 'text' => sprintf(
                'O custo da mão de obra sobe com a nova jornada (%s de horas na etapa de %sh). Combinadas, a variação tributária e a da jornada dão %s (%s): a redução não deve ser aplicada sem a repactuação da jornada, sob pena de reduzir o preço quando o custo do contrato sobe.',
                ReportFormat::percent($laborStages[0]['hours_variation_percent'], signed: true),
                ReportFormat::hours($laborStages[0]['new_weekly_hours']),
                ReportFormat::percent($main['combined']['percent'], signed: true),
                ReportFormat::money($main['combined']['amount'], signed: true),
            )];
        }

        if (in_array($main['tax_parameter']['normative_status'], ['pendente_promulgacao', 'estimativa'], true)) {
            $points[] = ['title' => 'Parâmetros ainda não definitivos', 'text' => sprintf('As alíquotas e o redutor usados estão com status "%s". A revisão deve usar os valores definitivos.', $main['tax_parameter']['normative_status_label'])];
        }

        $blocks = [
            ['type' => 'title', 'text' => 'MANIFESTAÇÃO DA CONTRATADA SOBRE A REVISÃO DE OFÍCIO'],
            ...$this->opening($c, blank($f['notice_reference'] ?? null) ? null : 'Notificação '.$f['notice_reference']),
            ['type' => 'paragraph', 'text' => sprintf(
                '%s, inscrita no CNPJ sob o nº %s, contratada no ajuste em referência, por seu representante legal ao final assinado, vem apresentar MANIFESTAÇÃO sobre a revisão de ofício do preço do contrato em razão da reforma tributária do consumo, assegurada pelo art. 375 da Lei Complementar nº 214/2025, nos termos a seguir.',
                $this->companyName($c),
                $this->companyCnpj($c),
            )],
            ['type' => 'heading', 'text' => '1. Da revisão'],
            ['type' => 'paragraph', 'text' => $this->contractFacts($c)],
            ['type' => 'paragraph', 'text' => sprintf(
                'Pelo método do Acórdão nº 3.290/2026-TCU-Plenário, a estimativa indica variação de %s (%s) sobre o %s, de %s (cenário %s, ano %d). Essa estimativa depende de premissas que precisam refletir a situação real da empresa: aplicada sem elas, a redução iria além do efeito efetivo da reforma e romperia o equilíbrio do contrato em desfavor da contratada.',
                ReportFormat::percent($variation['percent'], signed: true),
                ReportFormat::money($variation['amount'], signed: true),
                $base['base_value_source'],
                ReportFormat::money($base['base_value']),
                $main['source_label'],
                $year['year'],
            )],
            ['type' => 'paragraph', 'text' => $this->methodSentence($c)],
            ['type' => 'heading', 'text' => '2. Dos pontos a considerar'],
        ];

        foreach ($points as $i => $point) {
            $blocks[] = ['type' => 'paragraph', 'text' => sprintf('2.%d. %s', $i + 1, $point['title']), 'bold' => true];
            $blocks[] = ['type' => 'paragraph', 'text' => $point['text']];
        }

        $requests = [
            'que a revisão considere os créditos efetivamente tomados, a participação real dos materiais e o regime de PIS/Cofins das receitas do contrato, comprovados pelos documentos anexos;',
            'que a eventual redução alcance apenas as competências a partir de janeiro de 2027 e seja calculada com os parâmetros definitivos;',
        ];

        if ($laborStages !== []) {
            $requests[] = 'que a revisão seja processada em conjunto com a repactuação decorrente da nova jornada de trabalho (EC 141/2026);';
        }

        $requests[] = 'a concessão de prazo para complementação documental, se necessário.';

        $blocks[] = ['type' => 'heading', 'text' => '3. Dos pedidos'];
        $blocks[] = ['type' => 'paragraph', 'text' => 'Diante do exposto, requer:'];
        $blocks[] = ['type' => 'list', 'items' => self::lettered($requests)];

        if (! blank($f['additional_arguments'] ?? null)) {
            $blocks[] = ['type' => 'paragraph', 'text' => $f['additional_arguments']];
        }

        $proofs = [
            ['key' => 'efd', 'label' => 'EFD-Contribuições dos últimos 12 meses (créditos de PIS/Cofins efetivamente apropriados).'],
            ['key' => 'ecf', 'label' => 'ECF do último ano-calendário (forma de tributação).'],
            ['key' => 'nfe_materiais', 'label' => 'Notas fiscais de aquisição dos materiais e insumos do contrato, com o ICMS destacado e o regime de cada fornecedor.'],
            ['key' => 'fornecedores_simples', 'label' => 'Relação dos fornecedores optantes do Simples Nacional (crédito de IBS/CBS limitado ao recolhido nesse regime).'],
            ['key' => 'planilha', 'label' => 'Planilha de custos e formação de preços da proposta e a atualizada (participação real dos materiais nos custos diretos).'],
            ['key' => 'bdi', 'label' => 'Composição do BDI.'],
            ['key' => 'beneficios', 'label' => 'Declaração de benefícios ou incentivos fiscais ligados a ICMS, ISS, PIS e Cofins (LC 214/2025, art. 374, § 1º, d).'],
        ];

        if ($regime === TaxRegime::RealProfit) {
            $proofs[] = ['key' => 'receita_cumulativa', 'label' => 'Se for o caso, demonstração de que as receitas do contrato estão no regime cumulativo do PIS/Cofins (art. 10 da Lei nº 10.833/2003).'];
        }

        if ($laborStages !== []) {
            $proofs[] = ['key' => 'cct_folha', 'label' => 'Convenção coletiva vigente e folha dos empregados alocados no contrato (eSocial)'
                .($contract->employee_count ? " — {$contract->employee_count} ".($contract->employee_count === 1 ? 'pessoa' : 'pessoas') : '').'.'];
        }

        $blocks[] = ['type' => 'heading', 'text' => '4. Provas anexas'];
        $blocks[] = ['type' => 'list', 'items' => self::numbered(array_column($proofs, 'label'))];

        return [[...$blocks, ...$this->closing($c)], $proofs, $points];
    }

    /**
     * @param  array<string, mixed>  $c
     * @return list<array<string, mixed>>
     */
    private function opening(array $c, ?string $extra = null): array
    {
        ['contract' => $contract, 'f' => $f] = $c;
        $ref = 'Ref.: Contrato nº '.$contract->number
            .(blank($f['process_number'] ?? null) ? '' : ' — Processo nº '.$f['process_number'])
            .($extra === null ? '' : ' — '.$extra);

        return [
            ['type' => 'paragraph', 'text' => trim(($f['addressee'] ?: 'À autoridade competente')."\n".($f['contracting_party'] ?: '[órgão contratante]')), 'align' => 'left'],
            ['type' => 'paragraph', 'text' => $ref, 'bold' => true, 'align' => 'left'],
            ['type' => 'paragraph', 'text' => 'Objeto: '.$contract->object, 'align' => 'left'],
        ];
    }

    /**
     * @param  array<string, mixed>  $c
     * @return list<array<string, mixed>>
     */
    private function closing(array $c): array
    {
        ['f' => $f, 'today' => $today] = $c;
        $date = sprintf('%s, %d de %s de %d.', ($f['place'] ?? '') ?: $c['tenant']->city, $today->day, self::MONTHS[$today->month - 1], $today->year);

        return [
            ['type' => 'paragraph', 'text' => 'Termos em que pede deferimento.'],
            ['type' => 'paragraph', 'text' => $date, 'align' => 'right'],
            ['type' => 'signature', 'lines' => array_values(array_filter([
                '______________________________________',
                ($f['signatory_name'] ?? '') ?: '[nome de quem assina]',
                trim(($f['signatory_role'] ?? '').(blank($f['signatory_document'] ?? null) ? '' : ' — CPF '.$f['signatory_document'])),
                $this->companyName($c),
                'CNPJ '.$this->companyCnpj($c),
            ], fn (string $line) => $line !== ''))],
        ];
    }

    /** @param array<string, mixed> $c */
    private function contractFacts(array $c): string
    {
        ['contract' => $contract, 'report' => $report] = $c;
        $header = $report['header']['contract'];
        $proposal = $header['proposal_date'];

        return sprintf(
            'O contrato nº %s%s tem vigência de %s a %s e valor global de %s. %s',
            $contract->number,
            $contract->signed_on ? ', assinado em '.ReportFormat::date($contract->signed_on->toDateString()).',' : '',
            ReportFormat::date($header['starts_on']),
            $header['ends_on'] ? ReportFormat::date($header['ends_on']) : '(fim não informado)',
            ReportFormat::money($header['total_value']),
            match (true) {
                $proposal === null => 'A data da proposta não foi informada.',
                $proposal < '2025-01-16' => 'A proposta da empresa é de '.ReportFormat::date($proposal).', anterior à publicação da LC 214/2025 (16/01/2025): o preço foi formado sem considerar a reforma.',
                default => 'A proposta da empresa é de '.ReportFormat::date($proposal).', posterior à publicação da LC 214/2025.',
            },
        );
    }

    /** @param array<string, mixed> $c */
    private function regimeSentence(array $c): string
    {
        ['report' => $report, 'main' => $main] = $c;
        $pis = $main['pis_cofins_regime'] === PisCofinsRegime::Cumulative->value
            ? 'no regime cumulativo (3,65%)'
            : 'no regime não cumulativo (9,25%, com créditos)';

        return sprintf(
            'A empresa é tributada pelo %s, com o PIS/Cofins das receitas do contrato %s; o ISS do município da prestação é de %s.',
            mb_strtolower($report['header']['supplier']['tax_regime_label']),
            $pis,
            ReportFormat::percent((string) $c['contract']->iss_rate),
        );
    }

    /** @param array<string, mixed> $c */
    private function methodSentence(array $c): string
    {
        ['main' => $main, 'year' => $year] = $c;

        return sprintf(
            'Método do Acórdão nº 3.290/2026-TCU-Plenário (Apêndice B, Tabela B.1): preço = K × custos diretos + tributos; o reequilíbrio preserva K × custos diretos, líquidos de créditos, antes (2026) e depois (%d). Premissas: K = %s; ICMS embutido nos materiais em 2026 = %s; %s. Parâmetros: %s (%s).',
            $year['year'],
            Format::decimal((string) $main['premises']['markup'], 2),
            ReportFormat::percent($main['premises']['materials_icms_rate']),
            $main['premises']['iss_includes_ibs_cbs'] ? 'ISS com IBS/CBS na base' : 'ISS sem IBS/CBS na base',
            $main['tax_parameter']['description'],
            mb_strtolower($main['tax_parameter']['normative_status_label']),
        );
    }

    /**
     * Price composition before and after, from the analysis (runs older than
     * the cost sheet have none: the table is left out).
     *
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>|null
     */
    private function costSheet(array $c): ?array
    {
        $run = ContractReportBuilder::latestRun($c['contract'])
            ->first(fn (Analysis $a) => $a->scenario->value === $c['main']['scenario'] && $a->reference_year === $c['year']['year']);
        $sheet = $run?->result['cost_sheet'] ?? [];

        if ($sheet === []) {
            return null;
        }

        $line = function (string $label, string $key, bool $deduction = false) use ($sheet): array {
            $before = $deduction ? bcmul($sheet['before'][$key], '-1', 2) : $sheet['before'][$key];
            $after = $deduction ? bcmul($sheet['after'][$key], '-1', 2) : $sheet['after'][$key];

            return [$label, ReportFormat::money($before), ReportFormat::money($after), ReportFormat::money(bcsub($after, $before, 2), signed: true)];
        };

        return [
            'type' => 'table',
            'header' => ['Componente', 'Antes (2026)', 'Depois ('.$c['year']['year'].')', 'Diferença'],
            'align' => ['left', 'right', 'right', 'right'],
            'bold_last' => true,
            'rows' => [
                $line('Custos diretos (C)', 'direct_costs'),
                $line('   dos quais materiais e insumos', 'materials'),
                $line('Custos indiretos e lucro ((K − 1) × C)', 'indirect_and_profit'),
                $line('ISS', 'iss'),
                $line('PIS/Cofins', 'pis_cofins'),
                $line('IBS/CBS (débito, com o redutor)', 'ibs_cbs'),
                $line('(−) Créditos (PIS/Cofins antes; IBS/CBS depois)', 'credits', true),
                $line('Carga tributária efetiva', 'burden'),
                $line('Preço', 'price'),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    private function scenarioTable(array $c): array
    {
        $rows = [];

        foreach (array_filter([$c['main'], $c['other']]) as $s) {
            $rows[] = $s['calculable']
                ? [$s['source_label'].' — '.$s['tax_parameter']['description'], ReportFormat::percent($s['tax_variation']['percent'], signed: true), ReportFormat::money($s['tax_variation']['amount'], signed: true), $s['tax_parameter']['normative_status_label']]
                : [$s['source_label'], 'não calculado', '—', '—'];
        }

        return ['type' => 'table', 'header' => ['Cenário', 'Variação', 'Valor', 'Status dos parâmetros'], 'align' => ['left', 'right', 'right', 'left'], 'rows' => $rows];
    }

    /** @param array<string, mixed> $c */
    private function companyName(array $c): string
    {
        return $c['contract']->supplier?->legal_name ?? $c['tenant']->legal_name;
    }

    /** @param array<string, mixed> $c */
    private function companyCnpj(array $c): string
    {
        return Cnpj::format($c['contract']->supplier?->cnpj ?? $c['tenant']->cnpj);
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private static function lettered(array $items): array
    {
        return array_map(fn (string $text, int $i) => chr(97 + $i).') '.$text, $items, array_keys($items));
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private static function numbered(array $items): array
    {
        return array_map(fn (string $text, int $i) => ($i + 1).'. '.$text, $items, array_keys($items));
    }

    /** Days for the decision on the request (config: equilibra.claims). */
    private static function decisionDays(): int
    {
        return (int) config('equilibra.claims.decision_days');
    }

    private static function decisionSource(): string
    {
        return (string) config('equilibra.claims.decision_source');
    }
}
