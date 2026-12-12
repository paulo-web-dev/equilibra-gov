<?php

namespace App\Domain\Claims;

use App\Domain\Claims\Data\Deadline;
use App\Domain\Claims\Data\DeadlineInput;
use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;
use DateTimeImmutable;

/**
 * Deadlines of a company's filing, by kind and status (pure, deterministic):
 *
 * Request (art. 376 da LC 214/2025)
 * - to file: during the contract's term and before any extension (II); for
 *   labor, in time for the amendment of the workweek (EC 141/2026, art. 9º);
 * - filed / under review: decision within N days of the protocol (§ 1º; 90 by
 *   default), extendable once and suspended while the company does not answer;
 * Reply to a reduction (art. 375): the law sets no term — the one in the
 * public body's notice; effects from the start of the CBS.
 * Denied: reconsideration or appeal in N working days from the notice
 * (Lei 14.133/2021, art. 165; 3 by default), estimated from the decision date
 * (weekends skipped; holidays are not known here).
 * The decision and the appeal are estimates (nature "estimado"): days,
 * sources and the label come from config/equilibra.php (claims).
 */
final class ClaimDeadlines
{
    public function __construct(
        private readonly string $reformStart,
        private readonly int $decisionDays,
        private readonly string $laborAmendmentDeadline,
        private readonly string $laborAmendmentSource,
        private readonly string $decisionSource = 'LC 214/2025, art. 376, § 1º',
        private readonly int $appealWorkingDays = 3,
        private readonly string $appealSource = 'Lei 14.133/2021, art. 165',
        private readonly string $estimateLabel = 'estimado, confira no contrato e na lei',
    ) {}

    /** @return list<Deadline> */
    public function for(DeadlineInput $in): array
    {
        $items = match (true) {
            $in->status === ClaimStatus::Denied => [$this->reconsideration($in)],
            $in->status === ClaimStatus::Granted => [new Deadline(
                'amendment',
                $in->kind === ClaimKind::Request
                    ? 'Acompanhar o termo aditivo ou o apostilamento com o novo valor e faturar pelo preço reequilibrado'
                    : 'Acompanhar o termo aditivo com o valor revisto',
                'Lei 14.133/2021, arts. 124 e 136',
                'sem_data',
            )],
            $in->kind === ClaimKind::Request => $this->request($in),
            default => $this->defense($in),
        };

        if ($in->laborRepactuation && ! $in->status->isDecided()) {
            $items[] = $this->dated(
                'labor_amendment',
                'Pedir a repactuação da jornada (6x1) a tempo do termo aditivo',
                $this->laborAmendmentSource.' (aditivo até '.self::br($this->laborAmendmentDeadline).')',
                'legal',
                $this->laborAmendmentDeadline,
                $in->today,
            );
        }

        usort($items, fn (Deadline $a, Deadline $b) => [$a->due === null, $a->due] <=> [$b->due === null, $b->due]);

        return $items;
    }

    /** @return list<Deadline> */
    private function request(DeadlineInput $in): array
    {
        if ($in->status === ClaimStatus::ToFile) {
            return [$in->contractEndsOn === null
                ? new Deadline('file_during_term', 'Protocolar o pedido durante a vigência do contrato e antes de eventual prorrogação', 'LC 214/2025, art. 376, II (fim da vigência não informado)', 'sem_data')
                : $this->dated('file_during_term', 'Protocolar o pedido durante a vigência do contrato e antes de eventual prorrogação', 'LC 214/2025, art. 376, II (fim da vigência do contrato)', 'contrato', $in->contractEndsOn, $in->today)];
        }

        if ($in->filedOn === null) {
            return [];
        }

        return [$this->dated(
            'decision',
            'Decisão do órgão em até '.$this->decisionDays.' dias do protocolo (prorrogável uma vez; suspensa enquanto a empresa não atender a pedido de complementação)',
            $this->decisionSource.' ('.$this->estimateLabel.')',
            'estimado',
            self::addDays($in->filedOn, $this->decisionDays),
            $in->today,
        )];
    }

    /** @return list<Deadline> */
    private function defense(DeadlineInput $in): array
    {
        if ($in->status !== ClaimStatus::ToFile) {
            return [new Deadline('decision_follow', 'Acompanhar a decisão do órgão sobre a manifestação', 'LC 214/2025, art. 375 (a lei não fixa prazo para a decisão)', 'sem_data')];
        }

        $items = [$in->responseDueOn === null
            ? new Deadline('response', 'Apresentar a manifestação no prazo da notificação do órgão', 'LC 214/2025, art. 375: a lei não fixa prazo; vale o da notificação (informe a data ao recebê-la)', 'sem_data')
            : $this->dated('response', 'Apresentar a manifestação no prazo da notificação do órgão', 'Prazo fixado pelo órgão na notificação (LC 214/2025, art. 375)', 'orgao', $in->responseDueOn, $in->today)];

        if ($in->today < $this->reformStart) {
            $items[] = $this->dated('reduction_effects', 'Início dos efeitos da redução (competências a partir da CBS): reúna as provas antes', 'LC 214/2025, art. 375', 'legal', $this->reformStart, $in->today);
        }

        return $items;
    }

    private function reconsideration(DeadlineInput $in): Deadline
    {
        $rule = sprintf(
            '%s: %d %s da intimação, contados da data da decisão, sem feriados (%s); confira com o jurídico o cabimento de recurso ou de pedido de reconsideração',
            $this->appealSource,
            $this->appealWorkingDays,
            $this->appealWorkingDays === 1 ? 'dia útil' : 'dias úteis',
            $this->estimateLabel,
        );

        return $in->decidedOn === null
            ? new Deadline('reconsideration', 'Recorrer ou pedir reconsideração da decisão', $rule, 'sem_data')
            : $this->dated('reconsideration', 'Recorrer ou pedir reconsideração da decisão', $rule, 'estimado', self::addWorkingDays($in->decidedOn, $this->appealWorkingDays), $in->today);
    }

    private function dated(string $key, string $label, string $rule, string $nature, string $due, string $today): Deadline
    {
        $days = (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable($due))->format('%r%a');

        return new Deadline($key, $label, $rule, $nature, $due, $days, match (true) {
            $days < 0 => Deadline::OVERDUE,
            $days <= 7 => Deadline::URGENT,
            $days <= 30 => Deadline::SOON,
            default => Deadline::LATER,
        });
    }

    private static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify("+{$days} days")->format('Y-m-d');
    }

    private static function addWorkingDays(string $date, int $days): string
    {
        $day = new DateTimeImmutable($date);

        while ($days > 0) {
            $day = $day->modify('+1 day');

            if ((int) $day->format('N') < 6) {
                $days--;
            }
        }

        return $day->format('Y-m-d');
    }

    private static function br(string $date): string
    {
        return (new DateTimeImmutable($date))->format('d/m/Y');
    }
}
