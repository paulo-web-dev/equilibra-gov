<?php

use App\Enums\NormativeStatus;
use App\Enums\TaxScenario;
use App\Models\TaxParameter;
use Database\Seeders\TaxParameterSeeder;
use Illuminate\Support\Facades\DB;

describe('initial seed', function () {
    beforeEach(fn () => $this->seed(TaxParameterSeeder::class));

    it('loads the primary 2027 scenario (PRS 76/2026)', function () {
        $p = TaxParameter::findEffective('2027-06-15');

        expect($p)->not->toBeNull()
            ->scenario->toBe(TaxScenario::Primary)
            ->cbs_rate->toBe('10.4000')
            ->ibs_rate->toBe('0.1000')
            ->government_purchase_reducer->toBe('39.7000')
            ->normative_status->toBe(NormativeStatus::PendingEnactment)
            ->legal_source->toContain('PRS 76/2026')
            ->legal_source->toContain('pendente de promulgação')
            ->iss_icms_factor->toBe('100.0000')
            ->and($p->combinedRate())->toBe('10.5000')
            ->and($p->isProvisional())->toBeTrue();
    });

    it('loads the TCU values as the alternative 2027 scenario', function () {
        $p = TaxParameter::findEffective('2027-06-15', TaxScenario::Alternative);

        expect($p)->not->toBeNull()
            ->cbs_rate->toBe('11.2000')
            ->ibs_rate->toBe('0.1000')
            ->government_purchase_reducer->toBe('44.2000')
            ->normative_status->toBe(NormativeStatus::Estimate)
            ->legal_source->toContain('Acórdão 3.290/2026-TCU-Plenário')
            ->description->toContain('Acórdão 3.290/2026')
            // 11,3% is the combined reference rate, like 10,5% in the Senado scenario.
            ->and($p->combinedRate())->toBe('11.3000');
    });

    it('covers exactly calendar year 2027', function (string $date, bool $expected) {
        expect(TaxParameter::findEffective($date) !== null)->toBe($expected);
    })->with([
        ['2026-12-31', false],
        ['2027-01-01', true],
        ['2027-12-31', true],
        ['2028-01-01', false],
    ]);

    it('stores validity dates as plain Y-m-d on every driver', function () {
        expect(DB::table('parametros_tributarios')->distinct()->pluck('valid_from')->all())->toBe(['2027-01-01'])
            ->and(TaxParameter::first()->toArray())->toMatchArray(['valid_from' => '2027-01-01', 'valid_until' => '2027-12-31']);
    });

    it('keeps the full ISS/ICMS in 2027 (phase-out starts in 2029)', function () {
        expect(TaxParameter::pluck('iss_icms_factor')->unique()->all())->toBe(['100.0000']);
    });

    it('is idempotent', function () {
        $this->seed(TaxParameterSeeder::class);

        expect(TaxParameter::count())->toBe(2);
    });

    it('is editable: an updated value is what gets resolved', function () {
        TaxParameter::findEffective('2027-03-01')->update(['government_purchase_reducer' => '40.1000']);

        expect(TaxParameter::findEffective('2027-03-01')->government_purchase_reducer)->toBe('40.1000');
    });
});

describe('consistency rules', function () {
    it('rejects overlapping periods in the same scenario', function () {
        TaxParameter::factory()->create(['valid_from' => '2030-01-01', 'valid_until' => '2030-12-31']);
        TaxParameter::factory()->create(['valid_from' => '2030-06-01', 'valid_until' => '2031-05-31']);
    })->throws(InvalidArgumentException::class, 'sobreposta');

    it('rejects a new period overlapping an open-ended one', function () {
        TaxParameter::factory()->create(['valid_from' => '2030-01-01', 'valid_until' => null]);
        TaxParameter::factory()->create(['valid_from' => '2035-01-01', 'valid_until' => '2035-12-31']);
    })->throws(InvalidArgumentException::class, 'sobreposta');

    it('allows the same period in different scenarios and adjacent periods', function () {
        TaxParameter::factory()->create(['valid_from' => '2030-01-01', 'valid_until' => '2030-12-31']);
        TaxParameter::factory()->create(['valid_from' => '2030-01-01', 'valid_until' => '2030-12-31', 'scenario' => TaxScenario::Alternative]);
        TaxParameter::factory()->create(['valid_from' => '2031-01-01', 'valid_until' => null]);

        expect(TaxParameter::count())->toBe(3)
            ->and(TaxParameter::findEffective('2040-01-01')->valid_from->toDateString())->toBe('2031-01-01');
    });

    it('allows editing a row without tripping on itself', function () {
        $p = TaxParameter::factory()->create();
        $p->update(['description' => 'Revisado']);

        expect($p->fresh()->description)->toBe('Revisado');
    });

    it('rejects an end date before the start date', function () {
        TaxParameter::factory()->create(['valid_from' => '2030-12-31', 'valid_until' => '2030-01-01']);
    })->throws(InvalidArgumentException::class, 'vigência final');

    it('rejects percentages outside 0-100', function (string $field, string $value) {
        TaxParameter::factory()->create([$field => $value]);
    })->throws(InvalidArgumentException::class)->with([
        ['cbs_rate', '-0.0001'],
        ['ibs_rate', '100.0001'],
        ['government_purchase_reducer', '150'],
        ['iss_icms_factor', '100.0001'],
        ['iss_icms_factor', '-1'],
    ]);
});
