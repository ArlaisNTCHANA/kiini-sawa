<?php

namespace App\Tests\Methode;

use App\Methode\Service\BookFigures;
use PHPUnit\Framework\TestCase;

/**
 * Les schémas interactifs reprennent le livre mot pour mot : chaque phrase doit figurer dans le chapitre source.
 * Même surveillance pour les quelques phrases du livre recopiées ailleurs, trop courtes pour être des extraits nommés
 * (le livre, source unique, étape 3 du 04/12/2026) : si le livre change, ce test dit où reporter la correction.
 */
class BookFiguresTest extends TestCase
{
    /** Fichier de l'application => phrases recopiées du livre (hors versets bibliques et extraits nommés). */
    private const COPIED = [
        'templates/bilan/season.html.twig' => ['L\'accomplissement ne vient pas en saison de préparation. Mais il ne vient jamais sans elle.'],
        'templates/feedback/index.html.twig' => ['Choisis des personnes qui t\'aiment assez pour te dire la vérité, et qui t\'ont vu agir.'],
        'templates/plan_d_intendance/index.html.twig' => [
            'Toutes demandent de mieux gérer ce qui est déjà là.',
            'Le maître cherche la fidélité, et sa parole finale est une invitation : « entre dans la joie de ton maître. »',
        ],
        'content/academie/de-la-productivite-a-la-fecondite.yaml' => ['Derrière chaque vie qui porte du fruit, regarde bien. Tu trouveras un mentor, un conjoint fidèle, une communauté qui a cru, un ami qui a encouragé dans les moments de doute.'],
    ];

    public function testOtherCopiedPhrasesAreStillTheBooksText(): void
    {
        $root = \dirname(__DIR__, 2);
        $book = self::norm(implode("\n", array_map('file_get_contents', glob($root.'/content/livre/CHAP_*.md'))));
        foreach (self::COPIED as $file => $phrases) {
            $app = self::norm((string) file_get_contents($root.'/'.$file));
            foreach ($phrases as $phrase) {
                $n = self::norm($phrase);
                $this->assertStringContainsString($n, $app, "« $phrase » n'est plus dans $file : retirer la ligne de COPIED");
                $this->assertStringContainsString($n, $book, "Le livre a changé : reporter la nouvelle version de « $phrase » dans $file");
            }
        }
    }

    private static function norm(string $s): string
    {
        $s = mb_strtolower(str_replace(['’', '**', '*', '\\'], ["'", '', '', ''], $s));
        $s = preg_replace('/[«»"“”]/u', '', $s);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    public function testEveryFigureHasItsItems(): void
    {
        foreach (BookFigures::FIGURES as $name => $fig) {
            $data = BookFigures::get($name);
            $this->assertGreaterThanOrEqual(3, \count($data['items']), $name);
            $keys = array_column($data['items'], 'key');
            $this->assertSame($keys, array_unique($keys), $name.' : clés en double');
            foreach ($data['items'] as $i) {
                $this->assertNotSame('', $i['summary'], $name);
                $this->assertNotEmpty($i['lines'], $name.' '.$i['key']);
            }
        }
        $this->assertNull(BookFigures::get('fig_inconnue'));
    }

    public function testTheTextIsTheBooksText(): void
    {
        foreach (BookFigures::FIGURES as $name => $fig) {
            $book = self::norm((string) file_get_contents(\dirname(__DIR__, 2).'/content/livre/'.$fig['chapter'].'.md'));
            foreach (BookFigures::get($name)['items'] as $i) {
                $texts = [$i['summary'], ...array_column($i['lines'], 1)];
                foreach ($texts as $t) {
                    foreach (preg_split('/(?<=[.;?!])\s+/u', $t) as $part) {
                        $n = rtrim(self::norm($part), '.;?! ');
                        if (mb_strlen($n) >= 12) {
                            $this->assertStringContainsString($n, $book, $name.' '.$i['key'].' : « '.$part.' » ne figure pas dans '.$fig['chapter']);
                        }
                    }
                }
            }
        }
    }
}
