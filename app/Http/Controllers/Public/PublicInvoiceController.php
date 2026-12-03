<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Invoice;
use App\Services\Billing\BillingDocument;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class PublicInvoiceController extends Controller
{
    public function show(string $shop, string $token, BillingDocument $documents): SymfonyResponse
    {
        $invoice = $this->resolve($shop, $token);
        $invoice->load(['customer', 'printOrder', 'tenant', 'quotation']);

        return response()
            ->view('public.invoices.show', [
                'shop' => $invoice->tenant,
                'invoice' => $invoice,
                'documentHtml' => $documents->view($invoice)->render(),
                'publicUrl' => $documents->publicUrl($invoice),
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    public function pdf(string $shop, string $token, BillingDocument $documents): SymfonyResponse
    {
        $invoice = $this->resolve($shop, $token);

        return response($documents->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-'.$invoice->reference.'.pdf"',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function resolve(string $shop, string $token): Invoice
    {
        $company = Company::query()->where('slug', $shop)->firstOrFail();

        return Invoice::withoutGlobalScopes()
            ->where('tenant_id', $company->id)
            ->where('public_token', $token)
            ->with('tenant')
            ->firstOrFail();
    }
}
