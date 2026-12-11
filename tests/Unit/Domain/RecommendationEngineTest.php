<?php

use App\Domain\Report\Data\Recommendation;
use App\Domain\Report\Data\RecommendationInput;
use App\Domain\Report\Data\ReportRules;
use App\Domain\Report\Data\ScenarioOutcome;
use App\Domain\Report\RecommendationEngine;
use App\Enums\RebalancingActor;
use App\Enums\RebalancingDirection;
use App\Enums\ReportCategory;
use App\Enums\TaxRegime;
use App\Enums\TaxScenario;

/*
| Deterministic recommendation rules (no AI): who acts, the three-line
| summary, the rite of LC 214/2025 and the documents to request.
*/

function engine(): RecommendationEngine
{
    return new RecommendationEngine(new ReportRules(
        priorityBalanceThreshold: '500000.00',
        instructionCost: '13910.40',
        prioritySource: 'Acórdão 3.290/2026-TCU-Plenário',
        reformStart: '2027-01-01',
        proposalCutoff: '2025-01-16',
        decisionDays: 90,
        laborAmendmentDeadline: '2027-10-16',
        laborAmendmentSource: 'EC 141/2026, art. 9º',
    ));
}

function scenarioOutcome(?RebalancingDirection $direction, string $percent, string $amount, TaxScenario $scenario = TaxScenario::Primary, ?string $breakEven = null, ?bool $applicable = true): ScenarioOutcome
{
    return new ScenarioOutcome($scenario, 2027, true, $applicable, $direction, $percent, $amount, $breakEven);
}

function notCalculable(TaxScenario $scenario = TaxScenario::Primary, array $codes = []): ScenarioOutcome
{
    return new ScenarioOutcome($scenario, 2027, false, blockingCodes: $codes);
}

/** @param array<string, mixed> $overrides */
function recommend(array $overrides = []): Recommendation
{
    $defaults = [
        'publicBodyName' => 'Prefeitura Municipal de Exemplo',
        'hasAnalysis' => true,
        'taxRegime' => TaxRegime::RealProfit,
        'principal' => scenarioOutcome(RebalancingDirection::OfficialReduction, '-3.5216', '-35216.36'),
        'alternative' => scenarioOutcome(RebalancingDirection::OfficialReduction, '-3.5904', '-35903.60', TaxScenario::Alternative),
        'baseValue' => '1000000.00',
        'baseValueSource' => 'valor global',
        'materialsShare' => '10.0000',
        'endsOn' => '2027-06-30',
    ];

    return engine()->recommend(new RecommendationInput(...array_merge($defaults, $overrides)));
}

describe('lucro real', function () {
    it('reduces de ofício (art. 375), with the impact of both scenarios and the rite', function () {
        $r = recommend();

        expect($r->category)->toBe(ReportCategory::Reduce)
            ->and($r->actor)->toBe(RebalancingActor::PublicBody)
            ->and($r->summary['who'])->toBe('Prefeitura Municipal de Exemplo deve reduzir o valor de ofício (LC 214/2025, art. 375), assegurada a manifestação da contratada.')
            ->and($r->summary['impact'])->toBe('Reforma tributária (2027, cenário Senado): −3,5216% (−R$ 35.216,36) sobre o valor global de R$ 1.000.000,00; cenário TCU: −3,5904% (−R$ 35.903,60).')
            ->and($r->summary['deadline'])->toStartWith('Instaurar a revisão para valer desde as competências de janeiro de 2027')
            ->and($r->rationale[0])->toStartWith('Lucro real (PIS/Cofins não cumulativo, 9,25%)')
            ->and($r->steps[1])->toContain('a LC 214 assegura a manifestação, mas não fixa o prazo')
            ->and(implode(' ', $r->steps))->toContain('art. 374, § 1º, a a d')->toContain('art. 377')
            ->and($r->documents)->toContain('EFD-Contribuições dos últimos 12 meses (créditos de PIS/Cofins) e ECF do último ano-calendário.')
            ->and($r->priority)->toBe(Recommendation::PRIORITY_HIGH);
    });
});

