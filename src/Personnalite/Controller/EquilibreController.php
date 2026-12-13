<?php

namespace App\Personnalite\Controller;

use App\Compte\Entity\User;
use App\Personnalite\Entity\ProfileTest;
use App\Personnalite\Service\EquilibreV2;
use App\Personnalite\Psychometrie\Content;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Équilibre de Vie, version 2 : écran d'entrée, parties 1 et 2 (un écran par cercle, puis la place voulue), puis la
 * partie 3 sur le cercle prioritaire, sur un second écran après l'envoi.
 *
 * Les adresses /mes-tests/equilibre/passer passent avant celles de PersonalityController (priorité 10), qui sert
 * toujours Hygiène de Vie. Le rapport reste servi par PersonalityController::result() (SelfAssessmentReport).
 */
#[Route('/mes-tests/equilibre', name: 'app_equilibre_')]
class EquilibreController extends AbstractController
{
    private const CSRF = 'personality_test_equilibre';
    private const CSRF_FOLLOW_UP = 'equilibre_suite';
    private const MAX_DIFFERENT = 1000;
    private const MAX_ACTION = 300;
    /** Jour et moment de l'action (question 4). Textes enregistrés tels quels avec le résultat. */
    private const DAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
    private const MOMENTS = ['Le matin', 'À midi', 'L\'après-midi', 'Le soir'];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/passer', name: 'take', methods: ['GET'], priority: 10)]
    public function take(): Response
    {
        return $this->render('personnalite/equilibre/take.html.twig', [
            'c' => EquilibreV2::content(),
            'circles' => Content::get('self.equilibre'),
        ]);
    }

    #[Route('/passer', name: 'submit', methods: ['POST'], priority: 10)]
    public function submit(Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }
        if (!$this->isCsrfTokenValid(self::CSRF, $request->request->getString('_csrf_token'))) {
            $this->addFlash('error', 'La page a expiré. Vos réponses n\'ont pas été enregistrées : merci de recommencer.');

            return $this->redirectToRoute('app_personality_take', ['type' => 'equilibre']);
        }
        $data = EquilibreV2::fromAnswers($request->request->all('s'), $request->request->all('b'), $request->request->all('a'));
        if (null === $data) {
            $this->addFlash('error', 'Certaines réponses ne nous sont pas parvenues. Vos réponses n\'ont pas été enregistrées : merci de recommencer.');

            return $this->redirectToRoute('app_personality_take', ['type' => 'equilibre']);
        }

        $analysis = EquilibreV2::analyse($data);
        $test = (new ProfileTest())->setUser($user)->setType('EQUILIBRE')->setDate(new \DateTime())
            ->setResult((string) json_encode($data, \JSON_UNESCAPED_UNICODE))->setInsights(EquilibreV2::insights($analysis['size']));
        $this->em->persist($test);
        $this->em->flush();

        return $this->afterStep($test, $data);
    }

    /** Partie 3 : départager une égalité, puis les questions 1 et 2, puis les questions 3 et 4. */
    #[Route('/suite/{id}', name: 'follow_up', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function followUp(int $id, Request $request): Response
    {
        $test = $this->em->getRepository(ProfileTest::class)->findOneBy(['id' => $id, 'user' => $this->getUser(), 'type' => 'EQUILIBRE']);
        $data = $test ? json_decode((string) $test->getResult(), true) : null;
        if (!\is_array($data) || !EquilibreV2::isV2($data)) {
            throw $this->createNotFoundException();
        }
        $step = EquilibreV2::nextStep($data);
        if (null === $step) {
            return $this->redirectToRoute('app_personality_result', ['type' => 'equilibre', 'id' => $id]);
        }
        $analysis = EquilibreV2::analyse($data);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(self::CSRF_FOLLOW_UP, $request->request->getString('_csrf_token'))) {
                $this->addFlash('error', 'La page a expiré. Vos réponses n\'ont pas été enregistrées : merci de recommencer.');

                return $this->redirectToRoute('app_equilibre_follow_up', ['id' => $id]);
            }
            $saved = $this->save($step, $data, $analysis, $request);
            if (null === $saved) {
                $this->addFlash('error', 'Certaines réponses ne nous sont pas parvenues. Vos réponses n\'ont pas été enregistrées : merci de recommencer.');

                return $this->redirectToRoute('app_equilibre_follow_up', ['id' => $id]);
            }
            $test->setResult((string) json_encode($saved, \JSON_UNESCAPED_UNICODE));
            $this->em->flush();

            return $this->afterStep($test, $saved);
        }

        $circles = Content::get('self.equilibre');
        $circle = 'action' === $step ? $analysis['focus'] : $analysis['priority'];

        return $this->render('personnalite/equilibre/follow_up.html.twig', [
            'c' => EquilibreV2::content(),
            'circles' => $circles,
            'step' => $step,
            'test' => $test,
            'analysis' => $analysis,
            'circle' => $circle,
            'score' => null !== $circle ? $analysis['s'][$circle] : null,
            'steps' => null !== $circle ? EquilibreV2::steps($circle, $analysis['s'][$circle]) : [],
            'days' => self::DAYS,
            'moments' => self::MOMENTS,
        ]);
    }

    private function afterStep(ProfileTest $test, array $data): Response
    {
        if (null !== EquilibreV2::nextStep($data)) {
            return $this->redirectToRoute('app_equilibre_follow_up', ['id' => $test->getId()]);
        }
        $this->addFlash('success', 'Test complété ! Voici vos résultats.');

        return $this->redirectToRoute('app_personality_result', ['type' => 'equilibre', 'id' => $test->getId()]);
    }

    /** Ajoute au résultat les réponses de l'étape ; null si une réponse attendue manque ou n'est pas valable. */
    private function save(string $step, array $data, array $analysis, Request $request): ?array
    {
        $in = $request->request;
        if ('choix' === $step) {
            $choice = $in->getString('choice');
            if (!\in_array($choice, $analysis['tie'], true)) {
                return null;
            }

            return ['choice' => $choice] + $data;
        }
        if ('contexte' === $step) {
            $since = $in->getString('since');
            $chosen = $in->getString('chosen');
            if (!\in_array($since, ['0', '1', '2', '3'], true) || !\in_array($chosen, ['0', '1'], true)) {
                return null;
            }
            $data['followUp'] = ['circle' => $analysis['priority'], 'since' => (int) $since, 'chosen' => (int) $chosen];

            return $data;
        }

        // Questions 3 et 4, sur le cercle prioritaire (ou le suivant, après un creux choisi)
        $circle = $analysis['focus'];
        $steps = EquilibreV2::steps($circle, $analysis['s'][$circle]);
        $pick = $in->getString('action');
        $action = ctype_digit($pick) && isset($steps[(int) $pick]) ? $steps[(int) $pick] : trim($in->getString('action_text'));
        $day = $in->getString('day');
        $moment = $in->getString('moment');
        if ('' === $action || mb_strlen($action) > self::MAX_ACTION
            || !\in_array($day, self::DAYS, true) || !\in_array($moment, self::MOMENTS, true)) {
            return null;
        }
        $different = trim($in->getString('different'));
        $data['followUp'] += [
            'target' => $circle,
            'different' => '' === $different || $analysis['s'][$circle] >= 10 ? null : mb_substr($different, 0, self::MAX_DIFFERENT),
            'action' => $action,
            'day' => $day,
            'moment' => $moment,
        ];

        return $data;
    }
}
