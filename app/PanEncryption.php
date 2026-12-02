<?php

declare(strict_types=1);

namespace FirmFlow;

use LogicException;
use RuntimeException;

final class PanEncryption
{
    private const CIPHER = 'aes-256-gcm';

    private const NONCE_BYTES = 12;

    private const TAG_BYTES = 16;

    public function __construct(private readonly string $secret) {}

    public function encrypt(string $pan): string
    {
        if ($pan === '') {
            return '';
        }

        $nonce = random_bytes(self::NONCE_BYTES);
        $ciphertext = openssl_encrypt(
            $this->normalize($pan),
            self::CIPHER,
            $this->key(),
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            tag_length: self::TAG_BYTES,
        );

        if ($ciphertext === false) {
            throw new RuntimeException('PAN encryption failed.');
        }

        return strtr(base64_encode($nonce.$ciphertext.$tag), '+/', '-_');
    }

    public function decrypt(string $encoded): string
    {
        $payload = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($payload === false || strlen($payload) < self::NONCE_BYTES + self::TAG_BYTES) {
            return '';
        }

        return openssl_decrypt(
            substr($payload, self::NONCE_BYTES, -self::TAG_BYTES),
            self::CIPHER,
            $this->key(),
            OPENSSL_RAW_DATA,
            substr($payload, 0, self::NONCE_BYTES),
            substr($payload, -self::TAG_BYTES),
        ) ?: '';
    }

    public function blindIndex(string $pan): string
    {
        if ($pan === '') {
            return '';
        }

        $indexKey = hash('sha256', $this->key().'|firmflow-pan-blind-index', true);

        return hash_hmac('sha256', $this->normalize($pan), $indexKey);
    }

    public function mask(string $pan): string
    {
        return strlen($pan) === 10 ? 'XXXXX'.substr($pan, 5, 4).'X' : $pan;
    }

    private function key(): string
    {
        $secret = $this->secret;
        if (!preg_match('/\A[a-f0-9]{64}\z/i', $secret)) {
            throw new LogicException('A PAN encryption key is required.');
        }

        return hash('sha256', $secret, true);
    }

    private function normalize(string $pan): string
    {
        return strtoupper(trim($pan));
    }
}
