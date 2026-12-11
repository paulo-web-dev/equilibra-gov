<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** "Como usar" (step by step and glossary) and the first-access tour. */
class GuideController extends Controller
{
    public function help(): View
    {
        return view('web.help', [
            'instructionCost' => (string) config('equilibra.report.instruction_cost'),
            'threshold' => (string) config('equilibra.report.priority_balance_threshold'),
            'amendmentDeadline' => (string) config('equilibra.report.labor_amendment_deadline'),
        ]);
    }

    /** The tour was finished or closed: it does not open by itself again. */
    public function complete(Request $request): Response
    {
        $user = $request->user();

        if ($user->needsOnboarding()) {
            $user->forceFill(['onboarded_at' => now()])->save();
        }

        return response()->noContent();
    }
}
