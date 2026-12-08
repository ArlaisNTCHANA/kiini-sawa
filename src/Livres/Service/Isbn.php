<?php

namespace App\Livres\Service;

/**
 * Numéro ISBN : nettoyage et contrôle. Tout est ramené à l'ISBN-13 (celui du code-barres, qui commence par 978 ou 979).
 */
final class Isbn
{
    /** ISBN-13 valide, ou null. Accepte les tirets, les espaces, l'ISBN-10 (avec X final). */
    public static function normalize(?string $raw): ?string
    {
        $digits = strtoupper((string) preg_replace('/[^0-9Xx]/', '', (string) $raw));
        if (10 === \strlen($digits) && self::validIsbn10($digits)) {
            $digits = self::from10('978'.substr($digits, 0, 9));
        }

        return 13 === \strlen($digits) && ctype_digit($digits) && preg_match('/^97[89]/', $digits) && self::checkDigit13(substr($digits, 0, 12)) === $digits[12]
            ? $digits : null;
    }

    private static function validIsbn10(string $d): bool
    {
        if (!preg_match('/^\d{9}[\dX]$/', $d)) {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 10; ++$i) {
            $sum += ('X' === $d[$i] ? 10 : (int) $d[$i]) * (10 - $i);
        }

        return 0 === $sum % 11;
    }

    private static function from10(string $twelve): string
    {
        return $twelve.self::checkDigit13($twelve);
    }

    private static function checkDigit13(string $twelve): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (int) $twelve[$i] * (0 === $i % 2 ? 1 : 3);
        }

        return (string) ((10 - $sum % 10) % 10);
    }
}
