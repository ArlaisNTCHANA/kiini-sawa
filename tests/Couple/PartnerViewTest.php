<?php

namespace App\Tests\Couple;

use App\Couple\Entity\PartnerView;
use App\Couple\Service\CoupleService;
use App\Couple\Service\PartnerViewService;
use App\Notification\Entity\Notification;
use App\Personnalite\Psychometrie\IpipItemBank;
use App\Personnalite\Psychometrie\ObserverItemBank;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** « Le regard de mon conjoint » (RFC-003, lot R1). */
class PartnerViewTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function activeCouple(): array
    {
        $couples = static::getContainer()->get(CoupleService::class);
        $a = $this->createUser(pro: true);
        $b = $this->createUser(pro: true);
        $couple = $couples->create($a, null);
        $couples->join($b, $couple, true);

        return [$couple, $a, $b];
    }

    /** Remplit tout le questionnaire par les pages web, avec la même réponse partout et un DISC « D le plus, C le moins ». */
    private function fillAll(int $value = 4): void
    {
        for ($page = 1; $page < ObserverItemBank::pages(); ++$page) {
            $r = array_fill_keys(ObserverItemBank::facetsOfPage($page), $value);
            $this->client->request('POST', '/couple/regard/questionnaire/'.$page, ['r' => $r, '_csrf_token' => FixedCsrfTokenManager::VALUE]);
            $this->assertResponseRedirects();
        }
        $disc = array_fill_keys(ObserverItemBank::DISC_BLOCKS, ['most' => 'D', 'least' => 'C']);
        $this->client->request('POST', '/couple/regard/questionnaire/'.ObserverItemBank::pages(), ['disc' => $disc, '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects('/couple/regard');
    }

    public function testTheBankHasOneSentencePerFacetFromTheIpipBank(): void
    {
        $this->assertSame(array_keys(IpipItemBank::FACETS), array_keys(ObserverItemBank::ITEM_OF_FACET));
        foreach (ObserverItemBank::ITEM_OF_FACET as $facet => $id) {
            $this->assertSame($facet, IpipItemBank::ITEMS[$id][0], 'Item '.$id.' de la bonne facette');
            $this->assertStringContainsString('{prenom}', ObserverItemBank::TEXTS['items'][$facet]);
        }
        $this->assertCount(29, ObserverItemBank::order());
        $this->assertSame(29, array_sum(array_map(fn ($p) => \count(ObserverItemBank::facetsOfPage($p)), range(1, ObserverItemBank::pages() - 1))));
    }

    public function testScoresUseTheSelfPortraitScale(): void
    {
        $service = static::getContainer()->get(PartnerViewService::class);
        $answers = [];
        foreach (ObserverItemBank::ITEM_OF_FACET as $id) {
            // « Tout à fait vrai » partout : les items directs montent, les inversés descendent
            $answers['ipip:'.$id] = 5;
        }
        foreach (ObserverItemBank::DISC_BLOCKS as $b) {
            $answers['disc:'.$b] = 'IS';
        }
        $scores = $service->score($answers);
        $this->assertSame(['E', 'A', 'C', 'N', 'O'], array_values(array_intersect(['E', 'A', 'C', 'N', 'O'], array_keys($scores['domains']))));
        $this->assertSame(100.0, (float) $scores['domains']['E'], 'Toutes les phrases E sont directes');
        $this->assertMatchesRegularExpression('/^[EI][SN][TF][JP]$/', $scores['type']['code']);
        $this->assertSame('I', $scores['disc']['primary']);
    }

    public function testReciprocityThenResultThenWithdraw(): void
    {
        [$couple, $a, $b] = $this->activeCouple();

        // B remplit son regard sur A
        $this->client->loginUser($b);
        $this->client->request('GET', '/couple/regard');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->client->getCrawler()->filter('main .ks-btn--primary'));
        $this->fillAll();
        $this->client->followRedirect();
        $this->assertSelectorExists('#regard-attente');
        $this->assertSelectorNotExists('#regard-resultat');

        // A est prévenu, mais ne voit rien tant qu'il n'a pas rempli le sien
        $notif = $this->em()->getRepository(Notification::class)->findOneBy(['user' => $this->findUser($a->getEmail())], ['id' => 'DESC']);
        $this->assertNotNull($notif);
        $this->assertStringContainsString('a rempli son regard sur vous', $notif->getTitle());

        $this->client->loginUser($this->findUser($a->getEmail()));
        $this->client->request('GET', '/couple/regard');
        $this->assertSelectorExists('#regard-reciprocite');
        $this->assertSelectorNotExists('#regard-resultat');
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#regard', 'À votre tour');

        // A remplit le sien : les deux résultats s'ouvrent
        $this->fillAll(2);
        $this->client->followRedirect();
        $this->assertSelectorExists('#regard-resultat');
        $this->assertSelectorTextContains('#regard-resultat', 'Sensibilité émotionnelle');
        $this->assertSelectorTextContains('#regard-resultat', 'Dominant');
        $this->client->loginUser($this->findUser($b->getEmail()));
        $this->client->request('GET', '/couple/regard');
        $this->assertSelectorExists('#regard-resultat');

        // Pas de nouveau regard avant 90 jours
        $this->client->request('GET', '/couple/regard/questionnaire/1');
        $this->assertResponseRedirects('/couple/regard');

        // B retire ses réponses : A ne voit plus rien
        $this->client->request('POST', '/couple/regard/retirer', ['_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects('/couple/regard');
        $this->assertSame(0, $this->em()->getRepository(PartnerView::class)->count(['rater' => $this->findUser($b->getEmail())]));
        $this->client->loginUser($this->findUser($a->getEmail()));
        $this->client->request('GET', '/couple/regard');
        $this->assertSelectorNotExists('#regard-resultat');
    }

    public function testAnIncompletePageIsRefusedAndKeepsWhatWasAnswered(): void
    {
        [, $a] = $this->activeCouple();
        $this->client->loginUser($a);
        $facets = ObserverItemBank::facetsOfPage(1);
        $this->client->request('POST', '/couple/regard/questionnaire/1', ['r' => [$facets[0] => 3], '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('#regard-erreur');
        $this->assertSelectorExists('input[name="r['.$facets[0].']"][value="3"][checked]');

        // Pas de saut en avant
        $this->client->request('GET', '/couple/regard/questionnaire/4');
        $this->assertResponseRedirects('/couple/regard/questionnaire/1');

        // Même mot « le plus » et « le moins » refusé à la dernière page
        for ($page = 1; $page < ObserverItemBank::pages(); ++$page) {
            $this->client->request('POST', '/couple/regard/questionnaire/'.$page, ['r' => array_fill_keys(ObserverItemBank::facetsOfPage($page), 3), '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        }
        $disc = array_fill_keys(ObserverItemBank::DISC_BLOCKS, ['most' => 'S', 'least' => 'S']);
        $this->client->request('POST', '/couple/regard/questionnaire/'.ObserverItemBank::pages(), ['disc' => $disc, '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('#regard-erreur', 'deux mots différents');
    }

    public function testClosedWithoutAnActiveCoupleOrWithoutPro(): void
    {
        $alone = $this->createUser(pro: true);
        $this->client->loginUser($alone);
        $this->client->request('GET', '/couple/regard');
        $this->assertResponseRedirects('/couple');

        [, $a, $b] = $this->activeCouple();
        foreach ([$a, $b] as $u) {
            $u->getSubscription()->setStatus(\App\Abonnement\Enum\SubscriptionStatus::EXPIRED)->setCurrentPeriodEnd(new \DateTime('-30 days'));
        }
        $this->em()->flush();
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/regard/questionnaire/1');
        $this->assertResponseRedirects('/couple');
    }

    public function testViewsLeaveWithTheCoupleSpace(): void
    {
        [$couple, $a] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->fillAll();
        $id = $couple->getId();
        static::getContainer()->get(CoupleService::class)->dissolve($this->em()->find(\App\Couple\Entity\Couple::class, $id));
        $this->em()->clear();
        $this->assertSame(0, $this->em()->getRepository(PartnerView::class)->count(['couple' => $id]));
    }

    /** Remplit la supposition (lot R3) avec la même réponse partout. */
    private function fillGuess(int $value): void
    {
        for ($page = 1; $page < ObserverItemBank::pages(); ++$page) {
            $this->client->request('POST', '/couple/regard/supposition/'.$page, ['r' => array_fill_keys(ObserverItemBank::facetsOfPage($page), $value), '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        }
        $this->assertResponseRedirects('/couple/regard');
    }

    private function selfPortrait(\App\Compte\Entity\User $user, int $value): void
    {
        $answers = [];
        foreach (\App\Personnalite\Psychometrie\Instruments::items('profil-complet') as $item) {
            $answers[$item['key']] = $value;
        }
        static::getContainer()->get(\App\Personnalite\Psychometrie\AssessmentService::class)->record($user, 'profil-complet', $answers, 900);
    }

    /** Lot R3 : la supposition a 5 pages, sans DISC, n'envoie aucune notification et reste privée. */
    public function testTheGuessIsShortPrivateAndSilent(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $before = $this->em()->getRepository(Notification::class)->count(['user' => $b]);
        $this->fillGuess(3);
        $guess = $this->em()->getRepository(PartnerView::class)->findOneBy(['rater' => $a, 'kind' => PartnerView::KIND_GUESS]);
        $this->assertTrue($guess->isCompleted());
        $this->assertSame($a->getId(), $guess->getSubject()->getId());
        $this->assertNull($guess->getScores()['disc']);
        $this->assertSame($before, $this->em()->getRepository(Notification::class)->count(['user' => $b]));
        // Pas de nouvelle supposition avant 90 jours
        $this->client->request('GET', '/couple/regard/supposition/1');
        $this->assertResponseRedirects('/couple/regard');
        // Le retrait efface aussi la supposition
        $this->client->request('POST', '/couple/regard/retirer', ['_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertSame(0, $this->em()->getRepository(PartnerView::class)->count(['rater' => $a]));
    }

    /** Lot R2 : le rapport croisé compare l'autoportrait au regard de l'autre, et la supposition à ce regard. */
    public function testTheCrossReportShowsWhatTheOtherSees(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->selfPortrait($a, 3); // 50 partout

        // Avant tout regard : une invitation
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/rapport');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#miroir', 'Décrivez-vous l\'un l\'autre');

        // B voit A « tout à fait » partout : l'élan vers les autres (E, phrases toutes directes) monte à 100
        $this->client->loginUser($b);
        $this->fillAll(5);
        // A remplit son regard (réciprocité) et une supposition très basse
        $this->client->loginUser($this->findUser($a->getEmail()));
        $this->fillAll(3);
        $this->fillGuess(1);

        $this->client->request('GET', '/couple/rapport');
        $this->assertSelectorTextContains('#miroir-moi', 'voit chez vous plus d\'élan vers les autres que vous ne vous en reconnaissez');
        $this->assertSelectorTextContains('#miroir-supposition', 'plus d\'élan vers les autres que vous ne le pensiez');
        // B n'a pas passé de test : sa carte le dit
        $this->assertSelectorTextContains('#miroir-lui', 'n\'a pas encore passé le profil complet');
        $this->assertSelectorExists('#en-parler form input[name="source"][value="rapport"]');
        $this->assertSelectorTextContains('#differences', 'Nos différences');

        // La supposition de A n'apparaît jamais chez B
        $this->client->loginUser($this->findUser($b->getEmail()));
        $this->client->request('GET', '/couple/rapport');
        $this->assertStringNotContainsString('que vous ne le pensiez', $this->client->getResponse()->getContent());
    }

    /** Forces : autoportrait et regard se rejoignent du bon côté. */
    public function testSharedStrengths(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->fillAll(4); // regard de A sur B : élan vers les autres à 75
        $service = static::getContainer()->get(PartnerViewService::class);
        $couple = $this->em()->find(\App\Couple\Entity\Couple::class, $couple->getId());
        $mirror = $service->mirror($couple, $couple->getPartnerA(), null, ['E' => 80, 'A' => 50, 'C' => 50, 'N' => 50, 'O' => 50]);
        $this->assertSame(['E'], array_column($mirror['strengths'], 'domain'));
        $this->assertFalse($mirror['strengths'][0]['isMe']);
        $this->assertContains('E', $mirror['cards'][1]['agree']);
    }
}
