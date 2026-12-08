<?php

namespace App\Tests\Livres;

use App\Livres\Service\Isbn;
use PHPUnit\Framework\TestCase;

/** « Mes livres » : le numéro ISBN (code-barres) est contrôlé et ramené à 13 chiffres. */
class IsbnTest extends TestCase
{
    public function testValidIsbn13WithDashesAndSpaces(): void
    {
        $this->assertSame('9782070612758', Isbn::normalize('978-2-07-061275-8'));
        $this->assertSame('9782070612758', Isbn::normalize(' 978 2070612758 '));
    }

    public function testIsbn10IsConvertedTo13(): void
    {
        $this->assertSame('9780306406157', Isbn::normalize('0-306-40615-2'));
        $this->assertSame('9780804429573', Isbn::normalize('080442957X'));
    }

    public function testWrongCheckDigitOrNotABookIsRefused(): void
    {
        $this->assertNull(Isbn::normalize('9782070612759'));
        $this->assertNull(Isbn::normalize('0306406153'));
        $this->assertNull(Isbn::normalize('3017620402135')); // code-barres d'un produit, pas d'un livre
        $this->assertNull(Isbn::normalize(''));
        $this->assertNull(Isbn::normalize(null));
        $this->assertNull(Isbn::normalize('Le Petit Prince'));
    }
}
