<?php

namespace App\Http\Controllers\Growth;

use App\Http\Controllers\Controller;
use App\Services\Billing\PaystackWebhookProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * SaaS subscription webhooks (shops paying Relata).
 * Printing-order cash/MoMo records stay on ManualPaymentGateway and are never activated here.
 */
class PaystackWebhookController extends Controller
{
    public function __invoke(Request $request, PaystackWebhookProcessor $processor): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = (string) $request->header('x-paystack-signature', '');

        $result = $processor->handle($rawBody, $signature);

        if (($result['status'] ?? '') === 'invalid_signature') {
            return response()->json(['status' => 'invalid_signature'], 401);
        }

        return response()->json($result, 200);
    }
}
