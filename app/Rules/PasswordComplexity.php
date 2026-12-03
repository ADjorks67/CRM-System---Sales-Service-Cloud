<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Contracts\Validation\ValidationRule;

class PasswordComplexity implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute must be a string.');

            return;
        }

        if (strlen($value) < 8) {
            $fail('The :attribute must be at least 8 characters.');

            return;
        }

        if (! preg_match('/[a-z]/', $value) || ! preg_match('/[A-Z]/', $value) || ! preg_match('/[0-9]/', $value)) {
            $fail('The :attribute must include upper and lower case letters and a number.');

            return;
        }

        // Same Have I Been Pwned range check as Password::uncompromised().
        // The verifier fails open (and reports) when the breach API is
        // unreachable, so users are never blocked by an outage.
        $uncompromised = app(UncompromisedVerifier::class)->verify([
            'value' => $value,
            'threshold' => 0,
        ]);

        if (! $uncompromised) {
            $fail('The :attribute has appeared in a known data breach. Please choose a different password.');
        }
    }
}
