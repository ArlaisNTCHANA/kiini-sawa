<?php

namespace App\Bible\Controller;

use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use App\Bible\Service\BibleReference;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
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
    public const PASSAGE_MAX = 20;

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

        return $this->render('bible/index.html.twig', ['books' => $books, 'translation' => $translation, 'outline' => $this->bible->outline($translation)]);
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

    /**
     * Le texte d'un passage, pour la petite fenêtre qui s'ouvre sur une référence cliquée ailleurs dans le site
     * (script /bible/liens.js). 20 versets au plus.
     */
    #[Route('/passage', name: 'passage', methods: ['GET'])]
    public function passage(Request $request): JsonResponse
    {
        $translation = $this->translation($request);
        $ref = BibleReference::parse(mb_substr($request->query->getString('ref'), 0, 60));
        $verses = $ref ? $this->bible->passage($ref, $translation) : [];
        if (!$verses) {
            return new JsonResponse(['error' => 'Passage introuvable.'], 404);
        }
        $list = [];
        foreach (\array_slice($verses, 0, self::PASSAGE_MAX, true) as $n => $text) {
            $list[] = [$n, $text];
        }
        $response = new JsonResponse([
            'label' => $ref->label(),
            'url' => $this->chapterUrl($ref, $translation),
            'translation' => BibleLibrary::TRANSLATIONS[$translation][0],
            'lang' => BibleLibrary::TRANSLATIONS[$translation][4],
            'verses' => $list,
            'more' => \count($verses) > self::PASSAGE_MAX,
        ]);
        $response->setPublic();
        $response->setMaxAge(86400);

        return $response;
    }

    /** Le script qui rend les références cliquables dans tout le site (noms des livres compris). */
    #[Route('/liens.js', name: 'links_js', methods: ['GET'])]
    public function linksScript(): Response
    {
        $aliases = [];
        foreach (BibleBooks::BOOKS as $code => $b) {
            foreach ([$b[1], ...$b[3]] as $alias) {
                $aliases[BibleBooks::fold($alias)] = $code;
            }
        }
        $books = [];
        foreach (BibleBooks::BOOKS as $code => $b) {
            // [slug, nom, nom replié, référence sans verset acceptée, livre d'un seul chapitre]
            $books[$code] = [$b[0], $b[1], BibleBooks::fold($b[1]), !\in_array($code, BibleBooks::AMBIGUOUS, true), \in_array($code, BibleBooks::SINGLE_CHAPTER, true)];
        }
        $response = $this->render('bible/liens.js.twig', ['aliases' => $aliases, 'books' => $books, 'names' => self::linkNames()]);
        $response->headers->set('Content-Type', 'application/javascript; charset=UTF-8');
        $response->setPublic();
        $response->setMaxAge(86400);

        return $response;
    }

    /**
     * Formes reconnues dans les textes : noms complets (avec et sans accents) et abréviations usuelles, toujours avec une
     * majuscule (« Jean 3:16 », « 1 Co 13:4 », « Ps 23:1 ») pour ne pas confondre « est 3:1 » avec Esther.
     *
     * @return list<string>
     */
    public static function linkNames(): array
    {
        $names = ['Psaume'];
        foreach (BibleBooks::BOOKS as $b) {
            $names[] = $b[1];
            $names[] = preg_replace_callback('/^(\\d )?([a-z])/', fn ($m) => $m[1].strtoupper($m[2]), BibleBooks::plain($b[1]));
            foreach ($b[3] as $abbr) {
                if (mb_strlen(preg_replace('/^\d /', '', $abbr)) >= 2 && !str_contains($abbr, 'apotres')) {
                    $names[] = preg_replace_callback('/(^|\d )([a-z])/', fn ($m) => $m[1].strtoupper($m[2]), $abbr);
                }
            }
        }
        $names = array_values(array_unique($names));
        usort($names, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        return $names;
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
            'outline' => $this->bible->outline($translation),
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
