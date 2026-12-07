<?php

use App\Http\Controllers\Account\PersonalSettingsController;
use App\Http\Controllers\Account\SignatureController;
use App\Http\Controllers\Api\TodayDashboardPollController;
use App\Http\Controllers\Auth\AcceptStaffInvitationController;
use App\Http\Controllers\Auth\ShopRegistrationController;
use App\Http\Controllers\Billing\AddOnBillingController;
use App\Http\Controllers\Billing\BillingController;
use App\Http\Controllers\Branches\BranchController;
use App\Http\Controllers\Branches\BranchSwitchController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Customers\CustomerReminderController;
use App\Http\Controllers\Growth\DepositOverrideController;
use App\Http\Controllers\Growth\GrowthDashboardController;
use App\Http\Controllers\Growth\InvoiceController;
use App\Http\Controllers\Growth\OrderAssignmentController;
use App\Http\Controllers\Growth\PaystackWebhookController;
use App\Http\Controllers\Growth\QuotationController;
use App\Http\Controllers\Growth\SavedReportController;
use App\Http\Controllers\History\HistoryController;
use App\Http\Controllers\Insights\InsightsController;
use App\Http\Controllers\Notifications\MarkNotificationsReadController;
use App\Http\Controllers\Notifications\NotificationPollController;
use App\Http\Controllers\Notifications\OpenNotificationController;
use App\Http\Controllers\Orders\ManualOrderController;
use App\Http\Controllers\Orders\OrderArtworkController;
use App\Http\Controllers\Orders\OrderController;
use App\Http\Controllers\Orders\OrderCustomerViewController;
use App\Http\Controllers\Orders\OrderFileDownloadController;
use App\Http\Controllers\Orders\OrderVersionController;
use App\Http\Controllers\Orders\RegenerateTrackingTokenController;
use App\Http\Controllers\Orders\RevokeTrackingTokenController;
use App\Http\Controllers\Orders\TransferOrderBranchController;
use App\Http\Controllers\Payments\PaymentController;
use App\Http\Controllers\Platform\PlatformCompanyController;
use App\Http\Controllers\PriceList\PriceListController;
use App\Http\Controllers\Privacy\PrivacyController;
use App\Http\Controllers\Privacy\TermsAcceptanceController;
use App\Http\Controllers\Proofs\OrderProofController;
use App\Http\Controllers\Public\OrderTrackingController;
use App\Http\Controllers\Public\OrderTrackingFileController;
use App\Http\Controllers\Public\OrderTrackingLookupController;
use App\Http\Controllers\Public\OrderTrackingProofFileController;
use App\Http\Controllers\Public\OrderTrackingVersionController;
use App\Http\Controllers\Public\PublicInvoiceController;
use App\Http\Controllers\Public\PublicOrderController;
use App\Http\Controllers\Public\PublicPaymentClaimController;
use App\Http\Controllers\Public\PublicProofResponseController;
use App\Http\Controllers\Public\PublicQuotationController;
use App\Http\Controllers\Public\PublicReceiptController;
use App\Http\Controllers\Receipts\OrderReceiptController;
use App\Http\Controllers\Setup\ShopSetupWizardController;
use App\Http\Controllers\Shop\JobTypeController;
use App\Http\Controllers\Shop\ShopLogoController;
use App\Http\Controllers\Shop\ShopQrPosterController;
use App\Http\Controllers\Shop\ShopSettingsController;
use App\Http\Controllers\Team\StaffInvitationController;
use App\Http\Controllers\TodayDashboardController;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureShopOwner;
use Illuminate\Support\Facades\Route;

Route::get('/privacy', [PrivacyController::class, 'privacy'])->name('legal.privacy');
Route::get('/terms', [PrivacyController::class, 'terms'])->name('legal.terms');
Route::get('/data-requests', [PrivacyController::class, 'dataRequests'])->name('legal.data-requests');

