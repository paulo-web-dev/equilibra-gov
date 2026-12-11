<?php

namespace App\Domain\Report;

use App\Domain\Report\Data\Recommendation;
use App\Domain\Report\Data\RecommendationInput;
use App\Domain\Report\Data\ReportRules;
use App\Domain\Report\Data\ScenarioOutcome;
use App\Domain\Support\Dates;
use App\Domain\Support\Format;
use App\Domain\Workweek\EmployeeRequirement;
use App\Enums\RebalancingActor;
use App\Enums\RebalancingDirection;
use App\Enums\ReportCategory;
use App\Enums\TaxRegime;

/**
 * How to proceed with a contract, by deterministic rules (no AI): who acts,
 * the three-line summary, the rite of LC 214/2025 (arts. 373–377) and the
 * documents to request from the contractor.
 *
 * Order of the rules: no analysis → contract ending before the CBS → MEI →
 * Simples Nacional → no calculable scenario (missing data) → proposal after
 * LC 214/2025 → direction of the tax variation (principal scenario first).
 * The 6x1 part (repactuação) is added whenever the contract has labor; the
 * dated checklist of next steps closes every recommendation.
 */
final class RecommendationEngine
{
    private const LC = 'LC 214/2025';

    private const NATURE = [
        'legal' => 'Data legal',
        'contrato' => 'Data do contrato',
        'recomendado' => 'Recomendado (não é prazo legal)',
    ];

    public function __construct(private readonly ReportRules $rules) {}

    public function recommend(RecommendationInput $in): Recommendation
    {
        $recommendation = match (true) {
            ! $in->hasAnalysis => $this->withoutAnalysis(),
            $in->endsOn !== null && $in->endsOn < $this->rules->reformStart => $this->ended($in),
            $in->taxRegime === TaxRegime::Mei => $this->mei($in),
            $in->taxRegime === TaxRegime::SimplesNacional => $this->simples($in),
            $this->main($in) === null => $this->missingData($in),
            default => $this->calculated($in, $this->main($in)),
        };

        return $this->withChecklist($in, $this->withLabor($in, $this->withPriority($in, $recommendation)));
    }

    /** The scenario the decision follows: principal when calculable, else the alternative. */
    private function main(RecommendationInput $in): ?ScenarioOutcome
    {
        foreach ([$in->principal, $in->alternative] as $outcome) {
            if ($outcome !== null && $outcome->calculable) {
                return $outcome;
            }
        }

        return null;
    }

    private function withoutAnalysis(): Recommendation
    {
        return new Recommendation(
            category: ReportCategory::MissingData,
            actor: RebalancingActor::Undetermined,
            summary: [
                'who' => 'Ainda não é possível dizer quem age: o contrato não tem análise.',
                'impact' => 'Sem cálculo.',
                'deadline' => 'Conferir os dados do contrato e rodar a análise antes de janeiro de 2027.',
            ],
            rationale: ['O contrato ainda não foi conferido ou analisado; o relatório só sai da última análise.'],
            steps: ['Conferir os campos do contrato e marcá-lo como conferido (a análise roda em seguida).'],
            documents: [],
        );
    }

    private function ended(RecommendationInput $in): Recommendation
    {
        $main = $this->main($in);
        $start = $this->rules->reformStart;
        $reference = $main === null || $main->taxVariationPercent === null ? '' : sprintf(
            ' Se for prorrogado, a variação de referência é %s (%d, cenário %s), a aplicar sobre o saldo da prorrogação.',
            Format::signedPercent((string) $main->taxVariationPercent), $main->year, $main->scenario->sourceLabel(),
        );

        return new Recommendation(
            category: ReportCategory::NoEffect,
            actor: RebalancingActor::Nobody,
            summary: [
                'who' => sprintf('Ninguém precisa agir: o contrato termina em %s, antes do início da CBS (%s).', $this->br((string) $in->endsOn), $this->br($start)),
                'impact' => sprintf('Sem efeito: não há saldo a executar a partir de %s (R$ 0,00).', $this->br($start)).$reference,
                'deadline' => 'Sem prazo; se o contrato for prorrogado, refazer a análise antes da prorrogação.',
            ],
            rationale: [
                sprintf('Contrato encerrado antes da CBS: a vigência termina em %s, antes de %s, primeira competência com CBS e IBS. Todo o valor é executado no regime atual, e não há o que reequilibrar pelos arts. 374 a 376 da LC 214/2025.', $this->br((string) $in->endsOn), $this->br($start)),
            ],
            steps: ['Se houver prorrogação, refazer a análise antes de prorrogar e seguir o rito indicado por ela (a contratada só pode pedir o reequilíbrio antes de eventual prorrogação, art. 376, II).'],
            documents: [],
        );
    }

