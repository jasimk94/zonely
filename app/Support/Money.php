<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Exact decimal money arithmetic on integer minor units (no floats, no bcmath dependency).
 * Amounts are 2-decimal strings like "199.00"; rates are decimal strings like "15" or "7.5".
 */
final class Money
{
    /** Parse a decimal string to cents, rounding half away from zero beyond 2 decimals. */
    public static function toCents(string|int|float $value): int
    {
        $v = trim((string) $value);
        if (! preg_match('/^(-)?(\d*)(?:\.(\d*))?$/', $v, $m) || ($m[2] === '' && ($m[3] ?? '') === '')) {
            throw new InvalidArgumentException("Invalid money amount: {$v}");
        }
        $frac = str_pad($m[3] ?? '', 3, '0');
        $cents = (int) ($m[2] === '' ? '0' : $m[2]) * 100 + (int) substr($frac, 0, 2);
        if ((int) $frac[2] >= 5) {
            $cents++;
        }

        return ($m[1] ?? '') === '-' ? -$cents : $cents;
    }

    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function normalize(string|int|float $value): string
    {
        return self::fromCents(self::toCents($value));
    }

    public static function add(string $a, string $b): string
    {
        return self::fromCents(self::toCents($a) + self::toCents($b));
    }

    public static function sub(string $a, string $b): string
    {
        return self::fromCents(self::toCents($a) - self::toCents($b));
    }

    /** -1, 0 or 1. */
    /** Multiplies an amount by a whole number (quantities, years). */
    public static function mul(string $amount, int $times): string
    {
        return self::fromCents(self::toCents($amount) * $times);
    }

    public static function compare(string|int|float $a, string|int|float $b): int
    {
        return self::toCents($a) <=> self::toCents($b);
    }

    /** $amount × $percent / 100, rounded half up to cents. Percent supports up to 4 decimals. */
    public static function percentOf(string $amount, string|int|float $percent): string
    {
        $p = trim((string) $percent);
        if (! preg_match('/^(\d+)(?:\.(\d{0,4})\d*)?$/', $p, $m)) {
            throw new InvalidArgumentException("Invalid percent: {$p}");
        }
        $basisPoints = (int) $m[1] * 10000 + (int) str_pad($m[2] ?? '', 4, '0'); // percent × 10^4
        $num = self::toCents($amount) * $basisPoints;                              // cents × percent × 10^4
        $den = 100 * 10000;
        $q = intdiv(abs($num) * 2 + $den, 2 * $den);                               // round half up

        return self::fromCents($num < 0 ? -$q : $q);
    }
}
