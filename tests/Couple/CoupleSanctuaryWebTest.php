<?php

namespace App\Tests\Couple;

use App\Couple\Entity\CoupleChallenge;
use App\Couple\Entity\CoupleItem;
use App\Couple\Entity\CoupleMeditation;
use App\Couple\Service\CoupleSanctuaryCatalog;
use App\Couple\Service\CoupleService;
use App\Notification\Entity\Notification;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Le Sanctuaire du Couple sur le web : L'Autel, Le Jardin des défis, signaux (même service que l'application mobile).
 */
class CoupleSanctuaryWebTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function activeCouple(bool $pro = true): array
    {
        $couples = static::getContainer()->get(CoupleService::class);
        $a = $this->createUser(pro: true);
        $b = $this->createUser(pro: true);
        $couple = $couples->create($a, null);
        $couples->join($b, $couple, true);
        if (!$pro) {
            $this->endPro($a);
            $this->endPro($b);
        }

        return [$couple, $a, $b];
    }

    /** Fait finir PRO il y a $daysAgo jours (au-delà de 15 jours, la grâce est passée). */
    private function endPro(\App\Compte\Entity\User $user, int $daysAgo = 30): void
    {
        $user->getSubscription()->setStatus(\App\Abonnement\Enum\SubscriptionStatus::EXPIRED)
            ->setCurrentPeriodEnd(new \DateTime('-'.$daysAgo.' days'));
        $this->em()->flush();
    }

    /** Envoie un formulaire du Sanctuaire avec un vrai jeton CSRF (lu sur la page). */
    private function post(string $page, string $action, array $fields = []): void
    {
        $crawler = $this->client->request('GET', $page);
        $token = $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $this->client->request('POST', $action, $fields + ['_csrf_token' => $token]);
    }

    /** Un parcours ou un défi se propose puis s'accepte (10/12/2026) : proposer la même chose tous les deux vaut accord. */
    private function startTogether(string $page, string $action, string $code, \App\Compte\Entity\User $a, \App\Compte\Entity\User $b): void
    {
        $this->client->loginUser($a);
        $this->post($page, $action, ['code' => $code]);
        $this->client->loginUser($b);
        $this->post($page, $action, ['code' => $code]);
        $this->client->loginUser($a);
    }

    public function testDashboardShowsTheSanctuaryWithTheFourRooms(): void
    {
        [, $a] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#sanctuaire', 'Notre Sanctuaire du Couple');
        foreach (['L\'Autel', 'Le Jardin des défis', 'L\'Atelier', 'Le Salon'] as $room) {
            $this->assertSelectorTextContains('#sanctuaire', $room);
        }
        $this->assertSelectorTextContains('#aujourdhui', CoupleSanctuaryCatalog::dailyVerse()['reference']);
        // L'Atelier et Le Salon sont des pages (refonte du 08/12/2026)
        $this->assertSelectorExists('#sanctuaire a[href="/couple/atelier"]');
        $this->assertSelectorExists('#sanctuaire a[href="/couple/salon"]');
        // Une seule action principale sur l'accueil
        $this->assertCount(1, $this->client->getCrawler()->filter('main .ks-btn--primary'));
    }

    public function testPagesStayClosedWithoutAUsableCouple(): void
    {
        [, $a] = $this->activeCouple(pro: false);
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/autel');
        $this->assertResponseRedirects('/couple');
        $this->client->request('GET', '/couple/defis');
        $this->assertResponseRedirects('/couple');
        $this->client->request('GET', '/couple/atelier');
        $this->assertResponseRedirects('/couple');
        $this->client->request('GET', '/couple/salon');
        $this->assertResponseRedirects('/couple');

        $alone = $this->createUser();
        $this->client->loginUser($alone);
        $this->client->request('POST', '/couple/signal', ['preset' => 'thinking', '_csrf_token' => 'faux']);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testMeditationJourneyOnTheAltar(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $code = array_key_first(CoupleSanctuaryCatalog::MEDITATIONS);
        $steps = \count(CoupleSanctuaryCatalog::MEDITATIONS[$code]['steps']);

        $this->startTogether('/couple/autel', '/couple/autel/commencer', $code, $a, $b);
        $this->assertResponseRedirects('/couple/autel#parcours');
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorTextContains('#meditation', 'étape 1 sur '.$steps);
        $this->assertSelectorTextContains('#meditation', CoupleSanctuaryCatalog::MEDITATIONS[$code]['steps'][1]['question']);

        // Un seul conjoint ne fait pas avancer l'étape
        $this->post('/couple/autel', '/couple/autel/etape');
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorTextContains('#meditation', 'étape 1 sur '.$steps);
        $this->assertSelectorTextContains('#meditation', 'avancera quand '.$b->getDisplayName());

        // Les deux : l'étape avance, et la suivante s'ouvre demain
        $this->client->loginUser($b);
        $this->post('/couple/autel', '/couple/autel/etape');
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorTextContains('#meditation', 'régularité');
        $this->post('/couple/autel', '/couple/autel/etape');
        $this->em()->clear();
        $this->assertSame(2, $this->em()->getRepository(CoupleMeditation::class)->findOneBy(['couple' => $couple->getId()])->getCurrentStep());

        // Temps de retraite proposé par B, confirmé par A : les étapes suivantes peuvent être vécues le même jour
        $this->post('/couple/autel', '/couple/retraite/proposer', ['startsOn' => date('Y-m-d'), 'endsOn' => date('Y-m-d', strtotime('+1 day')), 'retour' => 'autel']);
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorTextContains('#retraite', 'Je confirme la retraite');
        $this->post('/couple/autel', '/couple/retraite/confirmer', ['retour' => 'autel']);
        $this->assertResponseRedirects('/couple/autel#retraite');
        for ($i = 2; $i <= $steps; ++$i) {
            $this->client->loginUser($a);
            $this->post('/couple/autel', '/couple/autel/etape');
            $this->client->loginUser($b);
            $this->post('/couple/autel', '/couple/autel/etape');
        }
        $this->em()->clear();
        $meditation = $this->em()->getRepository(CoupleMeditation::class)->findOneBy(['couple' => $couple->getId()]);
        $this->assertSame(CoupleMeditation::STATUS_FINISHED, $meditation->getStatus());

        $notified = $this->em()->getRepository(Notification::class)->findBy(['user' => $b->getId()]);
        $this->assertNotEmpty($notified, 'Le conjoint est prévenu');
    }

    public function testIntentionsAreSharedAndOnlyOwnCoupleCanRemoveThem(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->post('/couple/autel', '/couple/autel/intentions', ['title' => 'La santé de maman', 'details' => 'Opération jeudi']);
        $this->assertResponseRedirects('/couple/autel#intentions');

        $this->client->loginUser($b);
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorTextContains('#intentions', 'La santé de maman');

        $item = $this->em()->getRepository(CoupleItem::class)->findOneBy(['couple' => $couple->getId(), 'kind' => 'INTENTION']);
        [, $other] = $this->activeCouple();
        $this->client->loginUser($other);
        $this->post('/couple/autel', '/couple/autel/intentions/'.$item->getId().'/retirer');
        $this->assertResponseStatusCodeSame(404);

        $this->client->loginUser($b);
        $this->post('/couple/autel', '/couple/autel/intentions/'.$item->getId().'/retirer');
        $this->em()->clear();
        $this->assertNull($this->em()->find(CoupleItem::class, $item->getId()));
    }

    public function testChallengeDayOpensWhenBothSpousesValidated(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $code = array_key_first(CoupleSanctuaryCatalog::CHALLENGES);

        $this->client->loginUser($a);
        $this->startTogether('/couple/defis', '/couple/defis/commencer', $code, $a, $b);
        $this->post('/couple/defis', '/couple/defis/valider', ['note' => 'Très beau moment']);
        $this->client->request('GET', '/couple/defis');
        $this->assertSelectorTextContains('main', 'jour 1 sur');
        $this->assertSelectorTextContains('main', 'Il reste à');

        $this->client->loginUser($b);
        $this->client->request('GET', '/couple/defis');
        $this->assertSelectorTextContains('main', 'Très beau moment');
        $this->post('/couple/defis', '/couple/defis/valider');

        $this->em()->clear();
        $challenge = $this->em()->getRepository(CoupleChallenge::class)->findOneBy(['couple' => $couple->getId()]);
        $this->assertSame(2, $challenge->getCurrentDay());

        // Le jour 2 s'ouvre demain : message discret sur la régularité, pas de formulaire
        $this->client->request('GET', '/couple/defis');
        $this->assertSelectorTextContains('main', 'la régularité qui fait grandir, pas la vitesse');
        $this->assertSelectorNotExists('form[action="/couple/defis/valider"]');
    }

    public function testRetreatNeedsAnEndDateAfterTheStartAndStaysPendingUntilConfirmed(): void
    {
        [$couple, $a] = $this->activeCouple();
        $this->client->loginUser($a);

        $this->post('/couple/defis', '/couple/retraite/proposer', ['startsOn' => date('Y-m-d', strtotime('+3 days')), 'endsOn' => date('Y-m-d', strtotime('+1 day'))]);
        $this->post('/couple/defis', '/couple/retraite/proposer', ['startsOn' => date('Y-m-d', strtotime('-1 day')), 'endsOn' => date('Y-m-d')]);
        $this->post('/couple/defis', '/couple/retraite/proposer', ['startsOn' => date('Y-m-d'), 'endsOn' => '']);
        $this->assertCount(0, $this->em()->getRepository(\App\Couple\Entity\CoupleRetreat::class)->findBy(['couple' => $couple->getId()]));

        $this->post('/couple/defis', '/couple/retraite/proposer', ['startsOn' => date('Y-m-d', strtotime('+7 days')), 'endsOn' => date('Y-m-d', strtotime('+9 days')), 'note' => 'Retraite de Pâques']);
        $this->client->request('GET', '/couple/defis');
        $this->assertSelectorTextContains('#retraite', 'Retraite de Pâques');
        $this->assertSelectorTextContains('#retraite', 'Elle comptera dès que');
        $this->assertSelectorNotExists('#retraite form[action="/couple/retraite/confirmer"]');
    }

    /** Accueil (refonte du 08/12/2026) : « Aujourd'hui, à deux » suit le défi, « Entre nous » montre le mot laissé. */
    public function testTodayCardFollowsTheChallengeAndTheWordAppearsBetweenUs(): void
    {
        [, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#aujourdhui .ks-btn--primary', 'Choisir un défi');

        $code = array_key_first(CoupleSanctuaryCatalog::CHALLENGES);
        $this->startTogether('/couple/defis', '/couple/defis/commencer', $code, $a, $b);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#aujourdhui .ks-btn--primary', 'Vivre le jour 1');

        $this->post('/couple/defis', '/couple/defis/valider', ['note' => 'Merci pour ton écoute']);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#aujourdhui', 'Il reste à '.$b->getDisplayName());
        $this->assertSelectorNotExists('main .ks-btn--primary');

        $this->client->loginUser($b);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#aujourdhui .ks-btn--primary', 'Vivre le jour 1');
        $this->assertSelectorTextContains('#entre-nous', $a->getDisplayName().' a laissé un mot');
        $this->assertSelectorTextContains('#entre-nous', 'Merci pour ton écoute');
    }

    public function testSignalReachesThePartner(): void
    {
        [, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $preset = array_key_first(CoupleSanctuaryCatalog::PING_PRESETS);
        $this->post('/couple', '/couple/signal', ['preset' => $preset, 'message' => 'Je pense à toi']);
        $this->assertResponseRedirects('/couple#entre-nous');

        $notes = $this->em()->getRepository(Notification::class)->findBy(['user' => $b->getId()]);
        $this->assertNotEmpty($notes);
        $this->assertStringContainsString('Je pense à toi', end($notes)->getMessage());

        // Le signal est gardé : les deux conjoints le retrouvent dans « Entre nous » (choix C2, 08/12/2026)
        $this->client->loginUser($b);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#entre-nous', $a->getDisplayName().' a envoyé un signal');
        $this->assertSelectorTextContains('#entre-nous', 'Je pense à toi');
    }

    /** L'Autel (10/12/2026) : prier pour une intention, la passer au Mur des grâces, la remettre en prière. */
    public function testAltarPrayerWallOfGraces(): void
    {
        [$couple, $a] = $this->activeCouple();
        $this->client->loginUser($a);

        $this->post('/couple/autel', '/couple/autel/intentions', ['title' => 'Paix pour notre famille', 'details' => 'Cette semaine']);
        $this->em()->clear();
        $intention = $this->em()->find(\App\Couple\Entity\Couple::class, $couple->getId())->itemsOfKind('INTENTION')[0];

        $this->post('/couple/autel', '/couple/autel/intentions/'.$intention->getId().'/prier');
        $this->em()->clear();
        $this->assertNotNull($this->em()->find(CoupleItem::class, $intention->getId())->getLivedAt());

        // La date d'exaucement est à part de celle de la dernière prière (10/12/2026)
        $this->em()->find(CoupleItem::class, $intention->getId())->setLivedAt(new \DateTimeImmutable('2026-01-05'));
        $this->em()->flush();
        $this->post('/couple/autel', '/couple/autel/intentions/'.$intention->getId().'/exaucee', ['memory' => 'Une réconciliation inespérée !']);
        $this->em()->clear();
        $answered = $this->em()->find(CoupleItem::class, $intention->getId());
        $this->assertSame((new \DateTimeImmutable('today'))->format('Y-m-d'), $answered->getAnsweredAt()?->format('Y-m-d'));
        $this->assertSame('2026-01-05', $answered->getLivedAt()->format('Y-m-d'));
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorTextContains('#mur-des-graces', 'Paix pour notre famille');
        $this->assertSelectorTextContains('#mur-des-graces', 'Une réconciliation inespérée !');

        $this->post('/couple/autel', '/couple/autel/intentions/'.$intention->getId().'/exaucee', ['action' => 'reopen']);
        $this->em()->clear();
        $this->assertNull($this->em()->find(CoupleItem::class, $intention->getId())->getAnsweredAt());
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorTextContains('#intentions', 'Paix pour notre famille');
    }

    /** Jardin des défis & Atelier (10/12/2026) : carnet des mots du défi, pastilles valeurs, projet accompli. */
    public function testChallengeNotesAndWorkshopPolish(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);

        $code = array_key_first(CoupleSanctuaryCatalog::CHALLENGES);
        $this->startTogether('/couple/defis', '/couple/defis/commencer', $code, $a, $b);
        $this->post('/couple/defis', '/couple/defis/valider', ['note' => 'Quel bonheur de te retrouver']);
        $this->client->request('GET', '/couple/defis');
        $this->assertSelectorTextContains('main', 'Nos mots de ce défi');
        $this->assertSelectorTextContains('main', 'Quel bonheur de te retrouver');

        // Atelier : pastilles valeurs visibles + projet à 100 % marqué Accompli
        $this->client->request('GET', '/couple/atelier');
        $this->assertSelectorTextContains('#value', 'Fidélité');
        $this->post('/couple/atelier', '/couple/elements', ['kind' => 'PROJECT', 'title' => 'Rénover le salon', 'category' => 'DO']);
        $this->em()->clear();
        $proj = $this->em()->find(\App\Couple\Entity\Couple::class, $couple->getId())->itemsOfKind('PROJECT')[0];
        $this->post('/couple/atelier', '/couple/elements/'.$proj->getId(), ['title' => 'Rénover le salon', 'progress' => '100']);
        $this->client->request('GET', '/couple/atelier');
        $this->assertSelectorTextContains('#reves', 'Accompli');
    }

    /** L'Autel : chacun peut écrire sa réponse / son partage sur l'étape de méditation et relire les deux partages. */
    public function testMeditationStepNotesAreSharedAndReadable(): void
    {
        [, $a, $b] = $this->activeCouple();
        $code = array_key_first(CoupleSanctuaryCatalog::MEDITATIONS);
        $this->startTogether('/couple/autel', '/couple/autel/commencer', $code, $a, $b);

        // A répond à la question en validant l'étape 1
        $this->client->loginUser($a);
        $this->post('/couple/autel', '/couple/autel/etape', ['note' => 'Cette parole m\'invite à écouter sans couper la parole.']);
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorTextContains('#meditation', 'Cette parole m\'invite à écouter sans couper la parole.');

        // B ne lit pas encore le partage de A (il répond sans être influencé) : seulement qu'il existe (10/12/2026)
        $this->client->loginUser($b);
        $crawler = $this->client->request('GET', '/couple/autel');
        $this->assertStringNotContainsString('écouter sans couper la parole', $crawler->filter('main')->text());
        $this->assertSelectorTextContains('#partage-en-attente', 'vous le lirez après avoir vécu cette étape');

        // B écrit le sien et valide l'étape 1 -> les deux partages deviennent lisibles dans le parcours
        $this->post('/couple/autel', '/couple/autel/etape', ['note' => 'Merci, j\'ai envie de prendre cinq minutes calmes ce soir.']);
        $this->client->request('GET', '/couple/autel');
        $this->assertSelectorTextContains('#meditation', 'Relire l\'étape vécue aujourd\'hui');
        $this->assertSelectorTextContains('#meditation', 'Merci, j\'ai envie de prendre cinq minutes calmes ce soir.');
        $this->assertSelectorTextContains('#meditation', 'Nos partages de ce parcours (1)');
        $this->assertSelectorTextContains('main', 'Cette parole m\'invite à écouter sans couper la parole.');
        $this->assertSelectorNotExists('#partage-en-attente');
    }
}