    private function mei(RecommendationInput $in): Recommendation
    {
        $notes = [];

        if ($in->hasLabor || $in->workweekGap !== null) {
            $notes[] = 'Contratada MEI em serviço com mão de obra: confira a regularidade da contratação — o MEI não pode prestar serviço por cessão ou locação de mão de obra, salvo nas atividades admitidas pela LC 123/2006, art. 18-B, e pela Resolução CGSN 140/2018.';
        }

        return new Recommendation(
            category: ReportCategory::NoEffect,
            actor: RebalancingActor::Nobody,
            summary: [
                'who' => 'Ninguém precisa agir pela reforma tributária: a contratada é MEI e recolhe valores fixos mensais.',
                'impact' => 'Sem cálculo pelo método da carga efetiva: o DAS-MEI não varia com o valor faturado no contrato.',
                'deadline' => 'Sem prazo para a reforma tributária.',
            ],
            rationale: [
                'A contratada é microempreendedor individual (MEI): recolhe os tributos em valores fixos mensais no DAS-MEI (LC 123/2006, art. 18-A), que não variam com o valor do contrato, e continua sujeita às regras desse regime (LC 214/2025, art. 41, § 2º).',
                'O método da carga tributária efetiva (Acórdão 3.290/2026, Apêndice B) não se aplica, e não há redução a fazer de ofício.',
                'Se a contratada alegar desequilíbrio, o pedido segue o art. 376 da LC 214/2025, instruído com o cálculo que o comprove (inciso IV).',
            ],
            steps: [
                'Registrar no processo que a contratada é MEI e que não há revisão de ofício (art. 375) a fazer.',
                'Se houver pedido da contratada, tratá-lo pelo rito do art. 376 da LC 214/2025, exigindo o cálculo do desequilíbrio.',
            ],
            documents: [
                'Certificado da Condição de Microempreendedor Individual (CCMEI) e comprovante de enquadramento no SIMEI vigentes.',
            ],
            notes: $notes,
        );
    }

    private function simples(RecommendationInput $in): Recommendation
    {
        return new Recommendation(
            category: ReportCategory::MissingData,
            actor: RebalancingActor::Undetermined,
            summary: [
                'who' => 'Ainda não é possível dizer quem age: a contratada é do Simples Nacional e falta a composição do DAS.',
                'impact' => 'Sem cálculo: falta a parcela de PIS/Cofins e ISS dentro do DAS (o motor não presume).',
                'deadline' => 'Pedir os documentos do Simples à contratada antes de janeiro de 2027.',
            ],
            rationale: [
                'A contratada é do Simples Nacional: os tributos estão no DAS, por anexo e faixa de receita bruta. Sem a parcela de PIS/Cofins e ISS embutida no preço, a carga efetiva antes e depois não pode ser medida, e o motor não troca uma alíquota pela outra.',
                'A partir de 2027 o optante pelo Simples pode recolher o IBS e a CBS pelo regime regular (LC 214/2025, art. 41, § 3º), o que muda a carga e os créditos dos clientes; a opção precisa ser conhecida.',
            ],
            steps: [
                'Pedir à contratada os documentos abaixo e registrar o anexo, a faixa e a opção (ou não) pelo regime regular do IBS/CBS.',
                'Com esses dados, refazer a análise; se a carga cair, revisar de ofício (art. 375); se subir, aguardar o pedido da contratada (art. 376).',
            ],
            documents: [
                'Extratos do PGDAS-D dos últimos 12 meses (anexo, faixa e receita bruta acumulada).',
                'Declaração sobre a opção pelo regime regular do IBS e da CBS a partir de 2027 (LC 214/2025, art. 41, § 3º).',
                'Planilha de custos e formação de preços da proposta, com a parcela de tributos.',
            ],
        );
    }

