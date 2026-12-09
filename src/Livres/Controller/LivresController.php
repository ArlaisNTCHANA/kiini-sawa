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

    #[Route('', name: '', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->pro();
        $status = $request->query->getString('statut') ?: null;
        $tag = $request->query->getInt('etiquette') ?: null;
        $plan = isset(PlanCatalog::PLANS[$request->query->getString('plan')]) ? $request->query->getString('plan') : null;

        return $this->render('livres/index.html.twig', [
            'books' => $this->books->library($user, $status, $tag, $plan),
            'counts' => $this->books->countByStatus($user),
            'tags' => $this->library->tags($user),
            'filters' => ['statut' => $status, 'etiquette' => $tag, 'plan' => $plan],
            'statuses' => Book::STATUSES,
            'plans' => PlanCatalog::PLANS,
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
            } else {
                $results = $this->lookup->search($q);
            }
        }

        return $this->render('livres/add.html.twig', [
            'q' => $q,
            'results' => $results,
            'isbnFound' => $isbnFound,
            'isbnSearched' => '' !== $q && null !== Isbn::normalize($q),
            'limited' => $limited,
            'statuses' => Book::STATUSES,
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
        try {
            $book = $this->library->create($user, [
                'title' => $form->getString('title'), 'author' => $form->getString('author'), 'isbn' => $form->getString('isbn'),
                'publisher' => $publisher, 'year' => $form->getString('year'), 'summary' => $form->getString('summary'),
                'status' => $form->getString('status') ?: 'TO_READ',
            ] + array_filter(['pageCount' => $form->getString('pageCount') ?: ($card['pages'] ?? null)], static fn ($v) => null !== $v && '' !== $v));
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('warning', $e->getMessage());

            return $this->redirectToRoute('app_livres_add');
        }
        $this->addFlash('success', '« '.$book->getTitle().' » est dans votre bibliothèque.');

        return $this->redirectToRoute('app_livres_show', ['id' => $book->getId()]);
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
        foreach (['title', 'author', 'isbn', 'publisher', 'year', 'summary', 'status', 'rating', 'learned', 'willDo', 'passOn', 'tags', 'pageCount'] as $key) {
            if ($request->request->has($key)) {
                $data[$key] = $request->request->getString($key);
            }
        }
        $wasRead = 'READ' === $book->getStatus();
        try {
            $this->library->apply($book, $data);
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('warning', $e->getMessage());

            return $this->redirectToRoute('app_livres_show', ['id' => $id, 'onglet' => 'fiche']);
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

    /** Vignette de couverture (copiée sur notre serveur depuis une base ouverte). */
    #[Route('/couverture/{name}', name: '_cover', methods: ['GET'])] // nom vérifié par CoverStore::path (404 sinon)
    public function cover(string $name, CoverStore $covers): Response
    {
        $path = $covers->path($name);
        if (null === $path) {
            throw $this->createNotFoundException();
        }
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => CoverStore::mimeType($name)]);
        $response->setPrivate();
        $response->setMaxAge(2592000);

        return $response;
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
