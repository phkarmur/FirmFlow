<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

final class AccountPasswords
{
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$VE8vdHFUazgwQXg4U0I2ag$0act2FZMaRsUHXPoUTcGYktGgWqJ8/GnADIPMKpKyGg';

    private static ?array $common = null;

    public function make(#[SensitiveParameter] string $password): string
    {
        return Hash::driver('argon2id')->make($password);
    }

    public function matches(#[SensitiveParameter] string $password, #[SensitiveParameter] ?string $hash): bool
    {
        if (str_starts_with($hash ?? '', 'argon2$')) {
            return password_verify($password, substr($hash, strlen('argon2')));
        }

        if (preg_match('/\A(pbkdf2_sha256|pbkdf2_sha1)\$(\d{1,8})\$([^$]+)\$([^$]+)\z/', $hash ?? '', $parts)) {
            $iterations = (int) $parts[2];
            if ($iterations < 1 || $iterations > 5_000_000) {
                return false;
            }

            $algorithm = $parts[1] === 'pbkdf2_sha256' ? 'sha256' : 'sha1';
            $digest = hash_pbkdf2($algorithm, $password, $parts[3], $iterations, 0, true);

            return hash_equals($parts[4], base64_encode($digest));
        }

        if (! str_starts_with($hash ?? '', '$argon2id$')) {
            password_verify($password, self::DUMMY_HASH);

            return false;
        }

        return password_verify($password, $hash);
    }

    public function needsRehash(#[SensitiveParameter] string $hash): bool
    {
        return ! str_starts_with($hash, '$argon2id$') || Hash::driver('argon2id')->needsRehash($hash);
    }

    public function verifySession(User $user, mixed $fingerprint): bool
    {
        return is_string($fingerprint) && hash_equals($this->sessionFingerprint($user), $fingerprint);
    }

    public function sessionFingerprint(User $user): string
    {
        return hash_hmac('sha256', $user->getAuthPassword(), config('app.key'));
    }

    public function errors(#[SensitiveParameter] string $password, string $email): array
    {
        $errors = [];
        if (mb_strlen($password) > 4096) {
            return ['This password is too long.'];
        }

        $lower = mb_strtolower($password);
        foreach ([...preg_split('/\W+/u', mb_strtolower($email), -1, PREG_SPLIT_NO_EMPTY), mb_strtolower($email)] as $part) {
            similar_text($lower, $part, $similarity);
            if ($similarity >= 70) {
                $errors[] = 'The password is too similar to the email.';

                break;
            }
        }
        if (mb_strlen($password) < 10) {
            $errors[] = 'This password is too short. It must contain at least 10 characters.';
        }

        self::$common ??= array_fill_keys(
            preg_split('/\R/u', trim(gzdecode(file_get_contents(resource_path('data/django/common-passwords.txt.gz'))))),
            true,
        );
        if (isset(self::$common[trim($lower)])) {
            $errors[] = 'This password is too common.';
        }

        if (preg_match('/\A\p{N}+\z/u', $password)) {
            $errors[] = 'This password is entirely numeric.';
        }

        return $errors;
    }
}
