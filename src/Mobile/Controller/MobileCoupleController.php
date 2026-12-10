<?php

namespace App\Mobile\Controller;

use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleProposal;
use App\Couple\Entity\CoupleItem;
use App\Couple\Entity\CoupleReview;
use App\Couple\Service\CoupleSanctuaryService;
use App\Couple\Service\CoupleService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * API mobile du Sanctuaire du Couple 360 (RFC-001).
 */
#[IsGranted('ROLE_USER')]
#[Route('/api/mobile/v1/couple')]
final class MobileCoupleController extends AbstractController
{
    use MobileJsonTrait;

    public function __construct(
        private readonly CoupleService $coupleService,
        private readonly CoupleSanctuaryService $sanctuary,
        private readonly EntityManagerInterface $em,
        private readonly \App\Couple\Service\CoupleSanctuaryTexts $texts,
        private readonly \App\Couple\Service\CoupleProposals $proposals,
    ) {
    }

    /**
     * Vérifie que l'utilisateur appartient à un couple actif et autorisé (les deux conjoints PRO / Duo).
     * Retourne soit le Couple, soit une JsonResponse d'erreur.
     */
    private function requireUsableCouple(): Couple|JsonResponse
    {
        $user = $this->currentMobileUser();
        $couple = $this->coupleService->coupleOf($user);

        if (null === $couple) {
            // Invitation en attente à son adresse : l'appli affiche ce message tel quel (08/12/2026)
            $invitation = $this->coupleService->pendingInvitationFor($user);
            if (null !== $invitation) {
                return $this->jsonError($invitation->getPartnerA()->getDisplayName().' vous invite à bâtir votre couple. Acceptez l\'invitation sur le site KIINI SAWA, rubrique Couple.', Response::HTTP_FORBIDDEN, 'no_couple');
            }

            return $this->jsonError('Aucun espace couple associé à votre compte.', Response::HTTP_FORBIDDEN, 'no_couple');
        }
        if (!$couple->isActive()) {
            return $this->jsonError('En attente que votre conjoint rejoigne votre espace couple.', Response::HTTP_FORBIDDEN, 'couple_pending');
        }
        if (!$this->coupleService->canUse($couple)) {
            return $this->jsonError('L\'espace couple nécessite que les deux conjoints soient PRO (ou abonnés Duo).', Response::HTTP_FORBIDDEN, 'couple_locked');
        }

        return $couple;
    }

    #[Route('/accueil', name: 'api_mobile_v1_couple_home', methods: ['GET'])]
    public function home(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $me = $this->currentMobileUser();

        return $this->jsonNoStore($this->sanctuary->homeData($couple, $me) + [
            'proposals' => $this->proposals->serializeAll($this->proposals->pending($couple), $me),
        ]);
    }

    #[Route('/projets', name: 'api_mobile_v1_couple_projects_list', methods: ['GET'])]
    public function listProjects(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $items = array_map(
            fn (CoupleItem $i) => $this->sanctuary->serializeItem($i),
            $couple->itemsOfKind('PROJECT')
        );

        return $this->jsonNoStore([
            'categories' => CoupleService::PROJECT_CATEGORIES,
            'projects' => $items,
        ]);
    }

    #[Route('/projets', name: 'api_mobile_v1_couple_projects_create', methods: ['POST'])]
    public function createProject(Request $request): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $body = $this->decodeJson($request) ?? [];
        try {
            $item = $this->coupleService->addItem($couple, $this->currentMobileUser(), 'PROJECT', [
                'title' => (string) ($body['title'] ?? ''),
                'category' => (string) ($body['category'] ?? 'DO'),
                'deadline' => $body['deadline'] ?? null,
                'details' => $body['details'] ?? null,
                'progress' => $body['progress'] ?? 0,
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->jsonNoStore(['project' => $this->sanctuary->serializeItem($item)], Response::HTTP_CREATED);
    }

    #[Route('/projets/{id}', name: 'api_mobile_v1_couple_projects_update', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    public function updateProject(int $id, Request $request): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $item = $this->em->getRepository(CoupleItem::class)->find($id);
        if (!$item || $item->getCouple() !== $couple || 'PROJECT' !== $item->getKind()) {
            return $this->jsonError('Projet introuvable.', Response::HTTP_NOT_FOUND);
        }

        $body = $this->decodeJson($request) ?? [];
        $this->coupleService->updateItem($item, $body);

        return $this->jsonNoStore(['project' => $this->sanctuary->serializeItem($item)]);
    }

    #[Route('/projets/{id}', name: 'api_mobile_v1_couple_projects_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteProject(int $id): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $item = $this->em->getRepository(CoupleItem::class)->find($id);
        if (!$item || $item->getCouple() !== $couple || 'PROJECT' !== $item->getKind()) {
            return $this->jsonError('Projet introuvable.', Response::HTTP_NOT_FOUND);
        }

        $this->em->remove($item);
        $this->em->flush();

        return $this->jsonNoStore(['deleted' => true]);
    }