describe('lucro presumido and the break-even point', function () {
    it('below the break-even, the burden rises: the contractor requests (art. 376)', function () {
        $r = recommend([
            'taxRegime' => TaxRegime::PresumedProfit,
            'principal' => scenarioOutcome(RebalancingDirection::ContractorRequest, '1.7562', '17562.00', breakEven: '35.3005'),
            'alternative' => scenarioOutcome(RebalancingDirection::ContractorRequest, '1.6838', '16838.00', TaxScenario::Alternative, '32.7078'),
        ]);

        expect($r->category)->toBe(ReportCategory::AwaitRequest)
            ->and($r->actor)->toBe(RebalancingActor::Contractor)
            ->and($r->summary['who'])->toBe('A contratada pode pedir o reequilíbrio (LC 214/2025, art. 376); o órgão não concede de ofício.')
            ->and($r->summary['deadline'])->toBe('O pedido deve vir durante a vigência (até 30/06/2027) e antes de eventual prorrogação; decisão definitiva em até 90 dias do protocolo, prorrogáveis uma vez (art. 376, II e § 1º).')
            ->and($r->rationale[0])->toContain('com materiais em 10,00% dos custos diretos, abaixo do ponto de virada de 35,3%, o crédito não compensa a alíquota nova, e a carga sobe')
            ->and(implode(' ', $r->steps))
            ->toContain('Aguardar o pedido da contratada; não conceder o aumento de ofício.')
            ->toContain('instruído com o cálculo')
            ->toContain('prorrogáveis uma única vez por igual período')
            ->toContain('o prazo fica suspenso enquanto a contratada não atender')
            ->toContain('Ajuste provisório: a critério da Administração')
            ->toContain('§§ 4º e 5º')
            ->and($r->documents)->toContain('ECF do último ano-calendário (forma de tributação) e EFD-Contribuições do PIS/Cofins cumulativo.');
    });

    it('above the break-even, the burden falls: de ofício reduction (art. 375)', function () {
        $r = recommend([
            'taxRegime' => TaxRegime::PresumedProfit,
            'materialsShare' => '50.0000',
            'principal' => scenarioOutcome(RebalancingDirection::OfficialReduction, '-1.2000', '-12000.00', breakEven: '35.3005'),
            'alternative' => scenarioOutcome(RebalancingDirection::OfficialReduction, '-1.6000', '-16000.00', TaxScenario::Alternative, '32.7078'),
        ]);

        expect($r->category)->toBe(ReportCategory::Reduce)
            ->and($r->rationale[0])->toContain('com materiais em 50,00% dos custos diretos, acima do ponto de virada de 35,3%, o crédito supera a alíquota nova, e a carga cai');
    });

    it('between the two break-even points the scenarios diverge: follows Senado and says so', function () {
        $r = recommend([
            'taxRegime' => TaxRegime::PresumedProfit,
            'materialsShare' => '34.0000',
            'principal' => scenarioOutcome(RebalancingDirection::ContractorRequest, '0.1200', '1200.00', breakEven: '35.3005'),
            'alternative' => scenarioOutcome(RebalancingDirection::OfficialReduction, '-0.2000', '-2000.00', TaxScenario::Alternative, '32.7078'),
        ]);

        expect($r->category)->toBe(ReportCategory::AwaitRequest)
            ->and($r->notes)->toContain('Os cenários divergem: no cenário TCU o sentido seria "Redução de ofício" (−0,2000%). A recomendação segue o cenário Senado; confirme os parâmetros vigentes antes de decidir.');
    });

    it('within the neutral margin nobody acts', function () {
        $r = recommend(['principal' => scenarioOutcome(RebalancingDirection::Neutral, '0.0500', '500.00'), 'alternative' => null]);

        expect($r->category)->toBe(ReportCategory::NoEffect)
            ->and($r->actor)->toBe(RebalancingActor::Nobody)
            ->and($r->priority)->toBeNull();
    });
});

