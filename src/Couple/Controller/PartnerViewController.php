<?php

namespace App\Couple\Controller;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Service\CoupleService;
use App\Couple\Service\PartnerViewService;
use App\Personnalite\Psychometrie\Content;
use App\Personnalite\Psychometrie\DiscBank;
use App\Personnalite\Psychometrie\ObserverItemBank;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** « Le regard de mon conjoint » (RFC-003, lot R1) : présentation, questionnaire, résultat, retrait. */
class PartnerViewController extends AbstractController
{
    public function __construct(private readonly CoupleService $couples, private readonly PartnerViewService $views)
    {
    }

    #[Route('/couple/regard', name: 'app_couple_regard', methods: ['GET'])]
    public function index(): Response
    {
        $couple = $this->usableCouple();
        if (null === $couple) {
            return $this->redirectToRoute('app_couple');
        }
        $state = $this->views->state($couple, $this->user());
        $ofMe = $state['ofMe'];

        return $this->render('couple/regard/index.html.twig', $state + [
            'couple' => $couple,
            'minutes' => 15,
            'result' => $ofMe ? $this->presentation($ofMe->getScores() ?? []) : null,
        ]);
    }

    #[Route('/couple/regard/questionnaire/{page}', name: 'app_couple_regard_page', requirements: ['page' => '\d+'], defaults: ['page' => 0], methods: ['GET', 'POST'])]
    public function page(int $page, Request $request): Response
    {
        $couple = $this->usableCouple();
        if (null === $couple) {
            return $this->redirectToRoute('app_couple');
        }
        $view = $this->views->draft($couple, $this->user());
        if (null === $view) {
            $this->addFlash('info', 'Vous avez déjà rempli votre regard. Vous pourrez le refaire plus tard.');

            return $this->redirectToRoute('app_couple_regard');
        }
        $pages = ObserverItemBank::pages();
        $next = $this->views->nextPage($view);
        // Pas de saut en avant : on reprend à la première page incomplète
        if ($page < 1 || $page > $next) {
            return $this->redirectToRoute('app_couple_regard_page', ['page' => $next]);
        }
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }
            try {
                $this->views->savePage($view, $page, $request->request->all('r'), $request->request->all('disc'));
                if ($view->isCompleted()) {
                    $this->addFlash('success', 'Merci : votre regard sur '.$view->getSubject()->getDisplayName().' est enregistré.');

                    return $this->redirectToRoute('app_couple_regard');
                }

                return $this->redirectToRoute('app_couple_regard_page', ['page' => $page + 1]);
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
        }
        $name = $view->getSubject()->getDisplayName();
        $answers = $view->getAnswers();

        return $this->render('couple/regard/page.html.twig', [
            'couple' => $couple,
            'partner' => $view->getSubject(),
            'page' => $page,
            'pages' => $pages,
            'error' => $error,
            'scale' => Content::get('couple.regard')['scale'],
            'items' => $page < $pages ? array_map(static fn (string $f) => [
                'facet' => $f,
                'text' => ObserverItemBank::text($f, $name),
                'value' => $request->request->all('r')[$f] ?? $answers['ipip:'.ObserverItemBank::ITEM_OF_FACET[$f]] ?? null,
            ], ObserverItemBank::facetsOfPage($page)) : [],
            'blocks' => $page === $pages ? array_map(static fn (int $b) => [
                'block' => $b,
                'words' => DiscBank::shuffled($b),
                'most' => $request->request->all('disc')[$b]['most'] ?? substr((string) ($answers['disc:'.$b] ?? ''), 0, 1),
                'least' => $request->request->all('disc')[$b]['least'] ?? substr((string) ($answers['disc:'.$b] ?? ''), 1, 1),
            ], ObserverItemBank::DISC_BLOCKS) : [],
        ], new Response(null, $error ? 422 : 200));
    }

    #[Route('/couple/regard/retirer', name: 'app_couple_regard_withdraw', methods: ['POST'])]
    public function withdraw(Request $request): Response
    {
        $couple = $this->usableCouple();
        if (null === $couple || !$this->isCsrfTokenValid('couple', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $this->views->withdraw($couple, $this->user());
        $this->addFlash('success', 'Vos réponses sont effacées.');

        return $this->redirectToRoute('app_couple_regard');
    }

    /** Dimensions avec un niveau en mots, type et style DISC : jamais de facette (une phrase par facette ne suffit pas). */
    private function presentation(array $scores): array
    {
        $labels = \App\Personnalite\Psychometrie\IpipItemBank::DOMAINS;
        $what = Content::get('bigfive.domains');
        $domains = [];
        foreach (['E', 'A', 'C', 'N', 'O'] as $d) {
            if (!isset($scores['domains'][$d])) {
                continue;
            }
            $s = (float) $scores['domains'][$d];
            $domains[] = [
                'key' => $d, 'label' => $labels[$d], 'score' => $s, 'what' => $what[$d]['what'] ?? '',
                'level' => $s >= 60 ? 'high' : ($s <= 40 ? 'low' : 'mid'),
            ];
        }
        $type = null;
        if ($scores['type']['code'] ?? null) {
            $code = $scores['type']['code'];
            $type = ['code' => $code, 'name' => Content::get('type.types')[$code][0] ?? $code];
        }
        $disc = null;
        if ($scores['disc']['primary'] ?? null) {
            $dims = Content::get('disc.dimensions');
            $p = $scores['disc']['primary'];
            $s = $scores['disc']['secondary'] ?? null;
            $disc = ['primary' => $dims[$p]['name'] ?? $p, 'secondary' => $s ? ($dims[$s]['name'] ?? $s) : null, 'essence' => $dims[$p]['essence'] ?? ''];
        }

        return ['domains' => $domains, 'type' => $type, 'disc' => $disc];
    }

    private function usableCouple(): ?Couple
    {
        $couple = $this->couples->coupleOf($this->user());

        return $couple && $couple->isActive() && $this->couples->canUse($couple) ? $couple : null;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = $this->getUser();

        return $user;
    }
}
