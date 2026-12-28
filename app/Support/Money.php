<?php

namespace App\Support;

final class Money
{
    public static function peso(int $centavos): string
    {
        return '₱'.self::decimal($centavos, ',');
    }

    public static function decimal(int $centavos, string $thousands = ''): string
    {
        return number_format(intdiv($centavos, 100), 0, '.', $thousands).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Parses "1,500.50" without floating point. Returns null when the text is not a valid amount. */
    public static function parse(string $text): ?int
    {
        $text = str_replace([',', '₱', ' '], '', trim($text));
        if (! preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/', $text, $m)) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
