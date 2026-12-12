<?php

use App\Domain\Claims\ClaimDeadlines;
use App\Domain\Claims\Data\Deadline;
use App\Domain\Claims\Data\DeadlineInput;
use App\Domain\Support\Decimal;
use App\Enums\ClaimKind;
use App\Enums\ClaimStatus;
use App\Enums\ReportCategory;
use App\Enums\TaxRegime;
use App\Enums\TenantType;
use App\Support\DocxWriter;
use Tests\Support\RebalancingFixtures as F;

/*
| Business module, pure parts: deadlines of the request and of the reply,
| the DOCX writer, the cost sheet before × after of the engine and the
| verdict seen from the contractor.
*/

function deadlines(): ClaimDeadlines
{
    return new ClaimDeadlines('2027-01-01', 90, '2027-10-16', 'EC 141/2026, art. 9º');
}

/** @return array<string, Deadline> */
function deadlinesFor(DeadlineInput $in): array
{
    $items = deadlines()->for($in);

    return array_combine(array_map(fn (Deadline $d) => $d->key, $items), $items);
}

describe('deadlines of the request (art. 376)', function () {
    it('asks to file during the term, until its end (II)', function () {
        $d = deadlinesFor(new DeadlineInput(ClaimKind::Request, ClaimStatus::ToFile, '2026-12-12', contractEndsOn: '2027-08-31'));

        expect($d['file_during_term']->due)->toBe('2027-08-31')
            ->and($d['file_during_term']->nature)->toBe('contrato')
            ->and($d['file_during_term']->level)->toBe(Deadline::LATER)
            ->and($d['file_during_term']->daysLeft)->toBe(262);
    });

    it('has no date when the end of the term is unknown', function () {
        $d = deadlinesFor(new DeadlineInput(ClaimKind::Request, ClaimStatus::ToFile, '2026-12-12'));

        expect($d['file_during_term']->due)->toBeNull()->and($d['file_during_term']->level)->toBe(Deadline::UNDATED)
            ->and($d['file_during_term']->isPressing())->toBeFalse();
    });

    it('counts 90 days from the filing for the decision (§ 1º), also under review', function (ClaimStatus $status) {
        $d = deadlinesFor(new DeadlineInput(ClaimKind::Request, $status, '2026-12-12', '2027-08-31', filedOn: '2026-12-01'));

        expect($d['decision']->due)->toBe('2027-03-01')
            ->and($d['decision']->nature)->toBe('estimado')
            ->and($d['decision']->rule)->toBe('LC 214/2025, art. 376, § 1º (estimado, confira no contrato e na lei)');
    })->with([ClaimStatus::Filed, ClaimStatus::UnderReview]);

    it('takes the days, the sources and the label from the configuration', function () {
        $custom = new ClaimDeadlines('2027-01-01', 60, '2027-10-16', 'EC 141/2026, art. 9º',
            decisionSource: 'Cláusula 12ª do contrato', appealWorkingDays: 5, appealSource: 'Decreto municipal 1/2026', estimateLabel: 'estimativa');

        $filed = $custom->for(new DeadlineInput(ClaimKind::Request, ClaimStatus::Filed, '2026-12-12', filedOn: '2026-12-01'))[0];
        expect($filed->due)->toBe('2027-01-30')->and($filed->label)->toContain('60 dias')->and($filed->rule)->toBe('Cláusula 12ª do contrato (estimativa)');

        // Thursday 10/12/2026 + 5 working days = Thursday 17/12/2026.
        $denied = $custom->for(new DeadlineInput(ClaimKind::Request, ClaimStatus::Denied, '2026-12-12', filedOn: '2026-12-01', decidedOn: '2026-12-10'))[0];
        expect($denied->due)->toBe('2026-12-17')->and($denied->rule)->toStartWith('Decreto municipal 1/2026: 5 dias úteis')->toContain('(estimativa)');
    });

    it('grades the level by the days left (overdue, urgent ≤ 7, soon ≤ 30, later)', function (string $today, string $level, int $days) {
        $d = deadlinesFor(new DeadlineInput(ClaimKind::Request, ClaimStatus::ToFile, $today, contractEndsOn: '2027-01-31'));

        expect($d['file_during_term']->level)->toBe($level)->and($d['file_during_term']->daysLeft)->toBe($days);
    })->with([
        ['2027-02-01', Deadline::OVERDUE, -1],
        ['2027-01-31', Deadline::URGENT, 0],
        ['2027-01-24', Deadline::URGENT, 7],
        ['2027-01-23', Deadline::SOON, 8],
        ['2027-01-01', Deadline::SOON, 30],
        ['2026-12-31', Deadline::LATER, 31],
    ]);

    it('adds the workweek amendment (EC 141/2026, art. 9º) until decided, in date order', function () {
        $items = deadlines()->for(new DeadlineInput(ClaimKind::Request, ClaimStatus::ToFile, '2026-12-12', '2027-12-31', laborRepactuation: true));

        expect(array_map(fn ($d) => [$d->key, $d->due], $items))->toBe([
            ['labor_amendment', '2027-10-16'],
            ['file_during_term', '2027-12-31'],
        ]);

        $granted = deadlinesFor(new DeadlineInput(ClaimKind::Request, ClaimStatus::Granted, '2026-12-12', '2027-12-31', '2026-12-01', decidedOn: '2026-12-10', laborRepactuation: true));
        expect(array_keys($granted))->toBe(['amendment']);
    });

    it('estimates 3 working days to appeal a denial (Lei 14.133/2021, art. 165), skipping the weekend', function () {
        // Decided on Thursday 10/12/2026 → Fri 11, Mon 14, Tue 15.
        $d = deadlinesFor(new DeadlineInput(ClaimKind::Request, ClaimStatus::Denied, '2026-12-12', filedOn: '2026-12-01', decidedOn: '2026-12-10'));

        expect($d['reconsideration']->due)->toBe('2026-12-15')->and($d['reconsideration']->nature)->toBe('estimado')->and($d['reconsideration']->level)->toBe(Deadline::URGENT)
            ->and($d['reconsideration']->rule)->toStartWith('Lei 14.133/2021, art. 165: 3 dias úteis')->toContain('(estimado, confira no contrato e na lei)');
    });
});

