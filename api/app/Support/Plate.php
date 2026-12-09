<?php

namespace App\Support;

/** Normalisasi plat nomor Indonesia: "b1234xy" → "B 1234 XY". */
final class Plate
{
    public static function normalize(string $raw): ?string
    {
        $s = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $raw));
        if (! preg_match('/^([A-Z]{1,2})(\d{1,4})([A-Z]{0,3})$/', $s, $m)) {
            return null;
        }

        return trim("{$m[1]} {$m[2]} {$m[3]}");
    }
}
