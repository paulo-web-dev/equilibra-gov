<?php

namespace App\Livewire;

use App\Models\Contract;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * On the review of a draft whose documents are still being extracted: polls
 * every 10 s and reloads the page once the extraction is over, so the new
 * fields show up (replaces the old full-page meta refresh).
 */
class ExtractionWatcher extends Component
{
    #[Locked]
    public int $contractId;

    public function render(): View
    {
        $contract = Contract::findOrFail($this->contractId);
        $pending = $contract->documents()->whereIn('extraction_status', DocumentsTable::IN_PROGRESS)->count();

        if ($pending === 0) {
            $this->js('window.location.reload()');
        }

        return view('livewire.extraction-watcher', ['pending' => $pending]);
    }
}