    private function missingData(RecommendationInput $in): Recommendation
    {
        $missing = $in->missingMessages === [] ? ['Os cenários não puderam ser calculados.'] : $in->missingMessages;

        return new Recommendation(
            category: ReportCategory::MissingData,
            actor: RebalancingActor::Undetermined,
            summary: [
                'who' => sprintf('Ainda não é possível dizer quem age: falta%s %d dado%s.', count($missing) > 1 ? 'm' : '', count($missing), count($missing) > 1 ? 's' : ''),
                'impact' => 'Sem cálculo: a carga efetiva não é estimada sem esses dados (o motor não troca uma alíquota pela outra).',
                'deadline' => 'Completar os dados antes de janeiro de 2027 e refazer a análise.',
            ],
            rationale: array_map(fn (string $m) => 'Falta: '.$m, $missing),
            steps: [
                'Obter os dados que faltam (documentos abaixo), corrigir o contrato e rodar uma nova análise.',
            ],
            documents: $this->documentsForMissing($in->missingFields),
        );
    }

    private function calculated(RecommendationInput $in, ScenarioOutcome $main): Recommendation
    {
        $rationale = $this->regimeRationale($in, $main);
        $notes = $this->scenarioNotes($in, $main);

        if ($in->balanceAlert !== null) {
            $notes[] = $in->balanceAlert;
        }

        if ($in->taxRiskOnContractor) {
            $notes[] = 'O contrato atribui os tributos (ou o risco tributário) à contratada, mas isso não afasta o reequilíbrio da reforma (LC 214/2025, art. 374, § 2º).';
        }

        if ($main->applicable === false) {
            return new Recommendation(
                category: ReportCategory::NoEffect,
                actor: RebalancingActor::Nobody,
                summary: [
                    'who' => 'Ninguém precisa agir pelos arts. 375/376: a proposta é posterior à LC 214/2025.',
                    'impact' => 'Referência, fora da LC 214: '.$this->impactLine($in, $main, capitalize: false),
                    'deadline' => 'Sem prazo da LC 214/2025; eventual revisão segue a lei de regência do contrato.',
                ],
                rationale: [
                    sprintf('A proposta foi apresentada depois de %s, data de publicação da LC 214/2025: o contrato está fora do Capítulo IV (art. 373, caput e § 1º), e os valores calculados são só referência.', $this->br($this->rules->proposalCutoff)),
                    'Eventual revisão segue a lei de regência (Lei 14.133/2021, art. 134), se a parte interessada demonstrar repercussão de tributo não prevista na proposta.',
                    ...$rationale,
                ],
                steps: [
                    'Registrar no processo que o contrato não está sujeito aos arts. 374 a 376 da LC 214/2025 (art. 373, § 1º).',
                    'Avaliar, pela lei de regência (Lei 14.133/2021, art. 134), se a variação de referência justifica revisão.',
                ],
                documents: [],
                notes: $notes,
            );
        }

        return match ($main->direction) {
            RebalancingDirection::OfficialReduction => $this->reduction($in, $main, $rationale, $notes),
            RebalancingDirection::ContractorRequest => $this->increase($in, $main, $rationale, $notes),
            default => new Recommendation(
                category: ReportCategory::NoEffect,
                actor: RebalancingActor::Nobody,
                summary: [
                    'who' => 'Ninguém precisa agir: a variação da carga está dentro da margem de neutralidade.',
                    'impact' => $this->impactLine($in, $main),
                    'deadline' => 'Sem prazo; refazer a análise se mudarem os parâmetros (alíquotas de referência ainda não vigentes) ou os dados do contrato.',
                ],
                rationale: [...$rationale, 'Variação dentro da margem de neutralidade: sem reequilíbrio tributário.'],
                steps: ['Registrar no processo a análise e o resultado neutro; acompanhar a publicação definitiva das alíquotas.'],
                documents: [],
                notes: $notes,
            ),
        };
    }

