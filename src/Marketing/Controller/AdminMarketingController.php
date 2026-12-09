<?php

namespace App\Marketing\Controller;

use App\Marketing\Entity\MarketingPublication;
use App\Marketing\Repository\MarketingPublicationRepository;
use App\Marketing\Service\MarketingLibrary;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin › Marketing (09/12/2026) : le message, la réserve d'idées par réseau, le calendrier. Rien n'est publié d'ici :
 * l'administrateur copie le texte, télécharge l'image, publie lui-même, puis le note « publié ».
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/marketing')]
class AdminMarketingController extends AbstractController
{
    private const CSRF = 'admin_marketing';

    public function __construct(
        private readonly MarketingLibrary $library,
        private readonly MarketingPublicationRepository $publications,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'admin_marketing', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $theme = $request->query->getString('theme');
        $network = $request->query->getString('reseau');
        $state = $request->query->getString('etat'); // a-publier, publie
        $month = $request->query->getInt('mois');
        $tracking = $this->publications->byIdea();
        $ideas = [];
        foreach ($this->library->ideas() as $id => $idea) {
            if ('' !== $theme && $idea['theme'] !== $theme) {
                continue;
            }
            if ($month > 0 && $idea['month'] !== $month) {
                continue;
            }
            if ('' !== $network && null === $this->library->text($idea, $network)) {
                continue;
            }
            $networks = $this->networksOf($idea, $tracking[$id] ?? []);
            $relevant = '' !== $network ? array_intersect_key($networks, [$network => true]) : $networks;
            $published = array_filter($relevant, static fn ($n) => null !== $n['published']);
            if ('publie' === $state && [] === $published) {
                continue;
            }
            if ('a-publier' === $state && \count($published) === \count($relevant)) {
                continue;
            }
            $ideas[$id] = $idea + ['networks' => $networks, 'problems' => $this->library->problems($idea)];
        }

        return $this->render('admin/marketing/index.html.twig', [
            'ideas' => $ideas,
            'themes' => $this->library->themes(),
            'networks' => MarketingLibrary::NETWORKS,
            'sources' => MarketingLibrary::SOURCES,
            'filters' => ['theme' => $theme, 'reseau' => $network, 'etat' => $state, 'mois' => $month],
            'months' => array_values(array_unique(array_column($this->library->ideas(), 'month'))),
            'nextStart' => $this->nextStart($tracking),
            'agenda' => $this->agenda($tracking),
            'total' => \count($this->library->ideas()),
            'publishedCount' => array_sum(array_map(static fn (array $byNetwork) => \count(array_filter($byNetwork, static fn (MarketingPublication $p) => null !== $p->getPublishedOn())), $tracking)),
        ]);
    }

    #[Route('/idee/{id}', name: 'admin_marketing_idea', requirements: ['id' => '[a-z0-9\-]+'], methods: ['GET'])]
    public function idea(string $id, Request $request): Response
    {
        $idea = $this->library->idea($id) ?? throw $this->createNotFoundException();
        $tracking = $this->publications->byIdea()[$id] ?? [];
        $ids = array_keys($this->library->ideas());
        $pos = array_search($id, $ids, true);

        return $this->render('admin/marketing/idea.html.twig', [
            'idea' => $idea,
            'networks' => $this->networksOf($idea, $tracking, $request->getSchemeAndHttpHost()),
            'labels' => MarketingLibrary::NETWORKS,
            'themes' => $this->library->themes(),
            'sources' => MarketingLibrary::SOURCES,
            'problems' => $this->library->problems($idea),
            'previous' => false !== $pos && $pos > 0 ? $ids[$pos - 1] : null,
            'next' => false !== $pos && $pos < \count($ids) - 1 ? $ids[$pos + 1] : null,
        ]);
    }

    /** Une action sur une publication : publiée, pas encore, date prévue, texte retouché, texte d'origine. */
    #[Route('/idee/{id}/{network}', name: 'admin_marketing_update', requirements: ['id' => '[a-z0-9\-]+', 'network' => '[A-Za-z0-9]+'], methods: ['POST'])]
    public function update(string $id, string $network, Request $request): RedirectResponse
    {
        $idea = $this->library->idea($id) ?? throw $this->createNotFoundException();
        if (!isset(MarketingLibrary::NETWORKS[$network]) || null === $this->library->text($idea, $network)) {
            throw $this->createNotFoundException();
        }
        $back = $this->redirectToRoute('admin_marketing_idea', ['id' => $id, '_fragment' => 'reseau-'.strtolower($network)]);
        if (!$this->isCsrfTokenValid(self::CSRF, $request->request->getString('_csrf_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');

            return $back;
        }
        $p = $this->publications->findOneBy(['idea' => $id, 'network' => $network]) ?? new MarketingPublication($id, $network);
        $label = MarketingLibrary::NETWORKS[$network][0];
        switch ($request->request->getString('action')) {
            case 'published':
                $p->setPublishedOn(new \DateTimeImmutable('today'));
                $this->addFlash('success', 'Noté : publié sur '.$label.' aujourd\'hui.');
                break;
            case 'unpublished':
                $p->setPublishedOn(null);
                $this->addFlash('success', 'Remis « à publier » sur '.$label.'.');
                break;
            case 'plan':
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('date')) ?: null;
                $p->setPlannedOn($date);
                $this->addFlash('success', null !== $date ? 'Prévu le '.$date->format('d/m/Y').' sur '.$label.'.' : 'Date retirée.');
                break;
            case 'text':
                $text = $request->request->getString('text');
                if (mb_strlen($text) > 10000) {
                    $this->addFlash('error', 'Texte trop long.');

                    return $back;
                }
                $p->setText(trim($text) === trim((string) $this->library->text($idea, $network)) ? null : $text);
                $this->addFlash('success', 'Texte enregistré pour '.$label.'.');
                break;
            case 'reset':
                $p->setText(null);
                $this->addFlash('success', 'Texte d\'origine remis pour '.$label.'.');
                break;
            default:
                return $back;
        }
        $this->em->persist($p);
        $this->em->flush();

        return $back;
    }

