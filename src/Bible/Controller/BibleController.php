<?php

namespace App\Bible\Controller;

use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use App\Bible\Service\BibleReference;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * La Bible : lecture, comparaison de deux traductions, recherche. Pages publiques et gratuites (décision du fondateur,
 * 01/12/2026, docs/ETUDE-bible.md).
 */
#[Route('/bible', name: 'app_bible_')]
final class BibleController extends AbstractController
{
    public function __construct(private readonly BibleLibrary $bible)
    {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $translation = $this->translation($request);
        $books = [];
        foreach (BibleBooks::BOOKS as $code => $b) {
            $books[$b[2]][] = ['code' => $code, 'slug' => $b[0], 'name' => $b[1], 'chapters' => $this->bible->chapterCount($code, $translation)];
        }

        return $this->render('bible/index.html.twig', ['books' => $books, 'translation' => $translation]);
    }

    #[Route('/recherche', name: 'search', methods: ['GET'])]
    public function search(Request $request): Response
    {
        $translation = $this->translation($request);
        $q = mb_substr(trim($request->query->getString('q')), 0, 100);
        // « Jean 3:16 », « Ps 23 » : on va directement au passage
        if ($ref = BibleReference::parse($q)) {
            if ($ref->chapter <= $this->bible->chapterCount($ref->book, $translation)) {
                return $this->redirect($this->chapterUrl($ref, $translation));
            }
        }
        $found = '' !== $q ? $this->bible->search($q, $translation) : ['total' => 0, 'results' => []];

        return $this->render('bible/search.html.twig', ['q' => $q, 'translation' => $translation] + $found);
    }

    #[Route('/a-propos', name: 'about', methods: ['GET'])]
    public function about(): Response
    {
        return $this->render('bible/about.html.twig');
    }

    #[Route('/{livre}', name: 'book', requirements: ['livre' => '[a-z0-9-]+'], methods: ['GET'])]
    public function book(string $livre, Request $request): Response
    {
        $code = BibleBooks::bySlug($livre) ?? throw $this->createNotFoundException('Livre introuvable.');

        return $this->redirectToRoute('app_bible_chapter', ['livre' => $livre, 'chapitre' => 1] + $this->keep($request));
    }

    #[Route('/{livre}/{chapitre}', name: 'chapter', requirements: ['livre' => '[a-z0-9-]+', 'chapitre' => '\d{1,3}'], methods: ['GET'])]
    public function chapter(string $livre, int $chapitre, Request $request): Response
    {
        $code = BibleBooks::bySlug($livre) ?? throw $this->createNotFoundException('Livre introuvable.');
        $translation = $this->translation($request);
        $verses = $this->bible->chapter($translation, $code, $chapitre);
        if (!$verses) {
            throw $this->createNotFoundException('Chapitre introuvable.');
        }
        $compare = $request->query->getString('comparer');
        $compare = BibleLibrary::isTranslation($compare) && $compare !== $translation ? $compare : null;
        $other = $compare ? $this->bible->chapter($compare, $code, $chapitre) : [];
        $selected = BibleReference::parse(BibleBooks::name($code).' '.$chapitre.':'.$request->query->getString('versets'));

        $count = $this->bible->chapterCount($code, $translation);
        $codes = array_keys(BibleBooks::BOOKS);
        $i = array_search($code, $codes, true);
        $previous = $chapitre > 1 ? [$code, $chapitre - 1] : ($i > 0 ? [$codes[$i - 1], $this->bible->chapterCount($codes[$i - 1], $translation)] : null);
        $next = $chapitre < $count ? [$code, $chapitre + 1] : ($i < \count($codes) - 1 ? [$codes[$i + 1], 1] : null);

        $numbers = $compare ? array_values(array_unique([...array_keys($verses), ...array_keys($other)])) : [];
        sort($numbers);

        return $this->render('bible/chapter.html.twig', [
            'code' => $code,
            'slug' => $livre,
            'chapter' => $chapitre,
            'chapterCount' => $count,
            'title' => BibleBooks::chapterLabel($code, $chapitre),
            'translation' => $translation,
            'verses' => $verses,
            'compare' => $compare,
            'other' => $other,
            'numbers' => $numbers,
            'numberingDiffers' => $compare && array_keys($verses) !== array_keys($other),
            'selected' => $selected,
            'previous' => $previous ? ['slug' => BibleBooks::slug($previous[0]), 'chapter' => $previous[1], 'label' => BibleBooks::chapterLabel($previous[0], $previous[1])] : null,
            'next' => $next ? ['slug' => BibleBooks::slug($next[0]), 'chapter' => $next[1], 'label' => BibleBooks::chapterLabel($next[0], $next[1])] : null,
        ]);
    }

    private function translation(Request $request): string
    {
        $t = $request->query->getString('traduction');

        return BibleLibrary::isTranslation($t) ? $t : BibleLibrary::DEFAULT;
    }

    /** @return array<string, string> paramètres gardés d'une page à l'autre */
    private function keep(Request $request): array
    {
        $t = $request->query->getString('traduction');

        return BibleLibrary::isTranslation($t) && BibleLibrary::DEFAULT !== $t ? ['traduction' => $t] : [];
    }

    private function chapterUrl(BibleReference $ref, string $translation): string
    {
        $params = ['livre' => BibleBooks::slug($ref->book), 'chapitre' => $ref->chapter];
        if (BibleLibrary::DEFAULT !== $translation) {
            $params['traduction'] = $translation;
        }
        if ($ref->verses()) {
            $params['versets'] = $ref->verses();
        }

        return $this->generateUrl('app_bible_chapter', $params).($ref->verseStart ? '#v'.$ref->verseStart : '');
    }
}