    /**
     * @param  list<string>  $rationale
     * @param  list<string>  $notes
     */
    private function reduction(RecommendationInput $in, ScenarioOutcome $main, array $rationale, array $notes): Recommendation
    {
        return new Recommendation(
            category: ReportCategory::Reduce,
            actor: RebalancingActor::PublicBody,
            summary: [
                'who' => sprintf('%s deve reduzir o valor de ofício (LC 214/2025, art. 375), assegurada a manifestação da contratada.', $in->publicBodyName),
                'impact' => $this->impactLine($in, $main),
                'deadline' => sprintf('Instaurar a revisão para valer desde as competências de %s (início da CBS); a LC 214 não fixa prazo para a revisão de ofício.', $this->monthYear($this->rules->reformStart)),
            ],
            rationale: [...$rationale, 'Redução da carga tributária efetiva: revisão de ofício pela Administração (LC 214/2025, art. 375).'],
            steps: [
                'Instaurar o processo de revisão de ofício (LC 214/2025, art. 375), juntando este relatório e a memória de cálculo.',
                'Notificar a contratada para se manifestar, com os documentos abaixo, em prazo fixado pelo órgão (a LC 214 assegura a manifestação, mas não fixa o prazo; aplica-se a lei de processo administrativo do ente).',
                'Refazer o cálculo com os dados da contratada: créditos nas aquisições, repasse do encargo, transição e benefícios fiscais (art. 374, § 1º, a a d).',
                'Decidir e formalizar a redução por termo aditivo, de preferência alterando a remuneração do contrato, a partir das competências de '.$this->monthYear($this->rules->reformStart).'.',
                'Refazer a análise a cada nova etapa da transição (2027 a 2033) ou quando as alíquotas de referência forem publicadas em definitivo.',
                'Nos pontos omissos, aplicar a legislação de regência do contrato (art. 377).',
            ],
            documents: $this->documents($in),
            notes: $notes,
        );
    }

    /**
     * @param  list<string>  $rationale
     * @param  list<string>  $notes
     */
    private function increase(RecommendationInput $in, ScenarioOutcome $main, array $rationale, array $notes): Recommendation
    {
        $until = $in->endsOn === null ? 'durante a vigência' : 'durante a vigência (até '.$this->br($in->endsOn).')';
        $days = $this->rules->decisionDays;

        return new Recommendation(
            category: ReportCategory::AwaitRequest,
            actor: RebalancingActor::Contractor,
            summary: [
                'who' => 'A contratada pode pedir o reequilíbrio (LC 214/2025, art. 376); o órgão não concede de ofício.',
                'impact' => $this->impactLine($in, $main),
                'deadline' => sprintf('O pedido deve vir %s e antes de eventual prorrogação; decisão definitiva em até %d dias do protocolo, prorrogáveis uma vez (art. 376, II e § 1º).', $until, $days),
            ],
            rationale: [...$rationale, 'Aumento da carga tributária efetiva: reequilíbrio mediante pedido da contratada (LC 214/2025, art. 376).'],
            steps: [
                'Aguardar o pedido da contratada; não conceder o aumento de ofício.',
                'O pedido deve ser feito '.$until.' e antes de eventual prorrogação (art. 376, II), e pode abranger cada alteração tributária ou todo o período de transição (inciso I).',
                'Exigir que o pedido venha instruído com o cálculo e os elementos que comprovem o desequilíbrio (inciso IV) e conferi-lo com este relatório; o ente pode regulamentar a forma do pedido e a metodologia (§ 3º).',
                'Tramitar o pedido em procedimento específico e exclusivo, com prioridade (caput e inciso III).',
                sprintf('Decidir em definitivo em até %d dias do protocolo, prorrogáveis uma única vez por igual período se for necessária instrução complementar; o prazo fica suspenso enquanto a contratada não atender às requisições (§ 1º).', $days),
                'Ajuste provisório: a critério da Administração e nos termos da regulamentação, se a contratada demonstrar relevante impacto financeiro; a decisão definitiva revê o valor e fixa a cobrança ou devolução das diferenças (§§ 4º e 5º).',
                'Implementar de preferência por alteração da remuneração do contrato; outras formas só com a concordância da contratada (§ 2º).',
            ],
            documents: $this->documents($in),
            notes: $notes,
        );
    }

