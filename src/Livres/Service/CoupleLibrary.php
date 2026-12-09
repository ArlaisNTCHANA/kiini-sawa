<?php

namespace App\Livres\Service;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Livres\Entity\Book;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Notre bibliothèque » (lot C, 10/12/2026) : les livres des deux conjoints réunis. Chacun voit toujours tous ses
 * livres ; ceux de l'autre seulement s'il montre toute sa bibliothèque (Couple::sharesLibrary, éteint au départ), sinon
 * seulement ceux qu'il a partagés un par un (« Nous lisons »). Titre, auteur, couverture, statut, « Prêté à » ; jamais
 * les notes, citations ni la fiche de fin de lecture.
 */
final class CoupleLibrary
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Ce livre peut-il être vu par ce conjoint dans « Notre bibliothèque » ? */
    public function canSee(Couple $couple, User $viewer, Book $book): bool
    {
        $owner = $book->getUser();
        if ($owner === $viewer) {
            return true;
        }

        return null !== $owner && $couple->partnerOf($viewer) === $owner
            && ($couple->sharesLibrary($owner) || $book->isSharedWithCouple());
    }

    /**
     * Les livres vus par ce conjoint, regroupés : un même livre (même ISBN, sinon même titre et même auteur) n'apparaît
     * qu'une fois, avec chacun de ses exemplaires.
     *
     * @return list<array{key: string, title: string, author: ?string, cover: ?Book, copies: list<Book>, mine: bool, theirs: bool, together: bool}>
     */
    public function shelves(Couple $couple, User $viewer): array
    {
        $spouse = $couple->partnerOf($viewer);
        $books = $this->em->getRepository(Book::class)->findBy(['user' => $viewer]);
        if (null !== $spouse) {
            $criteria = ['user' => $spouse];
            if (!$couple->sharesLibrary($spouse)) {
                $criteria['sharedWithCouple'] = true;
            }
            $books = array_merge($books, $this->em->getRepository(Book::class)->findBy($criteria));
        }

        // Un même livre : même ISBN, ou même titre et même auteur (un exemplaire ajouté à la main n'a souvent pas
        // d'ISBN) ; un auteur manquant d'un côté ne sépare pas deux livres de même titre
        $parent = array_keys($books);
        $find = static function (int $i) use (&$parent): int {
            while ($parent[$i] !== $i) {
                $i = $parent[$i] = $parent[$parent[$i]];
            }

            return $i;
        };
        $seen = [];
        $withAuthor = [];
        foreach ($books as $i => $book) {
            $title = self::fold($book->getTitle());
            $author = self::fold((string) $book->getAuthor());
            $keys = ['t:'.$title.'|'.$author];
            if ($book->getIsbn()) {
                $keys[] = 'i:'.$book->getIsbn();
            }
            if ('' === $author) {
                $keys[] = 't0:'.$title;
            } else {
                $withAuthor[$title] ??= $i;
            }
            foreach ($keys as $k) {
                if (isset($seen[$k])) {
                    $parent[$find($i)] = $find($seen[$k]);
                } else {
                    $seen[$k] = $i;
                }
            }
        }
        // Un livre sans auteur rejoint le premier livre de même titre qui en a un (jamais deux auteurs différents)
        foreach ($seen as $k => $i) {
            if (str_starts_with($k, 't0:') && isset($withAuthor[substr($k, 3)])) {
                $parent[$find($i)] = $find($withAuthor[substr($k, 3)]);
            }
        }

        $groups = [];
        foreach ($books as $i => $book) {
            $root = $find($i);
            $groups[$root] ??= ['key' => 'g'.$books[$root]->getId(), 'title' => $book->getTitle(), 'author' => $book->getAuthor(), 'cover' => null,
                'copies' => [], 'mine' => false, 'theirs' => false, 'together' => false];
            $g = &$groups[$root];
            $g['copies'][] = $book;
            $g['cover'] ??= $book->getCover() ? $book : null;
            $g['author'] ??= $book->getAuthor();
            $g[$book->getUser() === $viewer ? 'mine' : 'theirs'] = true;
            $g['together'] = $g['together'] || $book->isTogether();
            unset($g);
        }
        $groups = array_values($groups);
        usort($groups, static fn ($a, $b) => strcoll(self::fold($a['title']), self::fold($b['title'])));

        return $groups;
    }

    /**
     * Les exemplaires du même livre que celui-ci, parmi ceux que ce conjoint voit (lui compris).
     *
     * @return list<Book>
     */
    public function copiesOf(Couple $couple, User $viewer, Book $book): array
    {
        foreach ($this->shelves($couple, $viewer) as $g) {
            if (\in_array($book, $g['copies'], true)) {
                return $g['copies'];
            }
        }

        return [$book];
    }

    private static function fold(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $ascii = \function_exists('transliterator_transliterate') ? transliterator_transliterate('Any-Latin; Latin-ASCII', $text) : false;
        $text = false !== $ascii ? $ascii : $text;

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }
}
