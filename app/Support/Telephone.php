<?php

namespace App\Support;

class Telephone
{
    /** "77 123 45 67" → "771234567" (garde le + initial). */
    public static function normaliser(?string $numero): ?string
    {
        if ($numero === null || trim($numero) === '') {
            return null;
        }

        return preg_replace('/[\s.\-()]/', '', trim($numero));
    }
}