    /** @return list<string> */
    private function regimeRationale(RecommendationInput $in, ScenarioOutcome $main): array
    {
        return match ($in->taxRegime) {
            TaxRegime::PresumedProfit => [$this->presumedRationale($in, $main)],
            TaxRegime::RealProfit => ['Lucro real (PIS/Cofins não cumulativo, 9,25%): já toma créditos de PIS/Cofins e passa a tomar créditos de IBS/CBS nas aquisições; nas compras governamentais, a alíquota cai pelo redutor.'],
            default => [],
        };
    }

    private function presumedRationale(RecommendationInput $in, ScenarioOutcome $main): string
    {
        $text = 'Lucro presumido (PIS/Cofins cumulativo, 3,65%, sem créditos hoje): no regime novo, os materiais e insumos passam a gerar crédito de IBS/CBS';

        if ($in->materialsShare === null || $main->materialsBreakEven === null) {
            return $text.'.';
        }

        $below = Format::percent($in->materialsShare, 2);
        $breakEven = Format::percent($main->materialsBreakEven, 1);

        return $text.(bccomp($in->materialsShare, $main->materialsBreakEven, 4) < 0
            ? sprintf('; com materiais em %s dos custos diretos, abaixo do ponto de virada de %s, o crédito não compensa a alíquota nova, e a carga sobe.', $below, $breakEven)
            : sprintf('; com materiais em %s dos custos diretos, acima do ponto de virada de %s, o crédito supera a alíquota nova, e a carga cai.', $below, $breakEven));
    }

    /** @return list<string> */
    private function scenarioNotes(RecommendationInput $in, ScenarioOutcome $main): array
    {
        $other = $main === $in->principal ? $in->alternative : $in->principal;
        $notes = [];

        if ($main !== $in->principal) {
            $notes[] = sprintf('O cenário %s não pôde ser calculado; a recomendação segue o cenário %s.', $in->principal?->scenario->sourceLabel() ?? 'principal', $main->scenario->sourceLabel());
        }

        if ($other !== null && $other->calculable && $other->direction !== $main->direction && $other->direction !== null) {
            $notes[] = sprintf(
                'Os cenários divergem: no cenário %s o sentido seria "%s" (%s). A recomendação segue o cenário %s; confirme os parâmetros vigentes antes de decidir.',
                $other->scenario->sourceLabel(),
                $other->direction->label(),
                Format::signedPercent((string) $other->taxVariationPercent),
                $main->scenario->sourceLabel(),
            );
        }

        return $notes;
    }

    private function impactLine(RecommendationInput $in, ScenarioOutcome $main, bool $capitalize = true): string
    {
        $line = sprintf(
            'reforma tributária (%d, cenário %s): %s (%s) sobre o %s de %s',
            $main->year,
            $main->scenario->sourceLabel(),
            Format::signedPercent((string) $main->taxVariationPercent),
            $this->signedMoney((string) $main->taxVariationAmount),
            $in->baseValueSource,
            Format::money((string) $in->baseValue),
        );

        $other = $main === $in->principal ? $in->alternative : $in->principal;

        if ($other !== null && $other->calculable) {
            $line .= sprintf('; cenário %s: %s (%s)', $other->scenario->sourceLabel(), Format::signedPercent((string) $other->taxVariationPercent), $this->signedMoney((string) $other->taxVariationAmount));
        }

        return ($capitalize ? ucfirst($line) : $line).'.';
    }