describe('MEI and Simples Nacional', function () {
    it('MEI: no effect (fixed DAS-MEI), request only if proven; flags labor contracts', function () {
        $r = recommend(['taxRegime' => TaxRegime::Mei, 'principal' => notCalculable(codes: ['simples_regime']), 'alternative' => notCalculable(TaxScenario::Alternative), 'hasLabor' => true, 'laborIncreasePercent' => '3.8095']);

        expect($r->category)->toBe(ReportCategory::NoEffect)
            ->and($r->actor)->toBe(RebalancingActor::Nobody)
            ->and($r->summary['who'])->toBe('Ninguém precisa agir pela reforma tributária: a contratada é MEI e recolhe valores fixos mensais.')
            ->and($r->summary['impact'])->toEndWith('Jornada 6x1 (etapa de 42h): +3,81% do preço no regime atual.')
            ->and($r->summary['deadline'])->toBe('Sem prazo para a reforma tributária. Jornada: aditivo de repactuação até 16/10/2027 (EC 141/2026, art. 9º).')
            ->and($r->rationale[0])->toContain('LC 123/2006, art. 18-A')->toContain('LC 214/2025, art. 41, § 2º')
            ->and($r->documents[0])->toStartWith('Certificado da Condição de Microempreendedor Individual')
            ->and($r->notes[0])->toContain('cessão ou locação de mão de obra')
            ->and($r->priority)->toBeNull();
    });

    it('Simples Nacional: missing data (DAS breakdown), never a plain rate swap', function () {
        $r = recommend(['taxRegime' => TaxRegime::SimplesNacional, 'principal' => notCalculable(codes: ['simples_regime']), 'alternative' => notCalculable(TaxScenario::Alternative)]);

        expect($r->category)->toBe(ReportCategory::MissingData)
            ->and($r->actor)->toBe(RebalancingActor::Undetermined)
            ->and($r->summary['impact'])->toBe('Sem cálculo: falta a parcela de PIS/Cofins e ISS dentro do DAS (o motor não presume).')
            ->and($r->rationale[1])->toContain('LC 214/2025, art. 41, § 3º')
            ->and($r->documents[0])->toStartWith('Extratos do PGDAS-D dos últimos 12 meses');
    });
});

describe('proposal after LC 214/2025', function () {
    it('is outside arts. 374–376: no effect, values only as a reference, Lei 14.133 art. 134', function () {
        $r = recommend([
            'principal' => scenarioOutcome(RebalancingDirection::OfficialReduction, '-3.5216', '-35216.36', applicable: false),
            'alternative' => scenarioOutcome(RebalancingDirection::OfficialReduction, '-3.5904', '-35903.60', TaxScenario::Alternative, applicable: false),
        ]);

        expect($r->category)->toBe(ReportCategory::NoEffect)
            ->and($r->actor)->toBe(RebalancingActor::Nobody)
            ->and($r->summary['who'])->toBe('Ninguém precisa agir pelos arts. 375/376: a proposta é posterior à LC 214/2025.')
            ->and($r->summary['impact'])->toStartWith('Referência, fora da LC 214: reforma tributária (2027, cenário Senado): −3,5216%')
            ->and($r->rationale[0])->toContain('depois de 16/01/2025')->toContain('art. 373, caput e § 1º')
            ->and($r->rationale[1])->toContain('Lei 14.133/2021, art. 134')
            ->and($r->priority)->toBeNull();
    });
});

describe('missing data', function () {
    it('lists what is missing and the documents that bring it', function () {
        $r = recommend([
            'principal' => notCalculable(),
            'alternative' => notCalculable(TaxScenario::Alternative),
            'missingFields' => ['materials_share', 'iss_rate'],
            'missingMessages' => ['Percentual dos custos diretos em materiais/insumos (materials_share).', 'Alíquota do ISS (iss_rate).'],
        ]);

        expect($r->category)->toBe(ReportCategory::MissingData)
            ->and($r->actor)->toBe(RebalancingActor::Undetermined)
            ->and($r->summary['who'])->toBe('Ainda não é possível dizer quem age: faltam 2 dados.')
            ->and($r->rationale)->toBe(['Falta: Percentual dos custos diretos em materiais/insumos (materials_share).', 'Falta: Alíquota do ISS (iss_rate).'])
            ->and($r->documents)->toHaveCount(2)
            ->and($r->documents[0])->toStartWith('Planilha de custos e formação de preços (ou composição do BDI) com a parcela de materiais');
    });

    it('regime not informed: the engine blocks and the report asks for the proof of regime', function () {
        $r = recommend([
            'taxRegime' => null,
            'principal' => notCalculable(codes: ['regime_missing']),
            'alternative' => notCalculable(TaxScenario::Alternative),
            'missingFields' => ['tax_regime'],
            'missingMessages' => ['Regime tributário da contratada não informado.'],
        ]);

        expect($r->category)->toBe(ReportCategory::MissingData)
            ->and($r->summary['who'])->toBe('Ainda não é possível dizer quem age: falta 1 dado.')
            ->and($r->documents[0])->toStartWith('Comprovante do regime tributário de 2026');
    });

    it('without any analysis', function () {
        $r = recommend(['hasAnalysis' => false, 'principal' => null, 'alternative' => null]);

        expect($r->category)->toBe(ReportCategory::MissingData)
            ->and($r->summary['who'])->toBe('Ainda não é possível dizer quem age: o contrato não tem análise.');
    });

    it('uses the alternative scenario when only it is calculable, and says so', function () {
        $r = recommend(['principal' => notCalculable()]);

        expect($r->category)->toBe(ReportCategory::Reduce)
            ->and($r->summary['impact'])->toStartWith('Reforma tributária (2027, cenário TCU): −3,5904%')
            ->and($r->notes[0])->toBe('O cenário Senado não pôde ser calculado; a recomendação segue o cenário TCU.');
    });
});

