<?php

namespace App\Support;

/**
 * Neutralises spreadsheet formula injection in exported CSV cells.
 * Cells that would be evaluated as formulas (=, +, -, @) are prefixed
 * with a single quote so spreadsheet apps treat them as text.
 */
class CsvFormula
{
    public static function cell(mixed $value): string
    {
        $value = (string) $value;

        if (preg_match('/^[\t\r\n ]*[=+\-@]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
