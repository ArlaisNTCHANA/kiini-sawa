<?php

namespace App\Mobile\Controller;

use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Livres\Entity\Book;
use App\Livres\Entity\BookNote;
use App\Livres\Entity\BookTag;
use App\Livres\Repository\BookActionRepository;
use App\Livres\Repository\BookNoteRepository;
use App\Livres\Repository\BookRepository;
use App\Livres\Service\BookLookup;
use App\Livres\Service\BookSerializer;
use App\Livres\Service\CoverStore;
use App\Livres\Service\Library;
use App\Livres\Service\PlanGoals;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * « Mes livres » dans l'application : mêmes règles que le site (App\Livres\Service\Library), réservé à PRO
 * (réponse 403 code pro_required sinon). Les photos (code-barres, couverture, page) sont lues sur le téléphone :
 * l'API ne reçoit que du texte.
 */
#[Route('/api/mobile/v1/livres')]
final class MobileLivresController extends AbstractController
{
    use MobileJsonTrait;

    public function __construct(
        private readonly BookRepository $books,
        private readonly BookNoteRepository $notes,
        private readonly BookActionRepository $actions,
        private readonly Library $library,
        private readonly PlanGoals $goals,
        private readonly BookLookup $lookup,
        private readonly BookSerializer $serializer,
        private readonly Entitlements $entitlements,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'api_mobile_livres_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $user = $this->pro();
        $status = $request->query->getString('statut') ?: null;
        $tag = $request->query->getInt('etiquette') ?: null;

        return $this->jsonNoStore([
            'books' => array_map($this->serializer->summary(...), $this->books->library($user, $status, $tag)),
            'counts' => $this->books->countByStatus($user),
            'statuses' => Book::STATUSES,
            'tags' => array_map(fn (BookTag $t) => ['id' => $t->getId(), 'name' => $t->getName()], $this->library->tags($user)),
            'tagSuggestions' => BookTag::SUGGESTIONS,
            'quoteMax' => BookNote::QUOTE_MAX,
        ]);
    }

    /** Les six plans et leurs objectifs, pour relier une action. */
    #[Route('/objectifs', name: 'api_mobile_livres_goals', methods: ['GET'])]
    public function goals(): JsonResponse
    {
        $user = $this->pro();
        $plans = [];
        foreach ($this->goals->groups($user) as $key => $group) {
            $plans[] = ['key' => $key, 'label' => $group['label'], 'goals' => $group['options']];
        }

        return $this->jsonNoStore(['plans' => $plans]);
    }

    /** Fiche d'un livre par son ISBN (code-barres scanné) : bases ouvertes, fiche gardée. */
    #[Route('/isbn/{isbn}', name: 'api_mobile_livres_isbn', methods: ['GET'])]
    public function isbn(string $isbn): JsonResponse
    {
        $user = $this->pro();
        if (!$this->lookup->allow((int) $user->getId())) {
            return $this->jsonError('Beaucoup de recherches dans l\'heure : réessayez un peu plus tard, ou écrivez le livre à la main.', Response::HTTP_TOO_MANY_REQUESTS, 'rate_limited');
        }
        if (null === \App\Livres\Service\Isbn::normalize($isbn)) {
            return $this->jsonError('Ce numéro ISBN n\'est pas valide.', Response::HTTP_BAD_REQUEST, 'invalid_isbn');
        }
        $found = $this->lookup->byIsbn($isbn);

        return $this->jsonNoStore([
            'found' => null !== $found,
            'book' => null === $found ? ['isbn' => \App\Livres\Service\Isbn::normalize($isbn)] : ['cover' => $this->serializer->cover($found['cover'])] + $found,
        ]);
    }

    /** Recherche par titre (texte tapé ou lu sur la couverture) : quelques propositions. */
    #[Route('/recherche', name: 'api_mobile_livres_search', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $user = $this->pro();
        if (!$this->lookup->allow((int) $user->getId())) {
            return $this->jsonError('Beaucoup de recherches dans l\'heure : réessayez un peu plus tard, ou écrivez le livre à la main.', Response::HTTP_TOO_MANY_REQUESTS, 'rate_limited');
        }