Route::post('/webhooks/paystack', PaystackWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('webhooks.paystack');

Route::middleware('auth')->group(function (): void {
    Route::get('/terms/accept', [TermsAcceptanceController::class, 'edit'])->name('terms.accept');
    Route::post('/terms/accept', [TermsAcceptanceController::class, 'store'])->name('terms.accept.store');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/register-shop', [ShopRegistrationController::class, 'create'])->name('register.shop');
    Route::post('/register-shop', [ShopRegistrationController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('register.shop.store');
});

Route::get('/invitations/{token}', [AcceptStaffInvitationController::class, 'create'])
    ->middleware('throttle:30,1')
    ->where('token', '[A-Za-z0-9]+')
    ->name('invitations.accept');
Route::post('/invitations/{token}', [AcceptStaffInvitationController::class, 'store'])
    ->middleware('throttle:10,1')
    ->where('token', '[A-Za-z0-9]+')
    ->name('invitations.accept.store');

Route::prefix('order/{shop}')->name('public.orders.')->group(function (): void {
    Route::get('/', [PublicOrderController::class, 'create'])->name('create');
    Route::post('/', [PublicOrderController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('store');
    Route::get('/confirmation/{token}', [PublicOrderController::class, 'confirmation'])->name('confirmation');
    Route::get('/track', [OrderTrackingLookupController::class, 'create'])->name('track.lookup');
    Route::post('/track', [OrderTrackingLookupController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('track.lookup.store');
    Route::get('/track/{token}', [OrderTrackingController::class, 'show'])->name('track');
    Route::get('/track/{token}/version', OrderTrackingVersionController::class)
        ->middleware('throttle:30,1')
        ->name('version');
    Route::get('/track/{token}/files/{file}', OrderTrackingFileController::class)
        ->whereNumber('file')
        ->name('files.view');
    Route::get('/track/{token}/proofs/{proof}/file', OrderTrackingProofFileController::class)
        ->whereNumber('proof')
        ->name('proofs.file');
    Route::get('/track/{token}/receipt', [PublicReceiptController::class, 'show'])->name('receipts.show');
    Route::get('/track/{token}/receipt/pdf', [PublicReceiptController::class, 'pdf'])->name('receipts.pdf');
    Route::get('/q/{token}', [PublicQuotationController::class, 'show'])->name('billing.quotation');
    Route::post('/q/{token}/respond', [PublicQuotationController::class, 'respond'])
        ->middleware('throttle:10,1')
        ->name('billing.quotation.respond');
    Route::get('/q/{token}/pdf', [PublicQuotationController::class, 'pdf'])->name('billing.quotation.pdf');
    Route::get('/i/{token}', [PublicInvoiceController::class, 'show'])->name('billing.invoice');
    Route::get('/i/{token}/pdf', [PublicInvoiceController::class, 'pdf'])->name('billing.invoice.pdf');
    Route::post('/track/{token}/payments', [PublicPaymentClaimController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('payments.claim');
    Route::post('/track/{token}/proofs/{proof}', [PublicProofResponseController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('proofs.respond')
        ->whereNumber('proof');
});

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/setup/wizard', [ShopSetupWizardController::class, 'edit'])->name('setup.wizard');
    Route::post('/setup/wizard', [ShopSetupWizardController::class, 'update'])->name('setup.wizard.update');

    Route::middleware(EnsureShopOwner::class)->prefix('billing')->name('billing.')->group(function (): void {
        Route::get('/', [BillingController::class, 'index'])->name('index');
        Route::post('/checkout', [BillingController::class, 'checkout'])
            ->middleware('throttle:10,1')
            ->name('checkout');
        Route::get('/callback', [BillingController::class, 'callback'])->name('callback');
        Route::get('/pending', [BillingController::class, 'pending'])->name('pending');
        Route::get('/success', [BillingController::class, 'success'])->name('success');
        Route::post('/growth-interest', [BillingController::class, 'growthInterest'])
            ->middleware('throttle:10,1')
            ->name('growth-interest');
    });

    Route::middleware(['subscription.active'])->group(function (): void {
        Route::get('/today', TodayDashboardController::class)->name('today');
        Route::get('/account/settings', [PersonalSettingsController::class, 'edit'])->name('account.settings.edit');
        Route::get('/account/signature', [SignatureController::class, 'edit'])->name('account.signature.edit');
        Route::post('/account/signature', [SignatureController::class, 'update'])->name('account.signature.update');
        Route::delete('/account/signature', [SignatureController::class, 'destroy'])->name('account.signature.destroy');
        Route::delete('/account/signatures/{user}', [SignatureController::class, 'destroyFor'])->name('account.signatures.destroy');
        Route::put('/account/settings/profile', [PersonalSettingsController::class, 'updateProfile'])->name('account.settings.profile.update');
        Route::put('/account/settings/password', [PersonalSettingsController::class, 'updatePassword'])->name('account.settings.password.update');
        Route::get('/api/today/poll', TodayDashboardPollController::class)
            ->middleware('throttle:30,1')
            ->name('today.poll');

        Route::get('/notifications/poll', NotificationPollController::class)
            ->middleware('throttle:60,1')
            ->name('notifications.poll');
        Route::post('/notifications/read-all', MarkNotificationsReadController::class)
            ->name('notifications.read-all');
        Route::get('/notifications/{notification}/open', OpenNotificationController::class)
            ->name('notifications.open');

        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/manual/create', [ManualOrderController::class, 'create'])->name('orders.manual.create');
        Route::post('/orders/manual', [ManualOrderController::class, 'store'])->name('orders.manual.store');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::get('/orders/{order}/version', OrderVersionController::class)
            ->middleware('throttle:30,1')
            ->name('orders.version');
        Route::get('/orders/{order}/receipt', [OrderReceiptController::class, 'show'])->name('orders.receipts.show');
        Route::get('/orders/{order}/receipt/pdf', [OrderReceiptController::class, 'pdf'])->name('orders.receipts.pdf');
        Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
        Route::get('/history/orders/{order}', [HistoryController::class, 'showOrder'])->name('history.order');
        Route::post('/history/orders/{order}/reorder', [HistoryController::class, 'reorder'])->name('history.reorder');
        Route::get('/history/customers/{customer}', [HistoryController::class, 'show'])->name('history.show');
        Route::get('/payments/record', [PaymentController::class, 'recordOrders'])->name('payments.record.orders');
        Route::get('/payments/orders/{order}/record', [PaymentController::class, 'createRecord'])->name('payments.record.order');
        Route::post('/payments/orders/{order}/record', [PaymentController::class, 'storeRecord'])->name('payments.record.store');
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        Route::post('/payments/{payment}/confirm', [PaymentController::class, 'confirm'])->name('payments.confirm');
        Route::post('/payments/{payment}/reject', [PaymentController::class, 'reject'])->name('payments.reject');
        Route::post('/payments/{payment}/reverse', [PaymentController::class, 'reverse'])->name('payments.reverse');
        Route::put('/orders/{order}/details', [OrderController::class, 'updateDetails'])->name('orders.details.update');
        Route::post('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
        Route::post('/orders/{order}/accept', [OrderController::class, 'accept'])->name('orders.accept');
        Route::post('/orders/{order}/reopen', [OrderController::class, 'reopen'])->name('orders.reopen');
        Route::post('/orders/{order}/confirm-deadline', [OrderController::class, 'confirmDeadline'])->name('orders.confirm-deadline');
        Route::post('/orders/{order}/confirm-price', [OrderController::class, 'confirmPrice'])->name('orders.confirm-price');
        Route::post('/orders/{order}/customer-view/approve', [OrderCustomerViewController::class, 'approve'])->name('orders.customer-view.approve');
        Route::post('/orders/{order}/customer-view/send', [OrderCustomerViewController::class, 'send'])->name('orders.customer-view.send');
        Route::post('/orders/{order}/transfer-branch', TransferOrderBranchController::class)->name('orders.transfer-branch');
        Route::get('/orders/{order}/files/{file}', OrderFileDownloadController::class)->name('orders.files.download');
        Route::post('/orders/{order}/files', [OrderArtworkController::class, 'store'])->name('orders.files.store');
        Route::put('/orders/{order}/files/{file}/visibility', [OrderArtworkController::class, 'updateVisibility'])->name('orders.files.visibility');
        Route::post('/orders/{order}/files/{file}/voice-note-summary', [OrderArtworkController::class, 'updateVoiceNoteSummary'])->name('orders.files.voice-note-summary');
        Route::post('/orders/{order}/tracking/regenerate', RegenerateTrackingTokenController::class)->name('orders.tracking.regenerate');
        Route::post('/orders/{order}/tracking/revoke', RevokeTrackingTokenController::class)->name('orders.tracking.revoke');
        Route::post('/orders/{order}/proofs', [OrderProofController::class, 'store'])->name('orders.proofs.store');
        Route::get('/orders/{order}/proofs/{proof}/download', [OrderProofController::class, 'download'])->name('orders.proofs.download');
        Route::post('/orders/{order}/proofs/{proof}/respond', [OrderProofController::class, 'respond'])
            ->name('orders.proofs.respond')
            ->whereNumber('proof');

        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');
        Route::post('/customers/{customer}/order-again', [CustomerController::class, 'orderAgain'])->name('customers.order-again');
        Route::post('/customers/{customer}/reminders', [CustomerReminderController::class, 'store'])->name('customers.reminders.store');
        Route::post('/customers/reminders/{reminder}/complete', [CustomerReminderController::class, 'complete'])->name('customers.reminders.complete');
        Route::post('/customers/merge', [CustomerController::class, 'merge'])->name('customers.merge');

        Route::post('/branches/switch', BranchSwitchController::class)->name('branches.switch');

        Route::get('/insights', [InsightsController::class, 'index'])->name('insights.index');
        Route::get('/insights/weekly', [InsightsController::class, 'weekly'])->name('insights.weekly');

        Route::middleware(EnsureShopOwner::class)->group(function (): void {
            Route::resource('branches', BranchController::class)->except(['show']);
            Route::get('/branches/{branch}/confirm-payment', [BranchController::class, 'showConfirmPayment'])
                ->name('branches.confirm-payment.show');
            Route::post('/branches/{branch}/confirm-payment', [BranchController::class, 'confirmPayment'])
                ->middleware('throttle:10,1')
                ->name('branches.confirm-payment');
            Route::get('/billing/addon/callback', [AddOnBillingController::class, 'callback'])
                ->name('billing.addon.callback');

            Route::get('/shop/settings', [ShopSettingsController::class, 'edit'])->name('shop.settings.edit');
            Route::put('/shop/settings', [ShopSettingsController::class, 'update'])->name('shop.settings.update');
            Route::post('/shop/settings/logo', [ShopLogoController::class, 'store'])->name('shop.settings.logo.store');
            Route::delete('/shop/settings/logo', [ShopLogoController::class, 'destroy'])->name('shop.settings.logo.destroy');
            Route::get('/shop/qr-poster', ShopQrPosterController::class)->name('shop.qr-poster');

            Route::get('/shop/job-types', [JobTypeController::class, 'index'])->name('shop.job-types.index');
            Route::get('/shop/job-types/create', [JobTypeController::class, 'create'])->name('shop.job-types.create');
            Route::post('/shop/job-types', [JobTypeController::class, 'store'])->name('shop.job-types.store');
            Route::get('/shop/job-types/{jobType}/edit', [JobTypeController::class, 'edit'])->name('shop.job-types.edit');
            Route::put('/shop/job-types/{jobType}', [JobTypeController::class, 'update'])->name('shop.job-types.update');
            Route::delete('/shop/job-types/{jobType}', [JobTypeController::class, 'destroy'])->name('shop.job-types.destroy');

            Route::get('/price-list', [PriceListController::class, 'edit'])->name('price-list.edit');
            Route::post('/price-list', [PriceListController::class, 'store'])->name('price-list.store');
            Route::delete('/price-list/{item}', [PriceListController::class, 'destroy'])->name('price-list.destroy');
        });

        Route::middleware('plan:growth')->prefix('team')->name('team.')->group(function (): void {
            Route::get('/', [StaffInvitationController::class, 'index'])->name('index');
            Route::post('/invitations', [StaffInvitationController::class, 'store'])
                ->middleware('throttle:20,1')
                ->name('invitations.store');
            Route::post('/invitations/{invitation}/resend', [StaffInvitationController::class, 'resend'])
                ->middleware('throttle:10,1')
                ->name('invitations.resend');
            Route::delete('/invitations/{invitation}', [StaffInvitationController::class, 'destroy'])
                ->name('invitations.destroy');
            Route::post('/assignments/{assignment}/pay', [StaffInvitationController::class, 'payAssignment'])
                ->middleware(['throttle:10,1', EnsureShopOwner::class])
                ->name('assignments.pay');
            Route::post('/assignments/{assignment}/deactivate', [StaffInvitationController::class, 'deactivateAssignment'])
                ->middleware('throttle:20,1')
                ->name('assignments.deactivate');
        });

        Route::middleware('plan:growth')->group(function (): void {
            Route::get('/growth/dashboard', [GrowthDashboardController::class, 'owner'])->name('growth.dashboard');
            Route::get('/growth/branch', [GrowthDashboardController::class, 'branch'])->name('growth.branch');
            Route::get('/growth/design', [GrowthDashboardController::class, 'design'])->name('growth.design');
            Route::get('/growth/production', [GrowthDashboardController::class, 'production'])->name('growth.production');
            Route::get('/growth/cashier', [GrowthDashboardController::class, 'cashier'])->name('growth.cashier');
            Route::get('/growth/cashier/payments', [GrowthDashboardController::class, 'cashierPayments'])->name('growth.cashier.payments');
            Route::get('/growth/exports/orders.csv', [GrowthDashboardController::class, 'exportOrders'])->name('growth.exports.orders');

            Route::post('/growth/report-presets', [SavedReportController::class, 'store'])->name('growth.report-presets.store');
            Route::delete('/growth/report-presets/{shopReportPreset}', [SavedReportController::class, 'destroy'])->name('growth.report-presets.destroy');

            Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
            Route::get('/quotations/create', [QuotationController::class, 'create'])->name('quotations.create');
            Route::post('/quotations', [QuotationController::class, 'store'])->name('quotations.store');
            Route::post('/quotations/preview', [QuotationController::class, 'preview'])->name('quotations.preview');
            Route::get('/quotations/{quotation}', [QuotationController::class, 'show'])->name('quotations.show');
            Route::get('/quotations/{quotation}/print', [QuotationController::class, 'print'])->name('quotations.print');
            Route::get('/quotations/{quotation}/pdf', [QuotationController::class, 'pdf'])->name('quotations.pdf');
            Route::post('/quotations/{quotation}/send', [QuotationController::class, 'send'])->name('quotations.send');
            Route::post('/quotations/{quotation}/accept', [QuotationController::class, 'accept'])->name('quotations.accept');

            Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
            Route::get('/invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
            Route::post('/invoices', [InvoiceController::class, 'store'])->name('invoices.store');
            Route::post('/invoices/preview', [InvoiceController::class, 'preview'])->name('invoices.preview');
            Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
            Route::get('/invoices/{invoice}/print', [InvoiceController::class, 'print'])->name('invoices.print');
            Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');

            Route::post('/orders/{order}/assign', OrderAssignmentController::class)->name('orders.assign');
            Route::post('/orders/{order}/deposit-override', DepositOverrideController::class)->name('orders.deposit-override');
            Route::post('/growth/proofs/export.csv', [GrowthDashboardController::class, 'exportProofs'])->name('growth.exports.proofs');
        });
    });
});

Route::middleware(['auth', EnsurePlatformAdmin::class])->prefix('platform')->name('platform.')->group(function (): void {
    Route::get('/companies', [PlatformCompanyController::class, 'index'])->name('companies.index');
    Route::post('/companies/{company}/suspend', [PlatformCompanyController::class, 'suspend'])->name('companies.suspend');
    Route::post('/companies/{company}/reactivate', [PlatformCompanyController::class, 'reactivate'])->name('companies.reactivate');
    Route::post('/companies/{company}/compliance', [PlatformCompanyController::class, 'updateCompliance'])->name('companies.compliance');
});
