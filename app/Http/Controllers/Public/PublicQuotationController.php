<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Quotation;
use App\Services\Billing\BillingDocument;
use App\Support\SubmissionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PublicQuotationController extends Controller
{
    public function show(string $shop, string $token, BillingDocument $documents): SymfonyResponse
    {
        $quotation = $this->resolve($shop, $token);
        $quotation->load(['customer', 'printOrder', 'tenant']);

        return response()
            ->view('public.quotations.show', [
                'shop' => $quotation->tenant,
                'quotation' => $quotation,
                'documentHtml' => $documents->view($quotation)->render(),
                'publicUrl' => $documents->publicUrl($quotation),
                'canRespond' => $quotation->status === 'sent'
                    && ($quotation->valid_until === null || $quotation->valid_until->isFuture()),
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    public function respond(Request $request, string $shop, string $token): RedirectResponse
    {
        $quotation = $this->resolve($shop, $token);

        $data = $request->validate([
            'decision' => ['required', 'in:accept,decline'],
        ]);

        if ($quotation->status !== 'sent') {
            return back()->with('success', 'This quotation was already reviewed.');
        }

        $duplicateKey = 'public-quotation-response:'.$quotation->id.':'.$data['decision'];
        if (! app(SubmissionGuard::class)->claim($duplicateKey)) {
            return back()->with('success', 'This response was already received.');
        }

        if ($data['decision'] === 'accept') {
            $quotation->markAccepted(null, 'Customer accepted via public link');

            return back()->with('success', 'Thank you — the quotation was accepted. The shop will be in touch.');
        }

        $quotation->forceFill(['status' => 'declined'])->save();

        return back()->with('success', 'Quotation declined. The shop will be in touch if needed.');
    }

    public function pdf(string $shop, string $token, BillingDocument $documents): SymfonyResponse
    {
        $quotation = $this->resolve($shop, $token);

        return response($documents->pdf($quotation), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="quotation-'.$quotation->reference.'.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function resolve(string $shop, string $token): Quotation
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();

        return Quotation::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('public_token', $token)
            ->with('tenant')
            ->firstOrFail();
    }
}
