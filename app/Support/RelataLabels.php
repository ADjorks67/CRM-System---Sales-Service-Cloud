<?php

namespace App\Support;

final class RelataLabels
{
    /**
     * @return array<string, string>
     */
    public static function colours(): array
    {
        return [
            'full_colour' => 'Full colour',
            'black_white' => 'Black and white',
            'not_sure' => 'Not sure',
            'other' => 'Other',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function sides(): array
    {
        return [
            'single' => 'One side',
            'double' => 'Both sides',
            'not_sure' => 'Not sure',
            'other' => 'Other',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function sizes(): array
    {
        return [
            'a4' => 'A4',
            'a3' => 'A3',
            'a5' => 'A5',
            'a2' => 'A2',
            'letter' => 'Letter',
            'business_card' => 'Business card',
            'custom' => 'Custom size',
            'not_sure' => 'Not sure',
            'other' => 'Other',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function materials(): array
    {
        return [
            'bond' => 'Bond paper',
            'glossy' => 'Glossy paper',
            'matte' => 'Matte paper',
            'cardstock' => 'Card stock',
            'vinyl' => 'Vinyl',
            'not_sure' => 'Not sure',
            'other' => 'Other',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function finishing(): array
    {
        return [
            'none' => 'None',
            'laminate' => 'Laminate',
            'trim' => 'Trim',
            'fold' => 'Fold',
            'staple' => 'Staple',
            'not_sure' => 'Not sure',
            'other' => 'Other',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function jobTypes(): array
    {
        return [
            'document_printing' => 'Document printing',
            'photocopy' => 'Photocopying',
            'business_cards' => 'Business cards',
            'flyers' => 'Flyers',
            'banner' => 'Banner or poster',
            'tshirt' => 'T-shirt printing',
            'invitations' => 'Invitations',
            'design' => 'Graphic design',
            'other' => 'Other',
        ];
    }

    public static function label(string $group, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $map = match ($group) {
            'colour', 'color' => self::colours(),
            'sides' => self::sides(),
            'size' => self::sizes(),
            'material', 'paper_type' => self::materials(),
            'finishing' => self::finishing(),
            'job_type' => self::jobTypes(),
            default => [],
        };

        return $map[$value] ?? str_replace('_', ' ', ucfirst($value));
    }

    public static function money(?float $amount): string
    {
        if ($amount === null) {
            return 'Not set';
        }

        return 'GH₵'.number_format($amount, 2);
    }
}