    #[Route('/intentions', name: 'api_mobile_v1_couple_intentions_list', methods: ['GET'])]
    public function listIntentions(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        // Les intentions exaucées (Mur des grâces) sont à part : « intentions » ne garde que celles en prière.
        $open = $answered = [];
        foreach ($couple->itemsOfKind('INTENTION') as $i) {
            if ('ANSWERED' === $i->getCategory()) {
                $answered[] = $this->sanctuary->serializeItem($i);
            } else {
                $open[] = $this->sanctuary->serializeItem($i);
            }
        }

        return $this->jsonNoStore(['intentions' => $open, 'answered' => $answered]);
    }

    #[Route('/intentions', name: 'api_mobile_v1_couple_intentions_create', methods: ['POST'])]
    public function createIntention(Request $request): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $body = $this->decodeJson($request) ?? [];
        try {
            $item = $this->coupleService->addItem($couple, $this->currentMobileUser(), 'INTENTION', [
                'title' => (string) ($body['title'] ?? ''),
                'details' => $body['details'] ?? null,
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->jsonNoStore(['intention' => $this->sanctuary->serializeItem($item)], Response::HTTP_CREATED);
    }

    #[Route('/intentions/{id}', name: 'api_mobile_v1_couple_intentions_delete', requirements: ['id' => '\d+'], methods: ['DELETE'])]
    public function deleteIntention(int $id): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $item = $this->em->getRepository(CoupleItem::class)->find($id);
        if (!$item || $item->getCouple() !== $couple || 'INTENTION' !== $item->getKind()) {
            return $this->jsonError('Intention introuvable.', Response::HTTP_NOT_FOUND);
        }

        $this->em->remove($item);
        $this->em->flush();

        return $this->jsonNoStore(['deleted' => true]);
    }

    #[Route('/defis', name: 'api_mobile_v1_couple_challenges_catalog', methods: ['GET'])]
    public function challengesCatalog(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $active = $this->sanctuary->activeChallenge($couple);
        $catalog = array_values(array_map(
            static fn (array $c) => [
                'code' => $c['code'],
                'title' => $c['title'],
                'subtitle' => $c['subtitle'],
                'theme' => $c['theme'],
                'durationDays' => $c['durationDays'],
            ],
            $this->texts->challenges()
        ));

        return $this->jsonNoStore([
            'active' => $active ? $this->sanctuary->serializeChallenge($active, $this->currentMobileUser()) : null,
            'catalog' => $catalog,
            'proposals' => $this->proposals->serializeAll(array_values($this->proposals->pendingByCode($couple, CoupleProposal::CHALLENGE)), $this->currentMobileUser()),
            'partnerName' => $couple->partnerOf($this->currentMobileUser())?->getDisplayName(),
        ]);
    }

    #[Route('/defis/commencer', name: 'api_mobile_v1_couple_challenges_start', methods: ['POST'])]
    public function startChallenge(Request $request): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $body = $this->decodeJson($request) ?? [];
        $code = trim((string) ($body['code'] ?? ''));
        // Depuis le 10/12/2026 : le défi est proposé au conjoint ; il ne démarre qu'une fois accepté (ou proposé par les deux)
        return $this->proposeResponse($couple, CoupleProposal::CHALLENGE, $code, $body);
    }