describe('priority by balance (Acórdão 3.290/2026)', function () {
    it('below R$ 500 mil with an impact smaller than the instruction cost: low priority, review still due', function () {
        $r = recommend([
            'baseValue' => '300000.00',
            'baseValueSource' => 'saldo a executar',
            'principal' => scenarioOutcome(RebalancingDirection::OfficialReduction, '-3.5216', '-10564.91'),
        ]);

        expect($r->category)->toBe(ReportCategory::Reduce)
            ->and($r->priority)->toBe(Recommendation::PRIORITY_LOW)
            ->and($r->priorityReason)->toBe('Prioridade baixa pelo critério de priorização do Acórdão 3.290/2026-TCU-Plenário: saldo a executar de R$ 300.000,00, abaixo de R$ 500.000,00. O impacto calculado (R$ 10.564,91) é menor que o custo estimado de instrução do processo pelo mesmo acórdão (R$ 13.910,40). A revisão de ofício continua devida (art. 375): a prioridade só ordena a fila; considere tratá-la em procedimento simplificado ou junto com outros contratos da mesma contratada.');
    });

    it('below R$ 500 mil with an impact larger than the cost, on a request', function () {
        $r = recommend([
            'taxRegime' => TaxRegime::PresumedProfit,
            'baseValue' => '450000.00',
            'principal' => scenarioOutcome(RebalancingDirection::ContractorRequest, '4.0000', '18000.00'),
        ]);

        expect($r->priority)->toBe(Recommendation::PRIORITY_LOW)
            ->and($r->priorityReason)->toContain('O impacto calculado (R$ 18.000,00) é maior que o custo')
            ->and($r->priorityReason)->toEndWith('deve ser decidido no prazo do art. 376, § 1º, qualquer que seja o saldo.');
    });

    it('from exactly R$ 500 mil the contract is a priority', function (string $base, string $priority) {
        expect(recommend(['baseValue' => $base])->priority)->toBe($priority);
    })->with([
        'R$ 499.999,99' => ['499999.99', Recommendation::PRIORITY_LOW],
        'R$ 500.000,00' => ['500000.00', Recommendation::PRIORITY_HIGH],
    ]);
});

describe('dates and labor', function () {
    it('a contract ending before 2027 has no effect (redo if extended)', function () {
        $r = recommend(['endsOn' => '2026-12-31']);

        expect($r->category)->toBe(ReportCategory::NoEffect)
            ->and($r->summary['who'])->toBe('Ninguém precisa agir: o contrato termina em 31/12/2026, antes do início da CBS (01/01/2027).')
            ->and($r->summary['impact'])->toBe('Sem efeito: não há saldo a executar a partir de 01/01/2027 (R$ 0,00). Se for prorrogado, a variação de referência é −3,5216% (2027, cenário Senado), a aplicar sobre o saldo da prorrogação.')
            ->and($r->steps[0])->toContain('antes de eventual prorrogação, art. 376, II');
    });

    it('labor adds the repactuação by amendment until 16/10/2027 and the CCT documents', function () {
        $r = recommend(['hasLabor' => true, 'laborIncreasePercent' => '3.5714']);

        expect($r->summary['impact'])->toEndWith('cenário TCU: −3,5904% (−R$ 35.903,60). Jornada 6x1 (etapa de 42h): +3,57% do preço no regime atual.')
            ->and($r->summary['deadline'])->toEndWith('Jornada: aditivo de repactuação até 16/10/2027 (EC 141/2026, art. 9º).')
            ->and($r->steps[count($r->steps) - 1])->toContain('Lei 14.133/2021, art. 135')->toContain('até 16/10/2027 (EC 141/2026, art. 9º)')
            ->and($r->documents)->toContain('Convenção coletiva vigente da categoria (jornada semanal e divisor mensal).');
    });

    it('reminds art. 374, § 2º, when the contract puts the taxes on the contractor', function () {
        expect(recommend(['taxRiskOnContractor' => true])->notes)
            ->toContain('O contrato atribui os tributos (ou o risco tributário) à contratada, mas isso não afasta o reequilíbrio da reforma (LC 214/2025, art. 374, § 2º).');
    });
});