    private function withPriority(RecommendationInput $in, Recommendation $r): Recommendation
    {
        if ($in->baseValue === null || ! in_array($r->category, [ReportCategory::Reduce, ReportCategory::AwaitRequest], true)) {
            return $r;
        }

        $threshold = $this->rules->priorityBalanceThreshold;
        $cost = $this->rules->instructionCost;

        if (bccomp($in->baseValue, $threshold, 2) >= 0) {
            return $this->replace($r, priority: Recommendation::PRIORITY_HIGH, reason: sprintf(
                'Contrato prioritário pelo critério de priorização do %s: %s de %s, a partir de %s.',
                $this->rules->prioritySource, $in->baseValueSource, Format::money($in->baseValue), Format::money($threshold),
            ));
        }

        $impact = $this->main($in)?->taxVariationAmount;
        $comparison = $impact === null ? '' : sprintf(
            ' O impacto calculado (%s) é %s que o custo estimado de instrução do processo pelo mesmo acórdão (%s).',
            Format::money(ltrim($impact, '-')),
            bccomp(ltrim($impact, '-'), $cost, 2) < 0 ? 'menor' : 'maior',
            Format::money($cost),
        );
        $duty = $r->category === ReportCategory::Reduce
            ? ' A revisão de ofício continua devida (art. 375): a prioridade só ordena a fila; considere tratá-la em procedimento simplificado ou junto com outros contratos da mesma contratada.'
            : ' Se a contratada pedir, o pedido deve ser decidido no prazo do art. 376, § 1º, qualquer que seja o saldo.';

        return $this->replace($r, priority: Recommendation::PRIORITY_LOW, reason: sprintf(
            'Prioridade baixa pelo critério de priorização do %s: %s de %s, abaixo de %s.',
            $this->rules->prioritySource, $in->baseValueSource, Format::money($in->baseValue), Format::money($threshold),
        ).$comparison.$duty);
    }

    private function withLabor(RecommendationInput $in, Recommendation $r): Recommendation
    {
        if (! $in->hasLabor) {
            return $in->workweekGap === null ? $r : $this->withoutEmployee($in, $r);
        }

        $deadline = $this->br($this->rules->laborAmendmentDeadline);
        // Only the stages in force during the term (the 40h one may start after its end).
        $hours = array_map(fn (array $s) => $s['hours'].'h', $in->laborStages);
        $stages = count($hours) > 1
            ? sprintf('uma vez para a etapa de %s e outra para a de %s', $hours[0], $hours[1])
            : sprintf('para a etapa de %s', $hours[0] ?? '42h');
        $source = $this->rules->laborAmendmentSource;
        $summary = $r->summary;
        $percent = $in->laborIncreasePercent === null ? null : Format::signedPercent($in->laborIncreasePercent, 2);

        if ($percent !== null) {
            $summary['impact'] = rtrim($summary['impact'], '.').sprintf('. Jornada 6x1 (etapa de 42h): %s do preço no regime atual.', $percent);
        }

        $summary['deadline'] = rtrim($summary['deadline'], '.').sprintf('. Jornada: aditivo de repactuação até %s (%s).', $deadline, $source);

        return new Recommendation(
            category: $r->category,
            actor: $r->actor,
            summary: $summary,
            rationale: $r->rationale,
            steps: [
                ...$r->steps,
                sprintf('Jornada (fim da escala 6x1): o aumento de mão de obra para manter a cobertura dos postos não entra nos arts. 375/376; segue a repactuação (Lei 14.133/2021, art. 135), com planilha pela nova jornada, formalizada por termo aditivo até %s (%s), %s.', $deadline, $source, $stages),
            ],
            documents: [
                ...$r->documents,
                'Convenção coletiva vigente da categoria (jornada semanal e divisor mensal).',
                sprintf('Planilha de custos e formação de preços da mão de obra com a nova jornada (%s), mantida a cobertura dos postos.', implode(' e ', $hours)),
            ],
            priority: $r->priority,
            priorityReason: $r->priorityReason,
            notes: [...$r->notes, ...$in->workweekWarnings],
        );
    }

    /**
     * MEI or Simples Nacional with labor but no employee informed: the workweek
     * is left out, and the information is asked for.
     */
    private function withoutEmployee(RecommendationInput $in, Recommendation $r): Recommendation
    {
        $summary = $r->summary;
        $summary['impact'] = rtrim($summary['impact'], '.').'. Jornada 6x1: não se aplica sem empregado.';

        return new Recommendation(
            category: $r->category,
            actor: $r->actor,
            summary: $summary,
            rationale: $r->rationale,
            steps: [
                ...$r->steps,
                'Jornada (fim da escala 6x1): '.$in->workweekGap.' Confirmar com a contratada se há empregado na execução; havendo, informar no contrato e refazer a análise para calcular a repactuação (Lei 14.133/2021, art. 135).',
            ],
            documents: array_values(array_unique([...$r->documents, EmployeeRequirement::DOCUMENT])),
            priority: $r->priority,
            priorityReason: $r->priorityReason,
            notes: $r->notes,
        );
    }

