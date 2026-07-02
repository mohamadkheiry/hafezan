<?php

namespace App\Core;

class PasswordHasher
{
    public static function hash($plain)
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($plain, PASSWORD_ARGON2ID);
        }
        return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verify($plain, $hash)
    {
        return password_verify($plain, $hash);
    }

    public static function needsRehash($hash)
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_needs_rehash($hash, PASSWORD_ARGON2ID);
        }
        return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * قوانین حداقل امنیت رمز عبور: حداقل ۸ کاراکتر، شامل حرف و عدد.
     */
    public static function validateStrength($plain)
    {
        $errors = [];
        if (mb_strlen($plain) < 8) {
            $errors[] = 'رمز عبور باید حداقل ۸ کاراکتر باشد.';
        }
        if (!preg_match('/[A-Za-z]/', $plain)) {
            $errors[] = 'رمز عبور باید حداقل یک حرف انگلیسی داشته باشد.';
        }
        if (!preg_match('/[0-9]/', $plain)) {
            $errors[] = 'رمز عبور باید حداقل یک عدد داشته باشد.';
        }
        return $errors;
    }
}
