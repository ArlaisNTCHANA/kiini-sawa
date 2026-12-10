<?php

namespace App\Livres\Controller;

use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Livres\Entity\Book;
use App\Livres\Entity\BookTag;
use App\Livres\Repository\BookActionRepository;
use App\Livres\Repository\BookNoteRepository;
use App\Livres\Repository\BookRepository;
use App\Livres\Service\BookLookup;
use App\Livres\Service\CoverStore;
use App\Livres\Service\Isbn;
use App\Livres\Service\Library;
use App\Livres\Service\PlanGoals;
use App\PlanDeVie\Service\PlanCatalog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * « Mes livres » (décision du fondateur, 08/12/2026) : bibliothèque personnelle, notes, citations, actions reliées aux
 * six plans, fiche de fin de lecture. Réservé à PRO. Accès par le menu du compte (en haut à droite).
 * Sur le site, on ajoute un livre en tapant son titre ou son ISBN ; la caméra (code-barres, photo) est dans l'application.
 */
#[Route('/mes-livres', name: 'app_livres')]
#[IsGranted('ROLE_USER')]
class LivresController extends AbstractController
{
    public function __construct(
        private readonly BookRepository $books,
        private readonly BookNoteRepository $notes,
        private readonly BookActionRepository $actions,
        private readonly Library $library,
        private readonly PlanGoals $goals,
        private readonly BookLookup $lookup,
        private readonly Entitlements $entitlements,
        private readonly EntityManagerInterface $em,
        private readonly \App\Livres\Service\ReadingNews $news,
        private readonly \App\Couple\Service\CoupleService $couples,
    ) {
    }

    /** Plusieurs livres d'un coup : nombre de numéros ISBN traités par envoi. */
    private const BULK_MAX = 20;
    /** Durée au-delà de laquelle un ajout groupé s'arrête de chercher (les numéros restants sont gardés). */
    public const BULK_SECONDS = 20;

    #[Route('', name: '', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->pro();
        $status = $request->query->getString('statut') ?: null;
        $tag = $request->query->getInt('etiquette') ?: null;
        $plan = isset(PlanCatalog::PLANS[$request->query->getString('plan')]) ? $request->query->getString('plan') : null;
        $status = null !== $status && isset(Book::STATUSES[$status]) ? $status : null;
        $q = mb_substr(trim($request->query->getString('q')), 0, 100);
        $sort = isset(BookRepository::SORTS[$request->query->getString('tri')]) ? $request->query->getString('tri') : 'recent';

