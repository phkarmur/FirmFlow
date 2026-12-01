<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class ClientIdentifiers
{
    private const PAN_FORMAT = '/\A[A-Z]{5}[0-9]{4}[A-Z]\z/';

    private const GSTIN_ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    private const TYPES = [
        'individual' => 'P', 'company' => 'C', 'partnership' => 'F', 'llp' => 'F',
        'huf' => 'H', 'trust' => 'T', 'aop' => 'A',
    ];

    public function isPan(string $value): bool
    {
        return preg_match(self::PAN_FORMAT, strtoupper(trim($value))) === 1;
    }

    public function pan(#[\SensitiveParameter] string $value): string
    {
        $pan = strtoupper(trim($value));
        if ($pan !== '' && ! $this->isPan($pan)) {
            throw ValidationException::withMessages(['pan' => 'Invalid PAN format. Must be 5 letters, 4 digits, 1 letter (e.g. ABCDE1234F).']);
        }

        return $pan;
    }

    public function gstin(string $value, #[\SensitiveParameter] string $pan = ''): string
    {
        $gstin = strtoupper(trim($value));
        if ($gstin === '') {
            return '';
        }
        if (! preg_match('/\A[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]\z/', $gstin)) {
            throw ValidationException::withMessages(['gstin' => 'Invalid GSTIN format. Must be 15 characters according to standard GSTIN rules.']);
        }

        $state = (int) substr($gstin, 0, 2);
        if ($state < 1 || $state > 38) {
            throw ValidationException::withMessages(['gstin' => 'Invalid GSTIN state code. Must be between 01 and 38.']);
        }

        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $product = strpos(self::GSTIN_ALPHABET, $gstin[$i]) * (1 + $i % 2);
            $sum += intdiv($product, 36) + $product % 36;
        }
        $expected = self::GSTIN_ALPHABET[(36 - $sum % 36) % 36];
        if ($gstin[14] !== $expected) {
            throw ValidationException::withMessages(['gstin' => "Invalid GSTIN checksum: the last character should be {$expected}. Please check the number."]);
        }
        if ($pan !== '' && substr($gstin, 2, 10) !== $pan) {
            throw ValidationException::withMessages(['gstin' => 'GSTIN contains a PAN that does not match the client PAN.']);
        }

        return $gstin;
    }

    public function warning(#[\SensitiveParameter] string $pan, string $type): ?string
    {
        $character = $pan[3] ?? null;
        $expected = self::TYPES[$type] ?? null;

        return $character && $expected && $character !== $expected
            ? "Warning: PAN 4th character '{$character}' does not match client type '{$type}' (expected '{$expected}')."
            : null;
    }
}
