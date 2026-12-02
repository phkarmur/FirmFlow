<?php

declare(strict_types=1);

namespace FirmFlow;

final class Passwords
{
    public const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$VE8vdHFUazgwQXg4U0I2ag$0act2FZMaRsUHXPoUTcGYktGgWqJ8/GnADIPMKpKyGg';

    public static function errors(#[\SensitiveParameter] string $password, string $email): array
    {
        if (mb_strlen($password) > 4096) {
            return ['This password is too long.'];
        }

        $errors = [];
        $lower = mb_strtolower($password);
        foreach ([...preg_split('/\W+/u', mb_strtolower($email), flags: PREG_SPLIT_NO_EMPTY), mb_strtolower($email)] as $part) {
            similar_text($lower, $part, $similarity);
            if ($similarity >= 70) {
                $errors[] = 'The password is too similar to the email.';
                break;
            }
        }
        if (mb_strlen($password) < 10) {
            $errors[] = 'This password is too short. It must contain at least 10 characters.';
        }

        $list = dirname(__DIR__).'/data/common-passwords.txt.gz';
        $common = gzdecode(file_get_contents($list));
        if ($common === false) {
            throw new \RuntimeException('Cannot read the common password list.');
        }
        if (in_array(trim($lower), preg_split('/\R/u', trim($common)), true)) {
            $errors[] = 'This password is too common.';
        }
        if (preg_match('/\A\p{N}+\z/u', $password)) {
            $errors[] = 'This password is entirely numeric.';
        }

        return $errors;
    }
}