        return $this->render('livres/index.html.twig', [
            'books' => $this->books->library($user, $status, $tag, $plan, $q, $sort),
            'counts' => $this->books->countByStatus($user),
            'tags' => $this->library->tags($user),
            // Filtres cumulables (09/12/2026) : chaque lien garde les autres
            'filters' => ['statut' => $status, 'etiquette' => $tag, 'plan' => $plan, 'q' => '' !== $q ? $q : null, 'tri' => 'recent' !== $sort ? $sort : null],
            'statuses' => Book::STATUSES,
            'plans' => PlanCatalog::PLANS,
            'sorts' => BookRepository::SORTS,
            'spouse' => $this->spouse($user),
        ]);
    }

    /** Ajouter un livre : recherche par titre ou par ISBN, puis fiche à vérifier ; ou saisie à la main. */
    #[Route('/ajouter', name: '_add', methods: ['GET'])]
    public function add(Request $request): Response
    {
        $user = $this->pro();
        $q = trim($request->query->getString('q'));
        $results = [];
        $isbnFound = null;
        $limited = false;
        if ('' !== $q) {
            if (!$this->lookup->allow((int) $user->getId())) {
                $limited = true;
            } elseif (null !== Isbn::normalize($q)) {
                $isbnFound = $this->lookup->byIsbn($q);
                if (null !== $isbnFound) {
                    $dup = $this->library->duplicateOf($user, ['title' => $isbnFound['title'], 'author' => $isbnFound['author'], 'isbn' => $isbnFound['isbn']]);
                    $isbnFound['existingId'] = $dup?->getId();
                }
            } else {
                $results = $this->lookup->search($q);
                foreach ($results as &$r) {
                    $dup = $this->library->duplicateOf($user, ['title' => $r['title'], 'author' => $r['author'], 'isbn' => $r['isbn'] ?? null]);
                    $r['existingId'] = $dup?->getId();
                }
                unset($r);
            }
        }

        return $this->render('livres/add.html.twig', [
            'q' => $q,
            'results' => $results,
            'isbnFound' => $isbnFound,
            'isbnSearched' => '' !== $q && null !== Isbn::normalize($q),
            'limited' => $limited,
            'statuses' => Book::STATUSES,
            'tags' => $this->library->tags($user),
            // Numéros restés en attente d'un ajout groupé (limite atteinte), remis dans la liste
            'pendingIsbns' => trim(mb_substr((string) preg_replace('/[^0-9Xx ]/', '', $request->query->getString('isbns')), 0, 600)),
        ]);
    }

    /** Aperçu JSON en direct d'un code-barres scanné (10/12/2026) : affiche couverture, titre, auteur ou doublon sous la caméra. */
    #[Route('/apercu-isbn/{isbn}', name: '_isbn_preview', requirements: ['isbn' => '[0-9Xx\-]{10,17}'], methods: ['GET'])]
    public function isbnPreview(string $isbn, Request $request): Response
    {
        $user = $this->pro();
        // Libère le verrou de session avant l'appel réseau externe (Open Library / BnF) pour éviter de bloquer les autres requêtes.
        if ($request->hasSession() && $request->getSession()->isStarted()) {
            $request->getSession()->save();
        }
        $norm = Isbn::normalize($isbn);
        if (null === $norm) {
            return $this->json(['found' => false, 'invalid' => true], 400);
        }
        $existing = $this->library->duplicateOf($user, ['title' => '', 'author' => '', 'isbn' => $norm]);
        if (null !== $existing) {
            return $this->json([
                'found' => true,
                'duplicate' => true,
                'isbn' => $norm,
                'bookId' => $existing->getId(),
                'bookUrl' => $this->generateUrl('app_livres_show', ['id' => $existing->getId()]),
                'title' => $existing->getTitle(),
                'author' => $existing->getAuthor(),
                'coverUrl' => $existing->getCover() ? $this->generateUrl('app_livres_cover', ['name' => $existing->getCover()]) : null,
            ]);
        }
        if (!$this->lookup->isKnown($norm) && !$this->lookup->allow((int) $user->getId())) {
            return $this->json(['found' => false, 'limited' => true, 'isbn' => $norm], 429);
        }
        $card = $this->lookup->byIsbn($norm);
        if (null === $card) {
            // Une base n'a pas répondu : « pas encore vérifié », pas « introuvable » (il sera cherché de nouveau à l'ajout)
            return $this->json(['found' => false, 'isbn' => $norm] + ($this->lookup->wasIncomplete() ? ['limited' => true, 'slow' => true] : []));
        }
        $dupByTitle = $this->library->duplicateOf($user, ['title' => $card['title'], 'author' => $card['author']]);

        return $this->json([
            'found' => true,
            'duplicate' => null !== $dupByTitle,
            'isbn' => $norm,
            'bookId' => $dupByTitle?->getId(),
            'bookUrl' => null !== $dupByTitle ? $this->generateUrl('app_livres_show', ['id' => $dupByTitle->getId()]) : null,
            'title' => $card['title'],
            'author' => $card['author'],
            'publisher' => $card['publisher'],
            'year' => $card['year'],
            'pages' => $card['pages'] ?? null,
            'coverUrl' => !empty($card['cover']) ? $this->generateUrl('app_livres_cover', ['name' => $card['cover']]) : null,
        ]);
    }

    #[Route('/ajouter', name: '_create', methods: ['POST'])]
    public function create(Request $request): RedirectResponse
    {
        $user = $this->pro();
        if ($expired = $this->expired($request, 'app_livres_add')) {
            return $expired;
        }
        $form = $request->request;
        // Livre choisi dans les résultats (09/12/2026) : la fiche de son ISBN donne l'éditeur de cette édition-là
        // (la recherche mêle ceux de toutes les traductions) et, souvent, la couverture
        $publisher = $form->getString('publisher');
        $card = null;
        if ('1' === $form->getString('choisi') && null !== Isbn::normalize($form->getString('isbn')) && $this->lookup->allow((int) $user->getId())) {
            $card = $this->lookup->byIsbn($form->getString('isbn'));
            if (null !== ($card['publisher'] ?? null)) {
                $publisher = $card['publisher'];
            }
        }
        // Déjà dans la bibliothèque (09/12/2026) : on ouvre celui qui existe au lieu d'en créer un second
        $existing = $this->library->duplicateOf($user, ['title' => $form->getString('title'), 'author' => $form->getString('author'), 'isbn' => $form->getString('isbn')]);
        if (null !== $existing) {
            $this->addFlash('info', '« '.$existing->getTitle().' » est déjà dans votre bibliothèque : le voici.');

            return $this->redirectToRoute('app_livres_show', ['id' => $existing->getId()]);
        }
        try {
            $book = $this->library->create($user, [
                'title' => $form->getString('title'), 'author' => $form->getString('author'), 'isbn' => $form->getString('isbn'),
                'publisher' => $publisher, 'year' => $form->getString('year'), 'summary' => $form->getString('summary'),
                'status' => $form->getString('status') ?: 'TO_READ',
            ] + array_filter(['pageCount' => $form->getString('pageCount') ?: ($card['pages'] ?? null)], static fn ($v) => null !== $v && '' !== $v));
            $shelves = $this->shelves($request);
            if (null !== $shelves) {
                $this->library->setTags($book, $shelves);
            }
            // Couverture vue dans les résultats (Open Library) quand la fiche de l'ISBN n'en donne pas (09/12/2026)
            $coverId = $form->getString('coverId');
            if (null === $book->getCover() && ctype_digit($coverId) && \strlen($coverId) <= 12 && $this->lookup->allow((int) $user->getId())) {
                $book->setCover($this->lookup->searchCover((int) $coverId, true));
            }
            // Présentation de l'éditeur (10/12/2026), pour un livre choisi dans les résultats ou trouvé par son ISBN
            if (('1' === $form->getString('choisi') || null !== $book->getIsbn()) && $this->lookup->allow((int) $user->getId())) {
                $book->setDescription($this->lookup->description($book->getIsbn(), $book->getTitle(), $book->getAuthor()));
            }
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('warning', $e->getMessage());

            return $this->redirectToRoute('app_livres_add');
        }
        $this->addFlash('success', '« '.$book->getTitle().' » est dans votre bibliothèque.');

        return $this->redirectToRoute('app_livres_show', ['id' => $book->getId()]);
    }

    /**
     * Plusieurs livres d'un coup (lot A, 10/12/2026) : des numéros ISBN scannés ou tapés, un par ligne (20 au plus).
     * Chaque numéro est cherché dans les bases ouvertes ; les livres trouvés entrent avec leur couverture, ceux qui
     * sont déjà là ou introuvables sont signalés. La présentation de l'éditeur n'est pas cherchée ici (bouton
     * « Compléter » sur la fiche), pour ménager la limite de recherches.
     */
    #[Route('/ajouter-plusieurs', name: '_bulk', methods: ['POST'])]
    public function bulk(Request $request): RedirectResponse
    {
        $user = $this->pro();
        if ($expired = $this->expired($request, 'app_livres_add')) {
            return $expired;
        }
        $raw = preg_split('/[\s,;]+/', $request->request->getString('isbns'), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        $isbns = $invalid = [];
        foreach ($raw as $r) {
            $isbn = Isbn::normalize($r);
            null !== $isbn ? $isbns[$isbn] = true : $invalid[] = mb_substr($r, 0, 20);
        }
        $isbns = array_keys($isbns);
        if ([] === $isbns) {
            $this->addFlash('warning', [] === $invalid ? 'Scannez ou tapez au moins un numéro ISBN.' : 'Ces numéros ne sont pas des ISBN valides : '.implode(', ', $invalid).'.');

            return $this->redirectToRoute('app_livres_add');
        }
        $tooMany = \array_slice($isbns, self::BULK_MAX);
        $isbns = \array_slice($isbns, 0, self::BULK_MAX);
        $status = \array_key_exists($request->request->getString('status'), Book::STATUSES) ? $request->request->getString('status') : 'TO_READ';
        $shelves = $this->shelves($request);
        $added = $already = $missing = $later = $slow = [];
        // Durée bornée (incident du 10/12/2026) : au-delà, les numéros encore à chercher sont gardés pour plus tard
        $deadline = microtime(true) + self::BULK_SECONDS;
        foreach ($isbns as $isbn) {
            if (null !== ($existing = $this->library->duplicateOf($user, ['title' => '', 'author' => '', 'isbn' => $isbn]))) {
                $already[] = '« '.$existing->getTitle().' »';
                continue;
            }
            $known = $this->lookup->isKnown($isbn);
            if (!$known && microtime(true) > $deadline) {
                $slow[] = $isbn;
                continue;
            }
            if (!$known && !$this->lookup->allow((int) $user->getId())) {
                $later[] = $isbn;
                continue;
            }
            $card = $this->lookup->byIsbn($isbn);
            if (null === $card) {
                // Une base n'a pas répondu : on ne conclut pas que le livre est introuvable
                $this->lookup->wasIncomplete() ? $slow[] = $isbn : $missing[] = $isbn;
                continue;
            }
            // Le même livre, déjà là sous une autre édition (même titre et même auteur)
            if (null !== ($existing = $this->library->duplicateOf($user, ['title' => $card['title'], 'author' => $card['author']]))) {
                $already[] = '« '.$existing->getTitle().' »';
                continue;
            }
            try {
                $book = $this->library->create($user, [
                    'title' => $card['title'], 'author' => $card['author'], 'isbn' => $isbn, 'publisher' => $card['publisher'],
                    'year' => $card['year'], 'status' => $status,
                ]);
            } catch (\InvalidArgumentException) {
                $missing[] = $isbn;
                continue;
            }
            if (null !== $shelves) {
                $this->library->setTags($book, $shelves);
            }
            $added[] = '« '.$book->getTitle().' »';
        }
        $this->em->flush();

        if ([] !== $added) {
            $this->addFlash('success', (1 === \count($added) ? '1 livre ajouté : ' : \count($added).' livres ajoutés : ').implode(', ', $added).'.');
        }
        if ([] !== $already) {
            $this->addFlash('info', 'Déjà dans votre bibliothèque : '.implode(', ', $already).'.');
        }
        if ([] !== $missing) {
            $this->addFlash('warning', 'Aucune base ne connaît ces numéros : '.implode(', ', $missing).'. Ajoutez ces livres à la main, avec leur titre.');
        }
        if ([] !== $invalid) {
            $this->addFlash('warning', 'Numéros non valides, ignorés : '.implode(', ', $invalid).'.');
        }
        if ([] !== $later || [] !== $tooMany || [] !== $slow) {
            $rest = array_merge($slow, $later, $tooMany);
            $why = match (true) {
                [] !== $slow => 'Les bases de livres répondent lentement en ce moment. ',
                [] !== $later => 'Limite de recherches de l\'heure atteinte. ',
                default => self::BULK_MAX.' livres au plus à la fois. ',
            };
            $this->addFlash('warning', $why.'Ces numéros restent à ajouter : '.implode(', ', $rest).'.');

            return $this->redirectToRoute('app_livres_add', ['isbns' => implode(' ', $rest)]);
        }

        return $this->redirectToRoute([] !== $added ? 'app_livres' : 'app_livres_add');
    }

    #[Route('/{id}', name: '_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id, Request $request): Response
    {
        $user = $this->pro();
        $book = $this->own($id);
        $tab = \in_array($request->query->getString('onglet'), ['notes', 'citations', 'actions', 'fiche'], true) ? $request->query->getString('onglet') : 'notes';

        return $this->render('livres/show.html.twig', [
            'book' => $book,
            'tab' => $tab,
            'statuses' => Book::STATUSES,
            'plans' => PlanCatalog::PLANS,
            'goals' => $this->goals->groups($user),
            'allTags' => $this->library->tags($user),
            'tagSuggestions' => BookTag::SUGGESTIONS,
            'quoteMax' => \App\Livres\Entity\BookNote::QUOTE_MAX,
            'sourceId' => $request->query->getInt('depuis') ?: null,
            'spouse' => $this->spouse($user),
            'followers' => $this->news->commitments($book),
            'order' => 'page' === $request->query->getString('ordre') ? 'page' : 'recent',
            'prefill' => $this->prefill($book, $request->query->getString('fiche')),
            'nextUpFull' => !$book->isNextUp() && $this->books->countNextUp($this->pro()) >= Book::MAX_NEXT_UP,
        ]);
    }

    /** Fiche du livre : informations, statut, note sur 5, étiquettes, fiche de fin de lecture (champs présents seulement). */
    #[Route('/{id}', name: '_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id])) {
            return $expired;
        }
        $data = [];
        foreach (['title', 'author', 'isbn', 'publisher', 'year', 'summary', 'description', 'status', 'rating', 'learned', 'willDo', 'passOn', 'pageCount', 'lentTo'] as $key) {
            if ($request->request->has($key) && !\is_array($request->request->all()[$key])) {
                $data[$key] = $request->request->getString($key);
            }
        }
        if (null !== ($shelves = $this->shelves($request))) {
            $data['tags'] = $shelves;
        }
        $wasRead = 'READ' === $book->getStatus();
        try {
            $this->library->apply($book, $data);
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('warning', $e->getMessage());

            return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => 'fiche']);
        }
        // « En faire une action » (lot 3) : la fiche est enregistrée, puis l'action s'ouvre déjà remplie
        $then = $request->request->getString('puis');
        if (\in_array($then, ['faire', 'transmettre'], true)) {
            $this->addFlash('success', 'Fiche enregistrée. Vérifiez l\'action, puis ajoutez-la.');

            return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => 'actions', 'fiche' => $then, '_fragment' => 'nouvelle-action']);
        }
        // Livre fini : on ouvre la fiche de fin de lecture (les trois questions)
        if (!$wasRead && 'READ' === $book->getStatus()) {
            $this->addFlash('success', 'Bravo, un livre de plus ! Prenez deux minutes pour la fiche de fin de lecture.');

            return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => 'fiche', '_fragment' => 'fin-de-lecture']);
        }
        $this->addFlash('success', 'Enregistré.');

        return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => $request->request->getString('onglet') ?: 'fiche']);
    }

    /** « J'en suis à la page… » (09/12/2026), et le nombre de pages s'il manquait. */
    /**
     * Compléter le livre depuis les bases ouvertes (10/12/2026) : seulement les cases vides (auteur, éditeur, année,
     * pages, ISBN, couverture, présentation de l'éditeur). Ce que la personne a écrit n'est jamais remplacé.
     */
    #[Route('/{id}/completer', name: '_complete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function complete(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id, 'onglet' => 'fiche'])) {
            return $expired;
        }
        if (!$this->lookup->allow((int) $book->getUser()?->getId())) {
            $this->addFlash('warning', 'Vous avez fait beaucoup de recherches : réessayez dans une heure.');

            return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => 'fiche']);
        }
        $found = $this->lookup->complete($book);
        $labels = [
            'author' => 'l\'auteur', 'publisher' => 'l\'éditeur',
            'year' => 'l\'année', 'pageCount' => 'le nombre de pages',
            'isbn' => 'l\'ISBN', 'cover' => 'la couverture',
            'description' => 'la présentation de l\'éditeur',
        ];
        foreach ($found as $key => $value) {
            match ($key) {
                'author' => $book->setAuthor((string) $value), 'publisher' => $book->setPublisher((string) $value),
                'year' => $book->setYear((int) $value), 'pageCount' => $book->setPageCount((int) $value),
                'isbn' => $book->setIsbn((string) $value), 'cover' => $book->setCover((string) $value),
                'description' => $book->setDescription((string) $value),
            };
        }
        $this->em->flush();
        $this->addFlash([] === $found ? 'info' : 'success', [] === $found
            ? 'Rien de nouveau trouvé pour ce livre. Vous pouvez compléter la fiche vous-même.'
            : 'Ajouté : '.implode(', ', array_map(static fn ($k) => $labels[$k], array_keys($found))).'.');

        return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => 'fiche']);
    }

    /**
     * « Ajouter à ma bibliothèque » (10/12/2026) : copier un livre vu chez son conjoint ou chez la personne que l'on
     * accompagne comme Partenaire de Redevabilité (BookCopier vérifie qu'on peut le voir). Retour à la page d'origine.
     */
    #[Route('/copier/{id}', name: '_copy', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function copy(int $id, Request $request, \App\Livres\Service\BookCopier $copier): RedirectResponse
    {
        $user = $this->pro();
        $book = $this->books->find($id);
        if (null === $book || !$copier->canCopy($user, $book)) {
            throw $this->createNotFoundException();
        }
        if ($expired = $this->expired($request, 'app_livres')) {
            return $expired;
        }
        $had = $copier->alreadyHas($user, $book);
        $copy = $copier->copy($user, $book);
        $this->addFlash(null !== $had ? 'info' : 'success', null !== $had
            ? '« '.$copy->getTitle().' » est déjà dans votre bibliothèque.'
            : '« '.$copy->getTitle().' » est dans votre bibliothèque, dans « À lire ».');
        $back = $request->request->getString('retour');

        return str_starts_with($back, '/') && !str_starts_with($back, '//')
            ? $this->redirect($back)
            : $this->redirectToRoute('app_livres_show', ['id' => $copy->getId()]);
    }

    #[Route('/{id}/page', name: '_progress', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function progress(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        $tab = $request->request->getString('onglet') ?: 'notes';
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id, 'onglet' => $tab])) {
            return $expired;
        }
        try {
            if ($request->request->has('pageCount') && '' !== $request->request->getString('pageCount')) {
                $this->library->apply($book, ['pageCount' => $request->request->getString('pageCount')]);
            }
            $raw = trim($request->request->getString('currentPage'));
            if ('' === $raw || !ctype_digit($raw)) {
                throw new \InvalidArgumentException('Indiquez la page où vous en êtes.');
            }
            $this->library->setProgress($book, (int) $raw);
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('warning', $e->getMessage());

            return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => $tab]);
        }
        $pct = $book->getProgressPercent();
        $this->addFlash('success', null !== $pct && $pct >= 100
            ? 'Dernière page ! Vous pouvez marquer ce livre comme lu.'
            : 'Page '.$book->getCurrentPage().' notée'.(null !== $pct ? ' : '.$pct.' % du livre.' : '.'));

        return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => $tab]);
    }

    /** Rituel « Lire chaque jour » (09/12/2026). */
    #[Route('/{id}/rituel', name: '_habit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function readingHabit(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id])) {
            return $expired;
        }
        $this->library->createReadingHabit($book, $request->request->getInt('minutes', 20));
        $this->em->flush();
        $this->addFlash('success', 'Rituel ajouté : « '.$book->getReadingHabit()?->getTitle().' ». Choisissez quand et où le vivre depuis la page Rituels.');

        return $this->redirectToRoute('app_livres_show', ['id' => $id]);
    }

    /** « Nous lisons » (09/12/2026) : montrer ce livre et son avancement à son conjoint, ou ne plus le montrer. */
    #[Route('/{id}/partage-couple', name: '_share_couple', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function shareWithCouple(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id])) {
            return $expired;
        }
        $spouse = $this->spouse($book->getUser());
        if (null === $spouse) {
            $this->addFlash('warning', 'Le partage se fait avec votre conjoint, dans l\'espace couple.');

            return $this->redirectToRoute('app_livres_show', ['id' => $id]);
        }
        $share = $request->request->getBoolean('share');
        $book->setSharedWithCouple($share);
        $this->em->flush();
        $this->addFlash('success', $share
            ? $spouse->getDisplayName().' voit maintenant ce livre et votre avancement dans l\'espace couple (vos notes seulement si vous le choisissez).'
            : 'Ce livre n\'est plus montré à '.$spouse->getDisplayName().'.');

        return $this->redirectToRoute('app_livres_show', ['id' => $id]);
    }

    /** Vignette d'un résultat de recherche (09/12/2026), copiée sur notre serveur depuis Open Library. */
    /** Montrer aussi ses notes et citations au conjoint ou au Partenaire de Redevabilité, livre par livre (09/12/2026). */
    #[Route('/{id}/partage-notes', name: '_share_notes', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function shareNotes(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id])) {
            return $expired;
        }
        $share = $request->request->getBoolean('share');
        if ('partenaire' === $request->request->getString('pour')) {
            $followers = $this->news->commitments($book);
            if ([] === $followers) {
                $this->addFlash('warning', 'Confiez d\'abord ce livre à un Partenaire de Redevabilité.');

                return $this->redirectToRoute('app_livres_show', ['id' => $id]);
            }
            $book->setNotesForPartner($share);
            $names = implode(', ', array_map(fn ($c) => $c->getPartnerName(), $followers));
        } else {
            $spouse = $this->spouse($book->getUser());
            if (null === $spouse || !$book->isSharedWithCouple()) {
                $this->addFlash('warning', 'Partagez d\'abord ce livre avec votre conjoint.');

                return $this->redirectToRoute('app_livres_show', ['id' => $id]);
            }
            $book->setNotesForCouple($share);
            $names = (string) $spouse->getDisplayName();
        }
        $this->em->flush();
        $this->addFlash('success', $share
            ? $names.' peut maintenant lire vos notes et citations de ce livre, sans pouvoir les modifier.'
            : 'Vos notes et citations de ce livre ne sont plus montrées à '.$names.'.');

        return $this->redirectToRoute('app_livres_show', ['id' => $id, '_fragment' => 'partage']);
    }

    /**
     * La fiche complète d'un livre en PDF (lot 3, 09/12/2026) : couverture, notes et citations dans l'ordre du livre,
     * fiche de fin de lecture, actions tirées. Pour la relire, l'imprimer ou la partager soi-même.
     */
    #[Route('/{id}/fiche.pdf', name: '_pdf', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function pdf(int $id, CoverStore $covers, \App\Shared\Service\PdfFactory $pdf, \Symfony\Component\String\Slugger\SluggerInterface $slugger): Response
    {
        $book = $this->own($id);
        $cover = null;
        $path = $covers->path($book->getCover());
        // Dompdf lit le JPEG et le PNG ; une couverture WebP est simplement omise
        if (null !== $path && \in_array(pathinfo($path, \PATHINFO_EXTENSION), ['jpg', 'png'], true)) {
            $cover = 'data:'.CoverStore::mimeType(basename($path)).';base64,'.base64_encode((string) file_get_contents($path));
        }
        $byPage = static fn ($a, $b) => ($a->getPageNumber() ?? 999999) <=> ($b->getPageNumber() ?? 999999) ?: $a->getCreatedAt() <=> $b->getCreatedAt();
        $notes = $book->getPlainNotes();
        $quotes = $book->getQuotes();
        usort($notes, $byPage);
        usort($quotes, $byPage);

        $response = new Response($pdf->render($this->renderView('livres/fiche.pdf.twig', [
            'book' => $book, 'cover' => $cover, 'notes' => $notes, 'quotes' => $quotes, 'generatedAt' => (new \DateTimeImmutable())->format('d/m/Y'),
        ])), 200, ['Content-Type' => 'application/pdf']);
        $name = 'kiini-sawa-livre-'.strtolower((string) $slugger->slug(mb_substr($book->getTitle(), 0, 60))).'.pdf';
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(\Symfony\Component\HttpFoundation\ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name, 'kiini-sawa-livre.pdf'));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /** « Prochain à lire » (09/12/2026) : épingler un livre à lire en tête de l'étagère, 3 au plus. */
    #[Route('/{id}/prochain', name: '_next_up', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function nextUp(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id])) {
            return $expired;
        }
        $next = $request->request->getBoolean('prochain');
        if ($next && 'TO_READ' !== $book->getStatus()) {
            $this->addFlash('warning', 'Seul un livre « à lire » peut être le prochain.');
        } elseif ($next && !$book->isNextUp() && $this->books->countNextUp($book->getUser()) >= Book::MAX_NEXT_UP) {
            $this->addFlash('warning', 'Vous avez déjà '.Book::MAX_NEXT_UP.' prochaines lectures. Retirez-en une d\'abord.');
        } else {
            $book->setNextUp($next);
            $this->em->flush();
            $this->addFlash('success', $next ? 'C\'est l\'une de vos prochaines lectures : en tête de « À lire ».' : 'Retiré de vos prochaines lectures.');
        }

        return $this->redirectToRoute('app_livres_show', ['id' => $id]);
    }

    /** Corriger une note ou une citation (09/12/2026), sans casser le lien avec les actions qui en sont tirées. */
    #[Route('/notes/{noteId}/modifier', name: '_note_update', requirements: ['noteId' => '\d+'], methods: ['POST'])]
    public function updateNote(int $noteId, Request $request): RedirectResponse
    {
        $user = $this->pro();
        $note = $this->notes->find($noteId);
        $book = $note?->getBook();
        if (null === $book || $book->getUser()?->getId() !== $user->getId()) {
            throw $this->createNotFoundException();
        }
        $tab = $note->isQuote() ? 'citations' : 'notes';
        $back = ['id' => $book->getId(), 'onglet' => $tab, '_fragment' => 'note-'.$noteId];
        if ($expired = $this->expired($request, 'app_livres_show', $back)) {
            return $expired;
        }
        $data = [];
        foreach (['content', 'page', 'comment', 'bibleRef'] as $key) {
            if ($request->request->has($key)) {
                $data[$key] = $request->request->getString($key);
            }
        }
        try {
            $this->library->updateNote($note, $data);
            $this->em->flush();
            $this->addFlash('success', $note->isQuote() ? 'Citation corrigée.' : 'Note corrigée.');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('app_livres_show', $back);
    }

    /** Mes étagères (09/12/2026) : renommer, fusionner (en donnant le nom d'une autre), supprimer. */
    #[Route('/etageres', name: '_shelves', methods: ['GET'])]
    public function shelvesPage(): Response
    {
        $user = $this->pro();

        return $this->render('livres/shelves.html.twig', [
            'tags' => $this->library->tags($user),
            'counts' => $this->books->countByTag($user),
        ]);
    }

    #[Route('/etageres/{tagId}/renommer', name: '_shelf_rename', requirements: ['tagId' => '\d+'], methods: ['POST'])]
    public function renameShelf(int $tagId, Request $request): RedirectResponse
    {
        $tag = $this->ownTag($tagId);
        if ($expired = $this->expired($request, 'app_livres_shelves')) {
            return $expired;
        }
        $before = $tag->getName();
        try {
            $kept = $this->library->renameTag($tag, $request->request->getString('name'));
            $this->em->flush();
            $this->addFlash('success', $kept === $tag
                ? 'Étagère renommée : « '.$kept->getName().' ».'
                : '« '.$before.' » a rejoint l\'étagère « '.$kept->getName().' ».');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('app_livres_shelves');
    }

    #[Route('/etageres/{tagId}/supprimer', name: '_shelf_delete', requirements: ['tagId' => '\d+'], methods: ['POST'])]
    public function deleteShelf(int $tagId, Request $request): RedirectResponse
    {
        $tag = $this->ownTag($tagId);
        if ($expired = $this->expired($request, 'app_livres_shelves')) {
            return $expired;
        }
        $name = $tag->getName();
        $this->library->deleteTag($tag);
        $this->em->flush();
        $this->addFlash('success', 'Étagère « '.$name.' » supprimée. Ses livres restent dans votre bibliothèque.');

        return $this->redirectToRoute('app_livres_shelves');
    }

    /**
     * Chercher ou changer la couverture d'un livre déjà dans la bibliothèque (10/12/2026) : les couvertures que propose
     * Open Library pour son ISBN, puis pour son titre et son auteur. La personne choisit ; rien ne change sans son clic.
     */
    #[Route('/{id}/couverture', name: '_cover_pick', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function coverPick(int $id): Response
    {
        $book = $this->own($id);
        $user = $this->pro();
        // Une seule demande comptée : la page interroge Open Library 3 ou 4 fois, mais pour un seul choix de la personne
        $limited = !$this->lookup->allow((int) $user->getId());
        $choices = $limited ? [] : $this->lookup->coverChoices($book->getIsbn(), $book->getTitle(), $book->getAuthor());

        return $this->render('livres/cover_pick.html.twig', ['book' => $book, 'choices' => $choices, 'limited' => $limited]);
    }

    #[Route('/{id}/couverture', name: '_cover_set', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function coverSet(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_cover_pick', ['id' => $id])) {
            return $expired;
        }
        $coverId = $request->request->getString('coverId');
        if ('retirer' === $coverId) {
            $book->setCover(null);
            $this->em->flush();
            $this->addFlash('success', 'Couverture retirée.');

            return $this->redirectToRoute('app_livres_show', ['id' => $id]);
        }
        $name = ctype_digit($coverId) && \strlen($coverId) <= 12 ? $this->lookup->searchCover((int) $coverId, true) : null;
        if (null === $name) {
            $this->addFlash('warning', 'Cette couverture n\'a pas pu être récupérée. Essayez-en une autre.');

            return $this->redirectToRoute('app_livres_cover_pick', ['id' => $id]);
        }
        $book->setCover($name);
        $this->em->flush();
        $this->addFlash('success', 'Couverture mise à jour.');

        return $this->redirectToRoute('app_livres_show', ['id' => $id]);
    }

    /** Sa propre couverture (10/12/2026) : une photo prise avec le téléphone ou une image enregistrée sur l'appareil. */
    #[Route('/{id}/couverture/photo', name: '_cover_upload', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function coverUpload(int $id, Request $request, CoverStore $covers): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_cover_pick', ['id' => $id])) {
            return $expired;
        }
        $file = $request->files->get('photo');
        $name = null;
        if ($file instanceof UploadedFile && $file->isValid() && $file->getSize() <= CoverStore::MAX_UPLOAD_BYTES) {
            $name = $covers->saveUpload((string) file_get_contents($file->getPathname()));
        }
        if (null === $name) {
            $this->addFlash('warning', $file instanceof UploadedFile
                ? 'Cette image n\'a pas pu être utilisée. Choisissez une photo ou une image JPEG, PNG ou WebP de moins de 15 Mo.'
                : 'Choisissez d\'abord une photo ou une image.');

            return $this->redirectToRoute('app_livres_cover_pick', ['id' => $id]);
        }
        $book->setCover($name);
        $this->em->flush();
        $this->addFlash('success', 'Couverture mise à jour.');

        return $this->redirectToRoute('app_livres_show', ['id' => $id]);
    }

    #[Route('/apercu/{coverId}', name: '_search_cover', requirements: ['coverId' => '\d{1,12}'], methods: ['GET'])]
    public function searchCover(int $coverId, CoverStore $covers): Response
    {
        $this->pro();
        $path = $covers->path($this->lookup->searchCover($coverId));
        if (null === $path) {
            throw $this->createNotFoundException();
        }
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => CoverStore::mimeType(basename($path))]);
        $response->setPrivate();
        $response->setMaxAge(2592000);

        return $response;
    }

    #[Route('/{id}/supprimer', name: '_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id])) {
            return $expired;
        }
        $title = $book->getTitle();
        $this->em->remove($book);
        $this->em->flush();
        $this->addFlash('success', '« '.$title.' » a été retiré de votre bibliothèque. Les rituels et tâches créés à partir de ce livre sont gardés.');

        return $this->redirectToRoute('app_livres');
    }

    #[Route('/{id}/notes', name: '_note_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addNote(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        $kind = 'QUOTE' === $request->request->getString('kind') ? 'QUOTE' : 'NOTE';
        $tab = 'QUOTE' === $kind ? 'citations' : 'notes';
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id, 'onglet' => $tab])) {
            return $expired;
        }
        try {
            $this->library->addNote($book, [
                'kind' => $kind, 'content' => $request->request->getString('content'), 'page' => $request->request->getString('page'),
                'comment' => $request->request->getString('comment'), 'bibleRef' => $request->request->getString('bibleRef'),
            ]);
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => $tab]);
    }

    #[Route('/notes/{noteId}/supprimer', name: '_note_delete', requirements: ['noteId' => '\d+'], methods: ['POST'])]
    public function deleteNote(int $noteId, Request $request): RedirectResponse
    {
        $user = $this->pro();
        $note = $this->notes->find($noteId);
        $book = $note?->getBook();
        if (null === $book || $book->getUser()?->getId() !== $user->getId()) {
            throw $this->createNotFoundException();
        }
        $tab = $note->isQuote() ? 'citations' : 'notes';
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $book->getId(), 'onglet' => $tab])) {
            return $expired;
        }
        $book->getNotes()->removeElement($note);
        $this->em->remove($note);
        $this->em->flush();

        return $this->redirectToRoute('app_livres_show', ['id' => $book->getId(), 'onglet' => $tab]);
    }

    #[Route('/{id}/actions', name: '_action_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addAction(int $id, Request $request): RedirectResponse
    {
        $book = $this->own($id);
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $id, 'onglet' => 'actions'])) {
            return $expired;
        }
        $form = $request->request;
        $plan = $form->getString('plan');
        try {
            $action = $this->library->addAction($book, [
                'title' => $form->getString('title'), 'plan' => $plan, 'goal' => $form->getString('goal_'.$plan),
                'form' => $form->getString('form'), 'frequency' => $form->getString('frequency'), 'date' => $form->getString('date'),
                'sourceId' => $form->getString('sourceId') ?: null,
            ]);
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('warning', $e->getMessage());

            return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => 'actions']);
        }
        $this->addFlash('success', match ($action->getForm()) {
            'RITUEL' => 'Action ajoutée à vos Rituels. Pensez à l\'ancrer (quand, où, avec quoi) depuis la page Rituels.',
            'AGENDA' => 'Action notée dans votre Agenda le '.$action->getPlannerTask()?->getDate()?->format('d/m/Y').'.',
            default => 'Action notée. Elle apparaît aussi sur la page du '.$action->getPlanLabel().'.',
        });

        return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => 'actions']);
    }

    #[Route('/actions/{actionId}/fait', name: '_action_done', requirements: ['actionId' => '\d+'], methods: ['POST'])]
    public function toggleAction(int $actionId, Request $request): RedirectResponse
    {
        $action = $this->ownAction($actionId);
        $back = $this->actionBack($request, $action->getBook()?->getId());
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $action->getBook()?->getId(), 'onglet' => 'actions'])) {
            return $expired;
        }
        $action->setDone(!$action->isDone());
        $this->em->flush();

        return $back;
    }

    #[Route('/actions/{actionId}/supprimer', name: '_action_delete', requirements: ['actionId' => '\d+'], methods: ['POST'])]
    public function deleteAction(int $actionId, Request $request): RedirectResponse
    {
        $action = $this->ownAction($actionId);
        $bookId = $action->getBook()?->getId();
        if ($expired = $this->expired($request, 'app_livres_show', ['id' => $bookId, 'onglet' => 'actions'])) {
            return $expired;
        }
        $action->getBook()?->getActions()->removeElement($action);
        $this->em->remove($action);
        $this->em->flush();

        return $this->redirectToRoute('app_livres_show', ['id' => $bookId, 'onglet' => 'actions']);
    }

    private function pro(): User
    {
        /** @var User $user */
        $user = $this->getUser();
        $this->entitlements->require($user, 'livres');

        return $user;
    }

    /** Le conjoint, si la personne a un espace couple actif qu'elle peut utiliser. */
    private function spouse(?User $user): ?User
    {
        $couple = null !== $user ? $this->couples->coupleOf($user) : null;

        return null !== $couple && $couple->isActive() && $this->couples->canUse($couple) ? $couple->partnerOf($user) : null;
    }

    /**
     * Action pré-remplie depuis la fiche de fin de lecture (lot 3, 09/12/2026) : « Qu'est-ce que je vais faire ? » donne
     * la phrase ; « À qui vais-je le transmettre ? » donne une action du Plan de Transmission.
     *
     * @return array{title: string, plan: string}|null
     */
    private function prefill(Book $book, string $from): ?array
    {
        $firstLine = static fn (?string $text): string => mb_substr(trim(strtok((string) $text, "\n") ?: ''), 0, 255);

        return match (true) {
            'faire' === $from && '' !== $firstLine($book->getWillDo()) => ['title' => $firstLine($book->getWillDo()), 'plan' => ''],
            'transmettre' === $from && '' !== $firstLine($book->getPassOn()) => [
                'title' => mb_substr('Transmettre « '.$book->getTitle().' » : '.$firstLine($book->getPassOn()), 0, 255),
                'plan' => 'TRANSMISSION',
            ],
            default => null,
        };
    }

    private function ownTag(int $id): BookTag
    {
        $tag = $this->em->find(BookTag::class, $id);
        if (null === $tag || $tag->getUser()?->getId() !== $this->pro()->getId()) {
            throw $this->createNotFoundException();
        }

        return $tag;
    }

    /**
     * Étagères envoyées par un formulaire : pastilles cochées (tags[]) et nouvelles étagères (newTags, séparées par des
     * virgules). Ancien format accepté : tags en texte, séparé par des virgules. null si le formulaire n'en parle pas.
     *
     * @return list<string>|null
     */
    private function shelves(Request $request): ?array
    {
        $all = $request->request->all();
        if (!\array_key_exists('tags', $all) && !\array_key_exists('newTags', $all)) {
            return null;
        }
        $names = \is_array($all['tags'] ?? null) ? array_filter($all['tags'], 'is_string') : Library::splitTags(\is_string($all['tags'] ?? null) ? $all['tags'] : '');
        $names = array_merge(array_values($names), Library::splitTags(\is_string($all['newTags'] ?? null) ? $all['newTags'] : ''));

        return array_values(array_filter(array_map('trim', $names), static fn (string $n) => '' !== $n));
    }

    private function own(int $id): Book
    {
        $book = $this->books->own($this->pro(), $id);
        if (null === $book) {
            throw $this->createNotFoundException();
        }

        return $book;
    }

    private function ownAction(int $id): \App\Livres\Entity\BookAction
    {
        $action = $this->actions->own($this->pro(), $id);
        if (null === $action) {
            throw $this->createNotFoundException();
        }

        return $action;
    }

    /** Retour après une action cochée : la page d'un plan (encadré « Tirées de mes lectures ») ou le livre. */
    private function actionBack(Request $request, ?int $bookId): RedirectResponse
    {
        $plan = $request->request->getString('retour_plan');
        if (isset(PlanCatalog::PLANS[$plan])) {
            return new RedirectResponse($this->generateUrl(PlanCatalog::PLANS[$plan]['route']).'#mes-lectures');
        }

        return $this->redirectToRoute('app_livres_show', ['id' => $bookId, 'onglet' => 'actions']);
    }

    /** @param array<string, mixed> $params */
    private function expired(Request $request, string $route, array $params = []): ?RedirectResponse
    {
        if ($this->isCsrfTokenValid('livres', $request->request->getString('_csrf_token'))) {
            return null;
        }
        $this->addFlash('error', 'La page a expiré. Vos modifications n\'ont pas été enregistrées : merci de réessayer.');

        return $this->redirectToRoute($route, $params);
    }
}
