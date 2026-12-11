<?php

namespace App\Livewire;

use App\Enums\ExtractionStatus;
use App\Models\ContractDocument;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Sent documents. While a triage or extraction is running the table polls
 * the server every 10 s (replaces the old full-page meta refresh).
 */
class DocumentsTable extends Component
{
    use WithPagination;

    public const PER_PAGE = 25;

    public const IN_PROGRESS = [ExtractionStatus::Pending, ExtractionStatus::Processing, ExtractionStatus::Batched];

    public function render(): View
    {
        $documents = ContractDocument::query()->with('contract')->orderByDesc('id')->paginate(self::PER_PAGE);

        return view('livewire.documents-table', [
            'documents' => $documents,
            'inProgress' => $documents->getCollection()->contains(fn (ContractDocument $d) => in_array($d->extraction_status, self::IN_PROGRESS, true)),
        ]);
    }

    public function paginationView(): string
    {
        return 'livewire.pagination';
    }
}