        return $this->jsonNoStore(['results' => $this->lookup->search($request->query->getString('q'))]);
    }

    #[Route('', name: 'api_mobile_livres_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->pro();
        $data = $this->decodeJson($request) ?? [];
        try {
            $book = $this->library->create($user, array_intersect_key($data, array_flip(['title', 'author', 'isbn', 'publisher', 'year', 'summary', 'status', 'rating', 'tags'])));
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid');
        }

        return $this->jsonNoStore(['book' => $this->serializer->detail($book)], Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'api_mobile_livres_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->jsonNoStore(['book' => $this->serializer->detail($this->own($id))]);
    }

    #[Route('/{id}', name: 'api_mobile_livres_update', requirements: ['id' => '\d+'], methods: ['PATCH', 'PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $book = $this->own($id);
        $data = $this->decodeJson($request) ?? [];
        try {
            $this->library->apply($book, array_intersect_key($data, array_flip(['title', 'author', 'isbn', 'publisher', 'year', 'summary', 'status', 'rating', 'learned', 'willDo', 'passOn', 'tags'])));
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid');
        }

        return $this->jsonNoStore(['book' => $this->serializer->detail($book)]);
    }

    #[Route('/{id}', name: 'api_mobile_livres_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $book = $this->own($id);
        $this->em->remove($book);
        $this->em->flush();

        return $this->jsonNoStore(['deleted' => true]);
    }

    /** Note (kind NOTE) ou citation (kind QUOTE, passage court). */
    #[Route('/{id}/notes', name: 'api_mobile_livres_note_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addNote(int $id, Request $request): JsonResponse
    {
        $book = $this->own($id);
        try {
            $note = $this->library->addNote($book, $this->decodeJson($request) ?? []);
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid');
        }

        return $this->jsonNoStore(['note' => $this->serializer->note($note), 'book' => $this->serializer->detail($book)], Response::HTTP_CREATED);
    }

    #[Route('/notes/{noteId}', name: 'api_mobile_livres_note_delete', requirements: ['noteId' => '\d+'], methods: ['DELETE'])]
    public function deleteNote(int $noteId): JsonResponse
    {
        $user = $this->pro();
        $note = $this->notes->find($noteId);
        $book = $note?->getBook();
        if (null === $book || $book->getUser()?->getId() !== $user->getId()) {
            return $this->jsonError('Note introuvable.', Response::HTTP_NOT_FOUND, 'not_found');
        }
        $book->getNotes()->removeElement($note);
        $this->em->remove($note);
        $this->em->flush();

        return $this->jsonNoStore(['deleted' => true]);
    }

    #[Route('/{id}/actions', name: 'api_mobile_livres_action_add', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function addAction(int $id, Request $request): JsonResponse
    {
        $book = $this->own($id);
        try {
            $action = $this->library->addAction($book, $this->decodeJson($request) ?? []);
            $this->em->flush();
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, 'invalid');
        }

        return $this->jsonNoStore(['action' => $this->serializer->action($action), 'book' => $this->serializer->detail($book)], Response::HTTP_CREATED);
    }

    #[Route('/actions/{actionId}/fait', name: 'api_mobile_livres_action_done', requirements: ['actionId' => '\d+'], methods: ['POST'])]
    public function toggleAction(int $actionId, Request $request): JsonResponse
    {
        $action = $this->actions->own($this->pro(), $actionId);
        if (null === $action) {
            return $this->jsonError('Action introuvable.', Response::HTTP_NOT_FOUND, 'not_found');
        }
        $data = $this->decodeJson($request) ?? [];
        $action->setDone(\array_key_exists('done', $data) ? (bool) $data['done'] : !$action->isDone());
        $this->em->flush();

        return $this->jsonNoStore(['action' => $this->serializer->action($action)]);
    }

    #[Route('/actions/{actionId}', name: 'api_mobile_livres_action_delete', requirements: ['actionId' => '\d+'], methods: ['DELETE'])]
    public function deleteAction(int $actionId): JsonResponse
    {
        $action = $this->actions->own($this->pro(), $actionId);
        if (null === $action) {
            return $this->jsonError('Action introuvable.', Response::HTTP_NOT_FOUND, 'not_found');
        }
        $action->getBook()?->getActions()->removeElement($action);
        $this->em->remove($action);
        $this->em->flush();

        return $this->jsonNoStore(['deleted' => true]);
    }

    #[Route('/couverture/{name}', name: 'api_mobile_livres_cover', methods: ['GET'])]
    public function cover(string $name, CoverStore $covers): Response
    {
        $this->pro();
        $path = $covers->path($name);
        if (null === $path) {
            return $this->jsonError('Couverture introuvable.', Response::HTTP_NOT_FOUND, 'not_found');
        }
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => CoverStore::mimeType($name)]);
        $response->setPrivate();
        $response->setMaxAge(2592000);

        return $response;
    }

    private function pro(): User
    {
        $user = $this->currentMobileUser();
        $this->entitlements->require($user, 'livres');

        return $user;
    }

    private function own(int $id): Book
    {
        $book = $this->books->own($this->pro(), $id);
        if (null === $book) {
            throw $this->createNotFoundException('Livre introuvable.');
        }

        return $book;
    }
}