describe('deadlines of the reply (art. 375)', function () {
    it('uses the deadline of the notice and reminds the start of the effects', function () {
        $d = deadlinesFor(new DeadlineInput(ClaimKind::Defense, ClaimStatus::ToFile, '2026-12-12', '2027-12-31', responseDueOn: '2026-12-20'));

        expect($d['response']->due)->toBe('2026-12-20')
            ->and($d['response']->nature)->toBe('orgao')
            ->and($d['response']->isPressing())->toBeTrue()
            ->and($d['reduction_effects']->due)->toBe('2027-01-01');
    });

    it('has no legal deadline without the notice, and no reminder of the effects after they start', function () {
        $d = deadlinesFor(new DeadlineInput(ClaimKind::Defense, ClaimStatus::ToFile, '2027-02-01'));

        expect(array_keys($d))->toBe(['response'])->and($d['response']->due)->toBeNull()->and($d['response']->rule)->toContain('não fixa prazo');
    });

    it('follows the decision once the reply is filed', function () {
        $d = deadlinesFor(new DeadlineInput(ClaimKind::Defense, ClaimStatus::Filed, '2026-12-12', filedOn: '2026-12-11'));

        expect(array_keys($d))->toBe(['decision_follow']);
    });
});

describe('DOCX writer', function () {
    it('writes a valid Office Open XML package with every kind of block, escaped', function () {
        $bytes = (new DocxWriter)->render('Pedido <teste> & cia', [
            ['type' => 'title', 'text' => 'Pedido de reequilíbrio'],
            ['type' => 'heading', 'text' => '1. Fatos'],
            ['type' => 'paragraph', 'text' => "Linha 1 & <2>\nLinha 2", 'bold' => true, 'align' => 'right'],
            ['type' => 'list', 'items' => ['a) primeiro', 'b) segundo']],
            ['type' => 'table', 'header' => ['Item', 'Valor'], 'rows' => [['ISS', 'R$ 1,00'], ['Total', 'R$ 2,00']], 'align' => ['left', 'right'], 'bold_last' => true],
            ['type' => 'signature', 'lines' => ['Local e data', 'Nome', 'Cargo']],
        ]);

        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        expect($zip->open($path))->toBeTrue();
        $names = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
        $document = $zip->getFromName('word/document.xml');
        $core = $zip->getFromName('docProps/core.xml');
        $zip->close();
        unlink($path);

        expect($names)->toContain('[Content_Types].xml', '_rels/.rels', 'word/document.xml')
            ->and(simplexml_load_string($document))->not->toBeFalse()
            ->and($document)->toContain('Pedido de reequilíbrio', 'Linha 1 &amp; &lt;2&gt;', '<w:tbl>', 'R$ 2,00', '<w:jc w:val="right"/>')
            ->and($core)->toContain('Pedido &lt;teste&gt; &amp; cia', DocxWriter::CREATOR);
    });
});