    /**
     * Préparer le calendrier : à partir d'une date, chaque idée encore sans date reçoit le jour suggéré par l'ordre du
     * fichier (une idée par jour, tous ses réseaux le même jour). Les dates déjà choisies ne bougent pas.
     */
    #[Route('/calendrier', name: 'admin_marketing_plan', methods: ['POST'])]
    public function plan(Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(self::CSRF, $request->request->getString('_csrf_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');

            return $this->redirectToRoute('admin_marketing');
        }
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->request->getString('start'));
        if (false === $start) {
            $this->addFlash('error', 'Choisissez la date de la première publication.');

            return $this->redirectToRoute('admin_marketing');
        }
        $tracking = $this->publications->byIdea();
        $count = 0;
        $day = 0;
        foreach ($this->library->ideas() as $id => $idea) {
            // Une idée déjà datée ou publiée (même sur un seul réseau) garde ses dates et ne prend pas de jour :
            // le mois suivant s'enchaîne ainsi sans trou après le précédent.
            foreach ($tracking[$id] ?? [] as $p) {
                if (null !== $p->getPlannedOn() || null !== $p->getPublishedOn()) {
                    continue 2;
                }
            }
            $date = $start->modify('+'.$day.' days');
            ++$day;
            foreach (array_keys($idea['texts']) as $network) {
                if (!isset(MarketingLibrary::NETWORKS[$network])) {
                    continue;
                }
                $p = $tracking[$id][$network] ?? new MarketingPublication($id, $network);
                $p->setPlannedOn($date);
                $this->em->persist($p);
                ++$count;
            }
        }
        $this->em->flush();
        $this->addFlash('success', 0 === $count ? 'Tout avait déjà une date.' : $count.' publications ont reçu une date, à partir du '.$start->format('d/m/Y').'.');

        return $this->redirectToRoute('admin_marketing');
    }

    /**
     * Date proposée pour « Préparer le calendrier » : le lendemain de la dernière publication prévue, ou demain.
     *
     * @param array<string, array<string, MarketingPublication>> $tracking
     */
    private function nextStart(array $tracking): \DateTimeImmutable
    {
        $next = new \DateTimeImmutable('tomorrow');
        foreach ($tracking as $byNetwork) {
            foreach ($byNetwork as $p) {
                $after = $p->getPlannedOn()?->modify('+1 day');
                if (null !== $after && $after > $next) {
                    $next = $after;
                }
            }
        }

        return $next;
    }

    /**
     * @param array<string, MarketingPublication> $tracking
     *
     * @return array<string, array{text: string, original: string, edited: bool, link: string, planned: ?\DateTimeImmutable, published: ?\DateTimeImmutable}>
     */
    private function networksOf(array $idea, array $tracking, string $base = 'https://kiinisawa.com'): array
    {
        $out = [];
        foreach (array_keys(MarketingLibrary::NETWORKS) as $n) {
            $original = $this->library->text($idea, $n);
            if (null === $original) {
                continue;
            }
            $p = $tracking[$n] ?? null;
            $out[$n] = [
                'text' => $this->library->publishable($idea, $n, $p?->getText() ?? $original, $base), 'raw' => $p?->getText() ?? $original, 'original' => $original, 'edited' => null !== $p?->getText(),
                'link' => MarketingLibrary::trackedLink($idea, $n, $base),
                'planned' => $p?->getPlannedOn(), 'published' => $p?->getPublishedOn(),
            ];
        }

        return $out;
    }

    /**
     * Les 14 prochains jours : ce qui est prévu et pas encore publié (et ce qui est en retard).
     *
     * @param array<string, array<string, MarketingPublication>> $tracking
     *
     * @return array{late: list<array{idea: array, network: string, date: \DateTimeImmutable}>, days: array<string, list<array{idea: array, network: string}>>}
     */
    private function agenda(array $tracking): array
    {
        $today = new \DateTimeImmutable('today');
        $end = $today->modify('+13 days');
        $late = [];
        $days = [];
        foreach ($tracking as $id => $byNetwork) {
            $idea = $this->library->idea($id);
            if (null === $idea) {
                continue;
            }
            foreach ($byNetwork as $network => $p) {
                $date = $p->getPlannedOn();
                if (null === $date || null !== $p->getPublishedOn() || !isset(MarketingLibrary::NETWORKS[$network])) {
                    continue;
                }
                if ($date < $today) {
                    $late[] = ['idea' => $idea, 'network' => $network, 'date' => $date];
                } elseif ($date <= $end) {
                    $days[$date->format('Y-m-d')][] = ['idea' => $idea, 'network' => $network];
                }
            }
        }
        ksort($days);
        usort($late, static fn ($a, $b) => $a['date'] <=> $b['date']);

        return ['late' => $late, 'days' => $days];
    }
}
