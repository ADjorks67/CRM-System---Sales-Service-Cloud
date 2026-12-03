<?php

namespace App\Support;

/**
 * Shop brand colour used on receipts (top bar, status pill, initials
 * tile). Stored as a hex string in company settings; every value is
 * normalised and contrast-checked before it is saved or rendered.
 */
class BrandColour
{
    public const DEFAULT = '#16181A';

    public const WHITE = '#FFFFFF';

    /** Minimum WCAG contrast ratio for text drawn on the brand colour. */
    public const MIN_CONTRAST = 4.5;

    /**
     * Normalise a user-supplied hex value, falling back to the default.
     */
    public static function normalize(?string $value): string
    {
        $value = strtoupper(trim((string) $value));

        if (preg_match('/^#(?:[0-9A-F]{3}){1,2}$/', $value) !== 1) {
            return self::DEFAULT;
        }

        if (strlen($value) === 4) {
            $value = '#'.$value[1].$value[1].$value[2].$value[2].$value[3].$value[3];
        }

        return $value;
    }

    public static function isValidHex(string $value): bool
    {
        return preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', trim($value)) === 1;
    }

    /**
     * WCAG 2.x contrast ratio between two hex colours (1–21).
     */
    public static function contrastRatio(string $a, string $b): float
    {
        $l1 = self::luminance(self::normalize($a));
        $l2 = self::luminance(self::normalize($b));

        $lighter = max($l1, $l2);
        $darker = min($l1, $l2);

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * Whether white text/initials on this colour meet AA contrast.
     */
    public static function passesOnWhiteText(string $hex): bool
    {
        return self::contrastRatio($hex, self::WHITE) >= self::MIN_CONTRAST;
    }

    /**
     * Darken a hex colour until white text on it meets WCAG AA.
     * Returns the input unchanged when it already passes.
     */
    public static function suggestionForWhiteText(string $hex): string
    {
        $hex = self::normalize($hex);
        if (self::passesOnWhiteText($hex)) {
            return $hex;
        }

        $rgb = [
            hexdec(substr($hex, 1, 2)),
            hexdec(substr($hex, 3, 2)),
            hexdec(substr($hex, 5, 2)),
        ];

        for ($i = 0; $i < 100; $i++) {
            $rgb = array_map(fn (int $c): int => (int) round($c * 0.92), $rgb);
            $candidate = sprintf('#%02X%02X%02X', $rgb[0], $rgb[1], $rgb[2]);
            if (self::passesOnWhiteText($candidate)) {
                return $candidate;
            }
        }

        return self::DEFAULT;
    }

    private static function luminance(string $hex): float
    {
        $hex = ltrim(self::normalize($hex), '#');
        $channels = [];
        foreach (str_split($hex, 2) as $pair) {
            $value = hexdec($pair) / 255;
            $channels[] = $value <= 0.03928
                ? $value / 12.92
                : (($value + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
