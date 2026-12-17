<?php

namespace App\Support;

final class PasswordMask
{
    /** "Soleil2019!" -> "S••••••••!" — enough to recognise it, not to reuse it. */
    public static function mask(string $password): string
    {
        $length = mb_strlen($password);
        if ($length <= 2) {
            return str_repeat('•', max(1, $length));
        }

        return mb_substr($password, 0, 1).str_repeat('•', $length - 2).mb_substr($password, -1);
    }
}