describe('base and next steps', function () {
    it('a contract ended before the CBS has no effect even for an MEI or missing data', function () {
        expect(recommend(['endsOn' => '2026-06-30', 'taxRegime' => TaxRegime::Mei])->category)->toBe(ReportCategory::NoEffect)
            ->and(recommend(['endsOn' => '2026-06-30', 'principal' => notCalculable(TaxScenario::Primary), 'alternative' => null])->summary['impact'])
            ->toBe('Sem efeito: não há saldo a executar a partir de 01/01/2027 (R$ 0,00).');
    });

    it('carries the alert on how the base was estimated', function () {
        expect(recommend(['balanceAlert' => 'Saldo estimado pelo valor global.'])->notes)->toContain('Saldo estimado pelo valor global.');
    });

    it('lists the next steps of a reduction with dates', function () {
        $r = recommend(['endsOn' => '2027-12-31', 'parametersPending' => true]);

        expect($r->nextSteps)->toBe([
            ['action' => 'Requisitar à contratada os documentos listados na recomendação.', 'due' => '2026-12-31', 'when' => 'até 31/12/2026 (recomendado)', 'nature' => 'recomendado', 'nature_label' => 'Recomendado (não é prazo legal)'],
            ['action' => 'Instaurar o processo de revisão de ofício (LC 214/2025, art. 375), com este relatório e a memória de cálculo.', 'due' => '2026-12-31', 'when' => 'até 31/12/2026 (recomendado)', 'nature' => 'recomendado', 'nature_label' => 'Recomendado (não é prazo legal)'],
            ['action' => 'Notificar a contratada para se manifestar sobre a redução.', 'due' => null, 'when' => 'prazo fixado pelo órgão (a LC 214 não fixa)', 'nature' => 'sem_data', 'nature_label' => 'Sem data legal'],
            ['action' => 'Formalizar a redução por termo aditivo, alterando a remuneração do contrato.', 'due' => '2027-01-01', 'when' => 'efeitos desde 01/01/2027', 'nature' => 'legal', 'nature_label' => 'Data legal'],
            ['action' => 'Refazer a análise quando as alíquotas de referência forem publicadas em definitivo (os parâmetros usados ainda não estão vigentes).', 'due' => null, 'when' => 'na publicação', 'nature' => 'sem_data', 'nature_label' => 'Sem data legal'],
            ['action' => 'Concluir antes do fim da vigência ou de eventual prorrogação.', 'due' => '2027-12-31', 'when' => 'até 31/12/2027', 'nature' => 'contrato', 'nature_label' => 'Data do contrato'],
        ]);
    });

    it('lists the request steps with the 90 days and the labor stages in force', function () {
        $r = recommend([
            'principal' => scenarioOutcome(RebalancingDirection::ContractorRequest, '1.7562', '17562.45'),
            'alternative' => scenarioOutcome(RebalancingDirection::ContractorRequest, '1.6838', '16838.00', TaxScenario::Alternative),
            'endsOn' => '2027-06-30',
            'hasLabor' => true,
            'laborStages' => [['from' => '2026-12-16', 'hours' => '42'], ['from' => '2027-12-16', 'hours' => '40']],
        ]);
        $when = array_column($r->nextSteps, 'when');

        expect($when)->toContain('até 30/06/2027 e antes de eventual prorrogação', 'até 90 dias do protocolo, prorrogáveis uma vez', 'a partir de 16/12/2026', 'até 16/10/2027')
            // the 40h stage starts after the end of the term
            ->and($when)->not->toContain('a partir de 16/12/2027');
    });
});