    #[Route('/defis/valider-jour', name: 'api_mobile_v1_couple_challenges_check_day', methods: ['POST'])]
    public function checkChallengeDay(Request $request): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $body = $this->decodeJson($request) ?? [];
        $note = isset($body['note']) ? (string) $body['note'] : null;

        try {
            $challenge = $this->sanctuary->checkChallengeDay($couple, $this->currentMobileUser(), $note);
        } catch (\DomainException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_CONFLICT);
        }

        return $this->jsonNoStore([
            'streakDays' => $couple->getStreakDays(),
            'challenge' => $this->sanctuary->serializeChallenge($challenge, $this->currentMobileUser()),
        ]);
    }

    #[Route('/meditations', name: 'api_mobile_v1_couple_meditations_catalog', methods: ['GET'])]
    public function meditationsCatalog(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $active = $this->sanctuary->activeMeditation($couple);
        $catalog = array_values(array_map(
            static fn (array $m) => [
                'code' => $m['code'],
                'title' => $m['title'],
                'subtitle' => $m['subtitle'],
                'durationMinutes' => $m['durationMinutes'],
                'totalSteps' => \count($m['steps']),
            ],
            $this->texts->meditations()
        ));

        return $this->jsonNoStore([
            'active' => $active ? $this->sanctuary->serializeMeditation($active, $this->currentMobileUser()) : null,
            'catalog' => $catalog,
            'proposals' => $this->proposals->serializeAll(array_values($this->proposals->pendingByCode($couple, CoupleProposal::MEDITATION)), $this->currentMobileUser()),
            'partnerName' => $couple->partnerOf($this->currentMobileUser())?->getDisplayName(),
        ]);
    }

    #[Route('/meditations/commencer', name: 'api_mobile_v1_couple_meditations_start', methods: ['POST'])]
    public function startMeditation(Request $request): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $body = $this->decodeJson($request) ?? [];
        $code = trim((string) ($body['code'] ?? ''));
        // Depuis le 10/12/2026 : le parcours est proposé au conjoint ; il ne démarre qu'une fois accepté
        return $this->proposeResponse($couple, CoupleProposal::MEDITATION, $code, $body);
    }

    #[Route('/meditations/valider-etape', name: 'api_mobile_v1_couple_meditations_complete_step', methods: ['POST'])]
    public function completeMeditationStep(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        try {
            $meditation = $this->sanctuary->completeMeditationStep($couple, $this->currentMobileUser());
        } catch (\DomainException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_CONFLICT);
        }

        return $this->jsonNoStore([
            'streakDays' => $couple->getStreakDays(),
            'meditation' => $this->sanctuary->serializeMeditation($meditation, $this->currentMobileUser()),
        ]);
    }

    #[Route('/signal', name: 'api_mobile_v1_couple_ping', methods: ['POST'])]
    public function ping(Request $request): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $body = $this->decodeJson($request) ?? [];
        $preset = trim((string) ($body['preset'] ?? 'pensee'));
        $message = isset($body['message']) ? (string) $body['message'] : null;

        try {
            $this->sanctuary->sendPing($couple, $this->currentMobileUser(), $preset, $message);
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\DomainException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_CONFLICT);
        }

        return $this->jsonNoStore(['sent' => true]);
    }

    // ── Propositions entre conjoints (10/12/2026) ─────────────

    /** Propositions en attente (parcours, défis, livres à lire ensemble) et retraite à confirmer. */
    #[Route('/propositions', name: 'api_mobile_v1_couple_proposals', methods: ['GET'])]
    public function proposals(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }
        $me = $this->currentMobileUser();
        $retreat = $this->sanctuary->serializeRetreat($this->sanctuary->currentRetreat($couple), $me);

        return $this->jsonNoStore([
            'proposals' => $this->proposals->serializeAll($this->proposals->pending($couple), $me),
            'retreat' => null !== $retreat && 'pending' === $retreat['status'] ? $retreat : null,
        ]);
    }

    #[Route('/propositions/{id}/accepter', name: 'api_mobile_v1_couple_proposal_accept', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function acceptProposal(int $id): JsonResponse
    {
        return $this->answer($id, fn (CoupleProposal $p) => $this->proposals->accept($p, $this->currentMobileUser()));
    }

    /** Décliner : { note? } (un mot facultatif, transmis à celui qui a proposé). */
    #[Route('/propositions/{id}/decliner', name: 'api_mobile_v1_couple_proposal_decline', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function declineProposal(int $id, Request $request): JsonResponse
    {
        $body = $this->decodeJson($request) ?? [];
        $note = isset($body['note']) ? mb_substr((string) $body['note'], 0, 255) : null;

        return $this->answer($id, fn (CoupleProposal $p) => $this->proposals->decline($p, $this->currentMobileUser(), $note));
    }

    #[Route('/propositions/{id}/retirer', name: 'api_mobile_v1_couple_proposal_withdraw', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function withdrawProposal(int $id): JsonResponse
    {
        return $this->answer($id, fn (CoupleProposal $p) => $this->proposals->withdraw($p, $this->currentMobileUser()));
    }

    /** @param callable(CoupleProposal): void $action */
    private function answer(int $id, callable $action): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }
        $proposal = $this->em->find(CoupleProposal::class, $id);
        if (null === $proposal || $proposal->getCouple() !== $couple) {
            return $this->jsonError('Proposition introuvable.', Response::HTTP_NOT_FOUND);
        }
        try {
            $action($proposal);
        } catch (\DomainException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_CONFLICT);
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->jsonNoStore(['proposal' => $this->proposals->serialize($proposal, $this->currentMobileUser())]);
    }

    /**
     * Réponse commune de « commencer » : 202 et la proposition quand elle attend l'accord du conjoint ;
     * 201 avec le défi ou le parcours quand les deux l'avaient proposé (il démarre).
     *
     * @param array<string, mixed> $body
     */
    private function proposeResponse(Couple $couple, string $kind, string $code, array $body): JsonResponse
    {
        $me = $this->currentMobileUser();
        try {
            $proposal = $this->proposals->propose($couple, $me, $kind, $code, isset($body['note']) ? mb_substr((string) $body['note'], 0, 255) : null);
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\DomainException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_CONFLICT);
        }
        $started = CoupleProposal::ACCEPTED === $proposal->getStatus();
        $payload = ['proposal' => $this->proposals->serialize($proposal, $me), 'started' => $started];
        if (CoupleProposal::CHALLENGE === $kind) {
            $active = $started ? $this->sanctuary->activeChallenge($couple) : null;
            $payload['challenge'] = $active ? $this->sanctuary->serializeChallenge($active, $me) : null;
        } else {
            $active = $started ? $this->sanctuary->activeMeditation($couple) : null;
            $payload['meditation'] = $active ? $this->sanctuary->serializeMeditation($active, $me) : null;
        }

        return $this->jsonNoStore($payload, $started ? Response::HTTP_CREATED : Response::HTTP_ACCEPTED);
    }

    #[Route('/retraite', name: 'api_mobile_v1_couple_retreat_get', methods: ['GET'])]
    public function getRetreat(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        return $this->jsonNoStore(['retreat' => $this->sanctuary->serializeRetreat($this->sanctuary->currentRetreat($couple), $this->currentMobileUser())]);
    }

    /** Proposer un temps de retraite : { startsOn: "AAAA-MM-JJ", endsOn: "AAAA-MM-JJ", note? }. Compte une fois confirmé par l'autre. */
    #[Route('/retraite/proposer', name: 'api_mobile_v1_couple_retreat_propose', methods: ['POST'])]
    public function proposeRetreat(Request $request): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $body = $this->decodeJson($request) ?? [];
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($body['startsOn'] ?? ''));
        $end = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($body['endsOn'] ?? ''));
        if (!$start || !$end) {
            return $this->jsonError('Indiquez une date de début et une date de fin.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            $retreat = $this->sanctuary->proposeRetreat($couple, $this->currentMobileUser(), $start, $end, isset($body['note']) ? (string) $body['note'] : null);
        } catch (\InvalidArgumentException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\DomainException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_CONFLICT);
        }

        return $this->jsonNoStore(['retreat' => $this->sanctuary->serializeRetreat($retreat, $this->currentMobileUser())], Response::HTTP_CREATED);
    }

    #[Route('/retraite/confirmer', name: 'api_mobile_v1_couple_retreat_confirm', methods: ['POST'])]
    public function confirmRetreat(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }
        try {
            $retreat = $this->sanctuary->confirmRetreat($couple, $this->currentMobileUser());
        } catch (\DomainException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_CONFLICT);
        }

        return $this->jsonNoStore(['retreat' => $this->sanctuary->serializeRetreat($retreat, $this->currentMobileUser())]);
    }

    #[Route('/retraite/arreter', name: 'api_mobile_v1_couple_retreat_stop', methods: ['POST'])]
    public function stopRetreat(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }
        try {
            $this->sanctuary->stopRetreat($couple, $this->currentMobileUser());
        } catch (\DomainException $e) {
            return $this->jsonError($e->getMessage(), Response::HTTP_CONFLICT);
        }

        return $this->jsonNoStore(['retreat' => null]);
    }

    #[Route('/revue', name: 'api_mobile_v1_couple_review_get', methods: ['GET'])]
    public function getReview(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $month = new \DateTimeImmutable('first day of this month midnight');
        $current = $this->coupleService->reviewFor($couple, $month);
        $history = array_map(
            static fn (CoupleReview $r) => [
                'id' => $r->getId(),
                'month' => $r->getMonth()->format('Y-m'),
                'answers' => $r->getAnswers(),
                'updatedAt' => $r->getUpdatedAt()->format('Y-m-d'),
                'updatedBy' => $r->getUpdatedBy()?->getDisplayName(),
                'nextDate' => $r->getNextDate()?->format('Y-m-d'),
            ],
            \array_slice($this->coupleService->reviews($couple), 0, 6)
        );

        $questions = [];
        foreach (CoupleReview::QUESTIONS as $key => [$label, $hint]) {
            $questions[] = ['key' => $key, 'label' => $label, 'hint' => $hint];
        }

        return $this->jsonNoStore([
            'currentMonth' => $month->format('Y-m'),
            'questions' => $questions,
            'currentAnswers' => $current?->getAnswers() ?? [],
            'currentNextDate' => $current?->getNextDate()?->format('Y-m-d'),
            'history' => $history,
        ]);
    }

    #[Route('/revue', name: 'api_mobile_v1_couple_review_save', methods: ['POST'])]
    public function saveReview(Request $request): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $body = $this->decodeJson($request) ?? [];
        $answers = \is_array($body['answers'] ?? null) ? $body['answers'] : [];

        $nextDate = \array_key_exists('nextDate', $body) ? (string) ($body['nextDate'] ?? '') : null;
        $review = $this->coupleService->saveReview($couple, $this->currentMobileUser(), $answers, $nextDate);
        $couple->recordActivity();
        $this->em->flush();

        return $this->jsonNoStore([
            'saved' => true,
            'streakDays' => $couple->getStreakDays(),
            'review' => [
                'id' => $review->getId(),
                'month' => $review->getMonth()->format('Y-m'),
                'answers' => $review->getAnswers(),
                'updatedAt' => $review->getUpdatedAt()->format('Y-m-d'),
                'updatedBy' => $review->getUpdatedBy()?->getDisplayName(),
                'nextDate' => $review->getNextDate()?->format('Y-m-d'),
            ],
        ]);
    }

    #[Route('/rapport', name: 'api_mobile_v1_couple_report', methods: ['GET'])]
    public function getReport(): JsonResponse
    {
        $couple = $this->requireUsableCouple();
        if ($couple instanceof JsonResponse) {
            return $couple;
        }

        $raw = $this->coupleService->crossReport($couple);

        return $this->jsonNoStore([
            'partnerA' => [
                'name' => $raw['people'][0]['user']->getDisplayName(),
                'sharesTests' => $raw['people'][0]['shares'],
                'hasProfile' => null !== $raw['people'][0]['profile'],
            ],
            'partnerB' => [
                'name' => $raw['people'][1]['user']->getDisplayName(),
                'sharesTests' => $raw['people'][1]['shares'],
                'hasProfile' => null !== $raw['people'][1]['profile'],
            ],
            'domains' => array_values($raw['domains']),
            'styles' => $raw['styles'],
            'types' => $raw['types'],
            'enneagram' => $raw['enneagram'],
        ]);
    }
}
