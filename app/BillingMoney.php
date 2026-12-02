<?php

declare(strict_types=1);

namespace FirmFlow;

use DateTimeImmutable;

/**
 * Money helpers for billing. Amounts travel as integer paise inside PHP and as DECIMAL(14,2)
 * rupee strings in MySQL, so no float ever touches a stored amount.
 */
final class BillingMoney
{
    /** Largest amount accepted from a form: ₹99,99,99,99,999.99 fits DECIMAL(14,2). */
    public const MAX_PAISE = 999_999_999_999_99;

    /** "1,234.50", "1234.5", 1234 → paise. Returns null for anything that is not a plain non-negative amount. */
    public static function parse(mixed $value): ?int
    {
        if (is_int($value)) {
            $value = (string) $value;
        } elseif (is_float($value)) {
            $value = number_format($value, 2, '.', '');
        }
        if (!is_string($value)) {
            return null;
        }
        $value = str_replace([',', '₹', ' '], '', trim($value));
        if ($value === '') {
            return 0;
        }
        if (!preg_match('/\A(\d{1,12})(?:\.(\d{0,2}))?\z/', $value, $parts)) {
            return null;
        }
        $paise = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');

        return $paise > self::MAX_PAISE ? null : $paise;
    }

    /** DECIMAL string from MySQL ("-12.30") → paise. */
    public static function fromDb(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        $text = is_float($value) ? number_format($value, 2, '.', '') : (string) $value;
        $negative = str_starts_with($text, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($text, '-+'), 2), 2, '');
        $paise = (int) $whole * 100 + (int) substr(str_pad($fraction, 2, '0'), 0, 2);

        return $negative ? -$paise : $paise;
    }

    /** paise → "1234.50" for MySQL and JSON. */
    public static function toDb(int $paise): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);

        return $sign.intdiv($paise, 100).'.'.str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Indian digit grouping: 12345678 → "1,23,45,678". */
    public static function group(int $rupees): string
    {
        $digits = (string) $rupees;
        if (strlen($digits) <= 3) {
            return $digits;
        }

        return preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($digits, 0, -3)).','.substr($digits, -3);
    }

    /** paise → "₹1,23,456.00" (or without the symbol). */
    public static function format(int $paise, bool $symbol = true): string
    {
        $sign = $paise < 0 ? '-' : '';
        $paise = abs($paise);

        return $sign.($symbol ? '₹' : '').self::group(intdiv($paise, 100)).'.'.str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Amount in words with Indian numbering: "Rupees One Lakh Twenty Three Thousand Four Hundred Fifty Six and Fifty Paise Only". */
    public static function words(int $paise): string
    {
        $paise = abs($paise);
        $rupees = intdiv($paise, 100);
        $cents = $paise % 100;
        $text = 'Rupees '.($rupees === 0 ? 'Zero' : self::spell($rupees));
        if ($cents > 0) {
            $text .= ' and '.self::spell($cents).' Paise';
        }

        return $text.' Only';
    }

    private static function spell(int $number): string
    {
        $parts = [];
        foreach ([[10_000_000, 'Crore'], [100_000, 'Lakh'], [1000, 'Thousand'], [100, 'Hundred']] as [$size, $name]) {
            if ($number >= $size) {
                $count = intdiv($number, $size);
                // Above 99 crore the crore count itself is spelt with Indian numbering ("One Hundred Crore").
                $parts[] = ($size === 10_000_000 ? self::spell($count) : self::belowHundred($count)).' '.$name;
                $number %= $size;
            }
        }
        if ($number > 0) {
            $parts[] = self::belowHundred($number);
        }

        return implode(' ', $parts);
    }

    private static function belowHundred(int $number): string
    {
        static $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
            'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        static $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        if ($number < 20) {
            return $ones[$number];
        }

        return trim($tens[intdiv($number, 10)].' '.$ones[$number % 10]);
    }

    /** Financial year label of a date: "2026-27" (or "2026" when the year starts in January). */
    public static function fyLabel(string $date, int $startMonth): string
    {
        $day = new DateTimeImmutable($date);
        $year = (int) $day->format('Y');
        if ($startMonth <= 1) {
            return (string) $year;
        }
        $start = (int) $day->format('n') >= $startMonth ? $year : $year - 1;

        return $start.'-'.substr((string) ($start + 1), -2);
    }

    /** First and last day of the financial year that holds $date. */
    public static function fyRange(string $date, int $startMonth): array
    {
        $day = new DateTimeImmutable($date);
        $startMonth = max(1, min(12, $startMonth));
        $year = (int) $day->format('Y');
        if ((int) $day->format('n') < $startMonth) {
            $year--;
        }
        $start = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $startMonth));

        return [$start->format('Y-m-d'), $start->modify('+1 year -1 day')->format('Y-m-d')];
    }

    /** GST tax split in paise for a taxable value: [cgst, sgst, igst]. Rate is in hundredths of a percent (1800 = 18%). */
    public static function tax(int $taxable, int $rateHundredths, string $mode): array
    {
        if ($mode === 'none' || $taxable <= 0 || $rateHundredths <= 0) {
            return [0, 0, 0];
        }
        if ($mode === 'inter') {
            return [0, 0, self::share($taxable, $rateHundredths)];
        }
        // Half the rate each for CGST and SGST, rounded per head so the two always match.
        $half = self::share($taxable, $rateHundredths, 2);

        return [$half, $half, 0];
    }

    private static function share(int $amount, int $rateHundredths, int $divisor = 1): int
    {
        $numerator = $amount * $rateHundredths;
        $denominator = 10000 * $divisor;

        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }

    /** "18.00" → 1800. */
    public static function rateHundredths(string|int|float|null $rate): int
    {
        return self::fromDb($rate);
    }

    /** Indian GST state codes (first two GSTIN digits). */
    public const STATES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand',
        '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya',
        '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
        '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh', '97' => 'Other Territory',
    ];

    public static function stateName(string $code): string
    {
        return $code === '' ? '' : (self::STATES[$code] ?? $code).' ('.$code.')';
    }
}