    /**
     * Next steps as a checklist with dates: legal dates (start of the CBS,
     * end of the term, workweek stages and amendment deadline) or the rule
     * that sets the date when the law fixes none.
     */
    private function withChecklist(RecommendationInput $in, Recommendation $r): Recommendation
    {
        $start = $this->rules->reformStart;
        $eve = Dates::parse($start)?->subDay()->format('Y-m-d') ?? $start;
        // nature: legal (date set by law), contrato (term of the contract), recomendado
        // (suggested by the report, not a legal deadline), sem_data (the law sets no date).
        $item = fn (string $action, ?string $due, string $when, string $nature = 'legal') => [
            'action' => $action,
            'due' => $due,
            'when' => $when,
            'nature' => $due === null ? 'sem_data' : $nature,
            'nature_label' => $due === null ? 'Sem data legal' : self::NATURE[$nature],
        ];
        $recommended = 'até '.$this->br($eve).' (recomendado)';
        $beforeEnd = $in->endsOn === null ? null : $item('Concluir antes do fim da vigência ou de eventual prorrogação.', $in->endsOn, 'até '.$this->br($in->endsOn), 'contrato');
        // MEI is not calculated by the effective-burden method: new rates change nothing.
        $pending = $in->parametersPending && $in->taxRegime !== TaxRegime::Mei
            ? $item('Refazer a análise quando as alíquotas de referência forem publicadas em definitivo (os parâmetros usados ainda não estão vigentes).', null, 'na publicação')
            : null;

        $steps = match ($r->category) {
            ReportCategory::Reduce => [
                $item('Requisitar à contratada os documentos listados na recomendação.', $eve, $recommended, 'recomendado'),
                $item('Instaurar o processo de revisão de ofício (LC 214/2025, art. 375), com este relatório e a memória de cálculo.', $eve, $recommended, 'recomendado'),
                $item('Notificar a contratada para se manifestar sobre a redução.', null, 'prazo fixado pelo órgão (a LC 214 não fixa)'),
                $item('Formalizar a redução por termo aditivo, alterando a remuneração do contrato.', $start, 'efeitos desde '.$this->br($start)),
                $pending,
                $beforeEnd,
            ],
            ReportCategory::AwaitRequest => [
                $item('Registrar no processo que o aumento só é concedido mediante pedido da contratada (art. 376).', null, 'ao juntar este relatório'),
                $item('Receber o pedido instruído com o cálculo do desequilíbrio (art. 376, IV) e conferi-lo com este relatório.', $in->endsOn, $in->endsOn === null ? 'durante a vigência e antes de eventual prorrogação' : 'até '.$this->br($in->endsOn).' e antes de eventual prorrogação'),
                $item('Avaliar o ajuste provisório, se a contratada demonstrar relevante impacto financeiro (§ 4º).', null, 'durante a análise do pedido'),
                $item('Decidir o pedido em definitivo (§ 1º).', null, sprintf('até %d dias do protocolo, prorrogáveis uma vez', $this->rules->decisionDays)),
                $pending,
            ],
            ReportCategory::MissingData => [
                $item('Obter os dados que faltam (documentos listados na recomendação) e corrigir o contrato.', $eve, $recommended, 'recomendado'),
                $item('Refazer a análise com os dados completos.', $eve, $recommended, 'recomendado'),
            ],
            default => [
                $item('Registrar no processo a análise e o motivo de não haver reequilíbrio.', null, 'ao juntar este relatório'),
                $in->endsOn !== null && $in->endsOn < $start
                    ? $item('Se o contrato for prorrogado, refazer a análise.', $in->endsOn, 'antes da prorrogação ('.$this->br($in->endsOn).')', 'contrato')
                    : $pending,
            ],
        };

        if ($in->hasLabor) {
            $labor = [];

            foreach ($in->laborStages as $stage) {
                if ($in->endsOn === null || $in->endsOn >= $stage['from']) {
                    $labor[] = $item(sprintf('Jornada de %sh em vigor: receber da contratada a planilha com a nova jornada, mantida a cobertura dos postos.', $stage['hours']), $stage['from'], 'a partir de '.$this->br($stage['from']));
                }
            }

            $deadline = $this->rules->laborAmendmentDeadline;
            $labor[] = $item(sprintf('Formalizar o termo aditivo de repactuação da jornada (Lei 14.133/2021, art. 135; %s).', $this->rules->laborAmendmentSource), $deadline, 'até '.$this->br($deadline));
            // Chronological: 42h stage, amendment deadline, 40h stage.
            usort($labor, fn (array $x, array $y) => strcmp((string) $x['due'], (string) $y['due']));
            $steps = [...$steps, ...$labor];
        } elseif ($in->workweekGap !== null) {
            $steps[] = $item('Obter da contratada a comprovação de empregado na execução (eSocial ou CAGED); havendo empregado, refazer a análise para calcular a jornada.', null, 'antes das etapas da jornada (EC 141/2026)');
        }

        return new Recommendation($r->category, $r->actor, $r->summary, $r->rationale, $r->steps, $r->documents, $r->priority, $r->priorityReason, $r->notes, array_values(array_filter($steps)));
    }

