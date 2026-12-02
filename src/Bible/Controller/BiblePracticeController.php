<?php

namespace App\Bible\Controller;

use App\Bible\Entity\BibleHighlight;
use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use App\Bible\Service\BiblePractice;
use App\Bible\Service\BibleReference;
use App\Compte\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * La Bible, lot 2 : commenter un passage, le mettre en pratique. Réservé à la personne connectée (hors de /bible, qui est
 * public). Formulaires de la page d'un chapitre (templates/bible/_mine.html.twig).
 */
#[Route('/mes-passages', name: 'app_bible_practice_')]
final class BiblePracticeController extends AbstractController
{
    public function __construct(private readonly BiblePractice $practice, private readonly BibleLibrary $bible)
    {
    }

    #[Route('/note', name: 'note', methods: ['POST'])]
    public function note(Request $request): RedirectResponse
    {
        [$user, $ref, $back] = $this->read($request);
        if (!$ref) {
            return $back;
        }
        $content = trim($request->getPayload()->getString('content'));
        if ('' === $content || mb_strlen($content) > 20000) {
            $this->addFlash('error', 'Écrivez votre note avant de l\'enregistrer.');

            return $back;
        }
        $this->practice->addNote($user, $ref, $content, $request->getPayload()->getString('type'), $request->getPayload()->getString('title'));
        $this->addFlash('success', 'Votre note sur '.$ref->label().' est enregistrée. Elle est aussi dans votre journal.');

        return $back;
    }

    /** Modifier une note (titre, texte, type) depuis la Bible. */
    #[Route('/note/{id}', name: 'note_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function updateNote(int $id, Request $request): RedirectResponse
    {
        [$user, $ref, $back] = $this->read($request);
        if (!$ref) {
            return $back;
        }
        $p = $request->getPayload();
        $content = trim($p->getString('content'));
        if ('' === $content || mb_strlen($content) > 20000) {
            $this->addFlash('error', 'Le texte de la note ne peut pas être vide.');

            return $back;
        }
        $ok = null !== $this->practice->updateNote($user, $id, $p->getString('title'), $content, $p->getString('type'));
        $this->addFlash($ok ? 'success' : 'error', $ok ? 'Votre note est modifiée.' : 'Note introuvable.');

        return $back;
    }

    #[Route('/note/{id}/supprimer', name: 'note_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteNote(int $id, Request $request): RedirectResponse
    {
        [$user, $ref, $back] = $this->read($request);
        if (!$ref) {
            return $back;
        }
        $this->addFlash('success', $this->practice->deleteNote($user, $id) ? 'La note est supprimée (de la Bible et du journal).' : 'Note introuvable.');

        return $back;
    }

    /** Surligner (ou effacer) des versets : appelé par la page du chapitre sans la recharger. */
    #[Route('/surligner', name: 'highlight', methods: ['POST'])]
    public function highlight(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $p = $request->getPayload();
        $ref = BibleReference::fromKey($p->getString('ref'));
        if (!$this->isCsrfTokenValid('bible_practice', $p->getString('_token')) || !$ref || !$this->bible->chapter(BibleLibrary::DEFAULT, $ref->book, $ref->chapter)) {
            return new JsonResponse(['error' => 'La page a expiré : rechargez-la.'], 400);
        }
        try {
            $this->practice->highlight($user, $ref, $p->getString('couleur'));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        return new JsonResponse(['surlignages' => (object) $this->practice->forChapter($user, $ref->book, $ref->chapter)['highlights']]);
    }

    /** Tous mes surlignages et notes, dans l'ordre de la Bible, avec filtres. */
    #[Route('', name: 'overview', methods: ['GET'])]
    public function overview(Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $q = $request->query;
        $book = isset(BibleBooks::BOOKS[$q->getString('livre')]) ? $q->getString('livre') : null;
        $color = isset(BibleHighlight::COLORS[$q->getString('couleur')]) ? $q->getString('couleur') : null;
        $type = isset(BiblePractice::NOTE_TYPES[$q->getString('type')]) ? $q->getString('type') : null;

        return $this->render('bible/mine.html.twig', [
            'groups' => $this->practice->overview($user, $book, $color, $type),
            'filters' => ['livre' => $book, 'couleur' => $color, 'type' => $type],
        ]);
    }

    #[Route('/pratique', name: 'practice', methods: ['POST'])]
    public function practice(Request $request): RedirectResponse
    {
        [$user, $ref, $back] = $this->read($request);
        if (!$ref) {
            return $back;
        }
        $p = $request->getPayload();
        $kind = $p->getString('kind');
        try {
            $this->practice->practice($user, $ref, $kind, $p->getString('title'), [
                'goal' => $p->getString('goal'), 'frequency' => $p->getString('frequency'), 'date' => $p->getString('date'),
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $back;
        }
        $where = ['action' => 'dans votre Plan de Croissance', 'rituel' => 'dans vos rituels', 'agenda' => 'dans votre agenda'][$kind];
        $this->addFlash('success', 'C\'est noté '.$where.', avec son passage : '.$ref->label().'.');

        return $back;
    }

    /** @return array{0: User, 1: ?BibleReference, 2: RedirectResponse} */
    private function read(Request $request): array
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        $p = $request->getPayload();
        $ref = BibleReference::fromKey($p->getString('ref'));
        $translation = BibleLibrary::isTranslation($p->getString('traduction')) ? $p->getString('traduction') : BibleLibrary::DEFAULT;
        if (!$this->isCsrfTokenValid('bible_practice', $p->getString('_token')) || !$ref || !$this->bible->chapter(BibleLibrary::DEFAULT, $ref->book, $ref->chapter)) {
            $this->addFlash('error', 'La page a expiré : réessayez.');

            return [$user, null, $this->redirectToRoute('app_bible_index')];
        }
        $params = ['livre' => BibleBooks::slug($ref->book), 'chapitre' => $ref->chapter] + (BibleLibrary::DEFAULT !== $translation ? ['traduction' => $translation] : []);

        return [$user, $ref, $this->redirect($this->generateUrl('app_bible_chapter', $params).'#mes-notes')];
    }
}