describe('cost sheet before × after (engine)', function () {
    it('adds up to the price before and after, with the burden as taxes less credits', function (bool $nonCumulative, string $materials) {
        $input = F::input(['materialsShare' => $materials, 'taxRegime' => $nonCumulative ? TaxRegime::RealProfit : TaxRegime::PresumedProfit]);
        $sheet = F::calculator()->calculate($input, F::senado())->toArray()['cost_sheet'];

        foreach (['before', 'after'] as $side) {
            $s = $sheet[$side];
            $sum = Decimal::sub(Decimal::add(Decimal::add(Decimal::add(Decimal::add($s['direct_costs'], $s['indirect_and_profit']), $s['iss']), $s['pis_cofins']), $s['ibs_cbs']), $s['credits']);
            $burden = Decimal::sub(Decimal::add(Decimal::add($s['iss'], $s['pis_cofins']), $s['ibs_cbs']), $s['credits']);

            expect(abs((float) Decimal::sub($sum, $s['price'])))->toBeLessThanOrEqual(0.02)
                ->and(abs((float) Decimal::sub($burden, $s['burden'])))->toBeLessThanOrEqual(0.02);
        }

        expect($sheet['before']['ibs_cbs'])->toBe('0.00')
            ->and($sheet['after']['pis_cofins'])->toBe('0.00')
            ->and($sheet['before']['direct_costs'])->toBe($sheet['after']['direct_costs']);
    })->with([
        'cumulativo, 10% materiais' => [false, '10'],
        'não cumulativo, 10% materiais' => [true, '10'],
        'não cumulativo, sem materiais' => [true, '0'],
    ]);
});

describe('verdict from the contractor\'s side', function () {
    it('names each verdict for the company and keeps the public body wording', function () {
        expect(ReportCategory::AwaitRequest->labelFor(TenantType::Company))->toBe('Direito a pedir aumento')
            ->and(ReportCategory::Reduce->labelFor(TenantType::Company))->toBe('Risco de redução de ofício')
            ->and(ReportCategory::NoEffect->labelFor(TenantType::Company))->toBe('Sem efeito')
            ->and(ReportCategory::AwaitRequest->contractorHeadline())->toBe('Você tem direito a pedir aumento')
            ->and(ReportCategory::Reduce->contractorHeadline())->toBe('O órgão pode reduzir o preço de ofício: prepare-se')
            ->and(ReportCategory::AwaitRequest->labelFor(TenantType::PublicBody))->toBe(ReportCategory::AwaitRequest->label())
            ->and(ClaimKind::forCategory(ReportCategory::AwaitRequest))->toBe(ClaimKind::Request)
            ->and(ClaimKind::forCategory(ReportCategory::Reduce))->toBe(ClaimKind::Defense)
            ->and(ClaimKind::forCategory(ReportCategory::NoEffect))->toBeNull();
    });
});
