<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class CspReportController extends Controller
{
    /**
     * Receives CSP report-only violation reports and logs them so the policy
     * can be tightened before it is enforced.
     */
    public function __invoke(Request $request): Response
    {
        $report = $request->input('csp-report') ?? $request->all();

        Log::info('CSP violation reported', [
            'report' => is_array($report) ? $report : ['raw' => (string) $report],
            'document_uri' => $request->headers->get('referer'),
        ]);

        return response()->noContent();
    }
}
