<?php

namespace App\Http\Controllers\Api;

use App\Support\PdfRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** JSON or PDF (?format=pdf, or Accept: application/pdf) of a report array. */
trait ReportResponse
{
    private function wantsPdf(Request $request): bool
    {
        $request->validate(['format' => ['nullable', 'string', 'in:json,pdf']]);

        return $request->query('format') === 'pdf'
            || ($request->query('format') === null && $request->accepts(['application/pdf']) && ! $request->accepts(['application/json']));
    }

    /** @param array<string, mixed> $report */
    private function reportResponse(Request $request, array $report, string $view, string $fileName): JsonResponse|Response
    {
        if (! $this->wantsPdf($request)) {
            return response()->json(['data' => $report]);
        }

        $pdf = app(PdfRenderer::class)->render(view($view, ['report' => $report])->render());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($fileName).'.pdf"',
        ]);
    }
}