    /** @return list<string> */
    private function documents(RecommendationInput $in): array
    {
        $documents = [
            'Memória de cálculo da carga tributária efetiva antes (2026) e depois (2027 em diante), com os créditos considerados (art. 376, IV; na revisão de ofício, como subsídio da manifestação).',
            'Planilha de custos e formação de preços e composição do BDI atualizadas.',
            'Notas fiscais de aquisição dos materiais e insumos usados no contrato, com o ICMS destacado.',
            'Declaração de benefícios ou incentivos fiscais ligados a ICMS, ISS, PIS e Cofins (art. 374, § 1º, d).',
        ];

        $documents = [...$documents, ...match ($in->taxRegime) {
            TaxRegime::PresumedProfit => ['ECF do último ano-calendário (forma de tributação) e EFD-Contribuições do PIS/Cofins cumulativo.'],
            TaxRegime::RealProfit => [
                'EFD-Contribuições dos últimos 12 meses (créditos de PIS/Cofins) e ECF do último ano-calendário.',
                'Posição do estoque de materiais em 31/12/2026, se houver (créditos de transição).',
            ],
            default => [],
        }];

        return [...$documents, ...$this->documentsForMissing($in->missingFields)];
    }

    /**
     * @param  list<string>  $fields
     * @return list<string>
     */
    private function documentsForMissing(array $fields): array
    {
        $map = [
            'tax_regime' => 'Comprovante do regime tributário de 2026 (ECF ou termo de opção; Simples Nacional: extratos do PGDAS-D).',
            'materials_share' => 'Planilha de custos e formação de preços (ou composição do BDI) com a parcela de materiais e insumos.',
            'iss_rate' => 'Alíquota do ISS do serviço no município da prestação (notas fiscais de serviço ou legislação municipal).',
            'proposal_date' => 'Proposta comercial com a data de apresentação (define se o contrato está na LC 214/2025, art. 373, § 1º).',
            'labor_share' => 'Planilha de custos com a parcela de mão de obra no preço.',
            'cct_weekly_hours' => 'Convenção coletiva vigente da categoria (jornada semanal e divisor mensal).',
            'has_employee' => EmployeeRequirement::DOCUMENT,
        ];

        return array_values(array_map(fn (string $f) => $map[$f], array_filter($fields, fn (string $f) => isset($map[$f]))));
    }

    private function replace(Recommendation $r, string $priority, string $reason): Recommendation
    {
        return new Recommendation($r->category, $r->actor, $r->summary, $r->rationale, $r->steps, $r->documents, $priority, $reason, $r->notes, $r->nextSteps);
    }

    private function signedMoney(string $amount): string
    {
        $formatted = Format::money($amount);

        return str_starts_with($formatted, '−') || bccomp($amount, '0', 2) === 0 ? $formatted : '+'.$formatted;
    }

    private function br(string $date): string
    {
        return Dates::parse($date)?->format('d/m/Y') ?? $date;
    }

    private function monthYear(string $date): string
    {
        $months = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        $parsed = Dates::parse($date);

        return $parsed === null ? $date : $months[(int) $parsed->format('n')].' de '.$parsed->format('Y');
    }
}
