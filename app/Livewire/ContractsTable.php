<?php

namespace App\Livewire;

use App\Enums\ContractStatus;
use App\Enums\ReportCategory;
use App\Models\Contract;
use App\Models\Tenant;
use App\Services\Reports\PortfolioReportBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Contract list with live search and filters (situation and verdict). The
 * verdict is the one of the portfolio (latest analysis of each contract);
 * nothing is recalculated here. Filters live in the query string.
 */
class ContractsTable extends Component
{
    use WithPagination;

    public const PER_PAGE = 20;

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(as: 'veredito', except: '')]
    public string $verdict = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['q', 'status', 'verdict'], true)) {
            $this->resetPage();
        }
    }

    public function clear(): void
    {
        $this->reset('q', 'status', 'verdict');
        $this->resetPage();
    }

    public function render(PortfolioReportBuilder $builder): View
    {
        $verdicts = $this->verdicts($builder);
        $status = ContractStatus::tryFrom($this->status);
        $verdict = ReportCategory::tryFrom($this->verdict);
        $term = trim(mb_substr($this->q, 0, 100));

        $contracts = Contract::query()
            ->with('supplier')
            ->withCount('documents')
            ->when($status, fn (Builder $q, ContractStatus $s) => $q->where('status', $s))
            ->when($verdict, fn (Builder $q, ReportCategory $v) => $q->whereIn('id', array_keys(array_filter($verdicts, fn (array $r) => $r['category'] === $v->value))))
            ->when($term !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('number', 'like', "%{$term}%")
                ->orWhere('object', 'like', "%{$term}%")
                ->orWhereHas('supplier', fn (Builder $s) => $s->where('legal_name', 'like', "%{$term}%"))))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return view('livewire.contracts-table', [
            'contracts' => $contracts,
            'verdicts' => $verdicts,
            'filtered' => $status !== null || $verdict !== null || $term !== '',
        ]);
    }

    public function paginationView(): string
    {
        return 'livewire.pagination';
    }

    /** @return array<int, array<string, mixed>> contract id → row of the portfolio */
    private function verdicts(PortfolioReportBuilder $builder): array
    {
        $tenant = Tenant::findOrFail(auth()->user()->tenant_id);
        $rows = [];

        foreach ($builder->build($tenant)['groups'] as $group) {
            foreach ($group['contracts'] as $row) {
                $rows[$row['contract_id']] = $row;
            }
        }

        return $rows;
    }
}
