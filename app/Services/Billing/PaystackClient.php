<?php

namespace App\Services\Billing;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PaystackClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.paystack.secret_key'));
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('services.paystack.base_url', 'https://api.paystack.co'), '/');
    }

    /**
     * @param  array{email: string, amount: int, currency: string, reference: string, callback_url: string, metadata?: array<string, mixed>}  $payload
     * @return array{authorization_url: string, access_code: string, reference: string}
     */
    public function initializeTransaction(array $payload): array
    {
        $this->assertConfigured();

        try {
            $response = Http::withToken((string) config('services.paystack.secret_key'))
                ->acceptJson()
                ->timeout(20)
                ->post($this->baseUrl().'/transaction/initialize', $payload)
                ->throw()
                ->json();
        } catch (RequestException $e) {
            Log::warning('Paystack initialize failed', [
                'reference' => $payload['reference'] ?? null,
                'status' => $e->response?->status(),
            ]);

            throw new RuntimeException('Unable to start Paystack checkout. Please try again.', previous: $e);
        }

        $data = is_array($response['data'] ?? null) ? $response['data'] : [];

        if (($response['status'] ?? false) !== true || blank($data['authorization_url'] ?? null)) {
            throw new RuntimeException('Paystack did not return a checkout URL.');
        }

        return [
            'authorization_url' => (string) $data['authorization_url'],
            'access_code' => (string) ($data['access_code'] ?? ''),
            'reference' => (string) ($data['reference'] ?? $payload['reference']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function verifyTransaction(string $reference): array
    {
        $this->assertConfigured();

        try {
            $response = Http::withToken((string) config('services.paystack.secret_key'))
                ->acceptJson()
                ->timeout(20)
                ->get($this->baseUrl().'/transaction/verify/'.rawurlencode($reference))
                ->throw()
                ->json();
        } catch (RequestException $e) {
            Log::warning('Paystack verify failed', [
                'reference' => $reference,
                'status' => $e->response?->status(),
            ]);

            throw new RuntimeException('Unable to verify Paystack transaction.', previous: $e);
        }

        if (($response['status'] ?? false) !== true || ! is_array($response['data'] ?? null)) {
            throw new RuntimeException('Paystack verification returned an unexpected payload.');
        }

        return $response['data'];
    }

    public function verifySignature(string $rawBody, string $signature): bool
    {
        $secret = (string) config('services.paystack.secret_key', '');
        if ($secret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha512', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Paystack is not configured. Set PAYSTACK_SECRET_KEY for test mode.');
        }
    }
}
