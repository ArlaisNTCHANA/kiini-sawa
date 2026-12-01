<?php

namespace App\Bible\Controller;

use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use App\Bible\Service\BiblePractice;
use App\Bible\Service\BibleReference;
use App\Compte\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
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
        $this->practice->addNote($user, $ref, $content, $request->getPayload()->getString('type'));
        $this->addFlash('success', 'Votre note sur '.$ref->label().' est enregistrée. Elle est aussi dans votre journal.');

        return $back;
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
