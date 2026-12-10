<?php

namespace App\Tests\Couple;

use App\Abonnement\Service\Entitlements;
use App\Abonnement\Service\SubscriptionManager;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleItem;
use App\Couple\Service\CoupleService;
use App\Personnalite\Psychometrie\AssessmentService;
use App\Personnalite\Psychometrie\Instruments;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Espace couple : invitation, accès (les deux PRO / Duo), éléments communs, revue, rapport croisé.
 */
class CoupleTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function couples(): CoupleService
    {
        return static::getContainer()->get(CoupleService::class);
    }

    private function activeCouple(bool $pro = true): array
    {
        $a = $this->createUser(pro: true);
        $b = $this->createUser(pro: true);
        $couple = $this->couples()->create($a, null);
        $this->couples()->join($b, $couple, true);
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

    public function testInvitationFlowWithAnonymousSpouse(): void
    {
        $a = $this->createUser(pro: true);
        $this->client->loginUser($a);
        $crawler = $this->client->request('GET', '/couple');
        $this->client->submit($crawler->selectButton('Créer notre espace couple')->form(), ['email' => 'conjoint-'.uniqid().'@exemple.org']);
        $this->assertSame('Votre conjoint vous invite à bâtir votre couple sur KIINI SAWA', str_replace($a->getDisplayName(), 'Votre conjoint', $this->lastEmail()->getSubject()));
        $couple = $this->couples()->coupleOf($a);
        $this->assertFalse($couple->isActive());

        // Le conjoint ouvre le lien sans compte, puis après connexion revient sur l'invitation
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/couple/rejoindre/'.$couple->getInviteCode());
        $this->assertSelectorTextContains('h1', 'vous invite');
        $b = $this->createUser(pro: true);
        $this->client->loginUser($b);
        $crawler = $this->client->request('GET', '/couple/rejoindre/'.$couple->getInviteCode());
        $form = $crawler->selectButton('Rejoindre notre espace couple')->form();
        $form['shareTests']->untick();
        $this->client->submit($form);
        $this->assertResponseRedirects('/couple');

        $this->em()->clear();
        $couple = $this->em()->find(Couple::class, $couple->getId());
        $this->assertTrue($couple->isActive());
        $this->assertFalse($couple->sharesTests($couple->getPartnerB()), 'Consentement respecté');
    }

    /** Le conjoint qui a déjà un compte voit l'invitation sur sa page Couple et dans ses notifications (08/12/2026). */
    public function testInviteeWithAccountSeesTheInvitationInTheirSpace(): void
    {
        $a = $this->createUser(pro: true);
        $b = $this->createUser(pro: true);
        $this->couples()->create($a, strtoupper($b->getEmail()));

        $notification = static::getContainer()->get('doctrine')->getManager()->getRepository(\App\Notification\Entity\Notification::class)
            ->findOneBy(['user' => $b, 'type' => \App\Notification\Enum\NotificationType::CONNECTION_REQUEST]);
        $this->assertNotNull($notification, 'Notification dans l\'application');
        $this->assertStringContainsString('vous invite à bâtir votre couple', $notification->getTitle());

        $this->client->loginUser($b);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('h1', 'vous invite à bâtir votre couple');
        $this->client->submitForm('Rejoindre notre espace couple');
        $this->assertTrue($this->couples()->coupleOf($b)->isActive(), 'Rejoint depuis sa propre page');

        // Une autre personne invitée peut quand même créer son propre espace
        $c = $this->createUser(pro: true);
        $d = $this->createUser(pro: true);
        $this->couples()->create($c, $d->getEmail());
        $this->client->loginUser($d);
        $this->client->request('GET', '/couple?creer=1');
        $this->assertSelectorExists('form[action$="/couple/creer"]');
    }

    public function testSpaceLockedUntilBothProThenDuoUnlocksBoth(): void
    {
        [$couple, $a, $b] = $this->activeCouple(pro: false);
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('main', 'Choisir Duo');

        $manager = static::getContainer()->get(SubscriptionManager::class);
        $t = $manager->declare($a, 'DUO', 'XAF', 'MOBILE_MONEY', 'DUO-'.uniqid(), null, null);
        $this->assertSame(78500.0, $t->getAmount());
        $manager->validate($t);

        $entitlements = static::getContainer()->get(Entitlements::class);
        $this->assertTrue($entitlements->isPro($a));
        $this->assertTrue($entitlements->isPro($b), 'Un seul paiement Duo rend les deux conjoints PRO');
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('main', 'Aujourd\'hui, à deux');
        $this->client->request('GET', '/couple/atelier');
        $this->assertSelectorTextContains('main', 'Notre vision commune');
    }

    public function testDuoRequiresACouple(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/abonnement');
        $token = $crawler->filter('input[name=_csrf_token]')->count() ? $crawler->filter('input[name=_csrf_token]')->first()->attr('value') : '';
        $this->client->request('POST', '/abonnement/declarer', ['period' => 'DUO', 'currency' => 'EUR', 'method' => 'BANK_TRANSFER', 'reference' => 'X', '_csrf_token' => $token]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'nécessite un espace couple');
    }

    public function testSharedItemsVisionReviewAndIsolation(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $crawler = $this->client->request('GET', '/couple/atelier');
        $token = $crawler->filter('form[action="/couple/vision"] input[name=_csrf_token]')->attr('value');

        $this->client->request('POST', '/couple/vision', ['vision' => 'Un foyer ouvert', 'verse' => 'Josué 24:15', '_csrf_token' => $token]);
        $this->client->request('POST', '/couple/elements', ['kind' => 'PROJECT', 'title' => 'Acheter notre maison', 'category' => 'HAVE', 'deadline' => '2028-06-01', '_csrf_token' => $token]);
        $this->client->request('POST', '/couple/elements', ['kind' => 'THEME', 'category' => 'FINANCES', '_csrf_token' => $token]);
        $this->client->request('POST', '/couple/revue', ['answers' => ['decision' => 'Un rendez-vous par mois'], '_csrf_token' => $token]);

        $this->assertResponseRedirects('/couple/salon#revue');

        // Le conjoint voit et modifie les mêmes éléments : la vision et le fil « Entre nous » sur l'accueil,
        // les projets dans L'Atelier, les thèmes et la revue dans Le Salon (refonte du 08/12/2026)
        $this->client->loginUser($b);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#accueil', 'Un foyer ouvert');
        $this->assertSelectorTextContains('#accueil', 'Josué 24:15');
        $this->assertSelectorTextContains('#entre-nous', 'Acheter notre maison');
        $this->assertSelectorTextContains('#entre-nous', 'Un rendez-vous par mois');
        $this->client->request('GET', '/couple/salon');
        $this->assertSelectorTextContains('#theme', 'Finances');
        $this->assertSelectorTextContains('#revue', 'Un rendez-vous par mois');
        $crawler = $this->client->request('GET', '/couple/atelier');
        $this->assertSelectorTextContains('#project', 'Nos projets communs');
        $this->assertSelectorTextContains('#reves', 'Acheter notre maison');
        $project = $this->em()->getRepository(CoupleItem::class)->findOneBy(['couple' => $couple, 'kind' => 'PROJECT']);
        $tokenB = $crawler->filter('form[action="/couple/vision"] input[name=_csrf_token]')->attr('value');
        $this->client->request('POST', '/couple/elements/'.$project->getId(), ['progress' => 40, '_csrf_token' => $tokenB]);
        $this->em()->clear();
        $this->assertSame(40, $this->em()->find(CoupleItem::class, $project->getId())->getProgress());

        // Un autre couple ne peut pas y toucher
        [, $other] = $this->activeCouple();
        $this->client->loginUser($other);
        $crawler = $this->client->request('GET', '/couple/atelier');
        $tokenO = $crawler->filter('form[action="/couple/vision"] input[name=_csrf_token]')->attr('value');
        $this->client->request('POST', '/couple/elements/'.$project->getId(), ['action' => 'delete', '_csrf_token' => $tokenO]);
        $this->assertResponseStatusCodeSame(404);
    }

    /** Nos rêves à deux (28/11/2026) : voyage ajouté par l'un, suivi et souvenir par l'autre. */
    public function testDreamsGoFromDreamToLivedWithAMemory(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $crawler = $this->client->request('GET', '/couple/atelier');
        $this->assertSelectorTextContains('#reves', 'Nos rêves à deux');
        $this->assertSelectorExists('#project'); // les projets restent en place
        $token = $crawler->filter('form[action="/couple/vision"] input[name=_csrf_token]')->attr('value');

        $this->client->request('POST', '/couple/elements', ['kind' => 'TRIP', 'title' => 'Voir Kribi ensemble', 'place' => 'Kribi, Cameroun',
            'period' => 'été 2027', 'budget' => '900 000 FCFA', 'category' => 'LIVED', '_csrf_token' => $token]);
        $this->assertResponseRedirects('/couple/atelier#reves');
        $trip = $this->em()->getRepository(CoupleItem::class)->findOneBy(['couple' => $couple, 'kind' => 'TRIP']);
        $this->assertSame('LIVED', $trip->getCategory(), 'la catégorie envoyée s\'applique');
        $this->client->request('POST', '/couple/elements/'.$trip->getId(), ['category' => 'DREAM', '_csrf_token' => $token]);
        $this->client->request('POST', '/couple/elements', ['kind' => 'EXPERIENCE', 'title' => 'Un cours de danse', '_csrf_token' => $token]);

        // Le conjoint est prévenu, voit tout et fait avancer le voyage
        $notes = $this->em()->getRepository(\App\Notification\Entity\Notification::class)->findBy(['user' => $b]);
        $this->assertContains('Un nouveau voyage à deux', array_map(fn ($n) => $n->getTitle(), $notes));
        $this->client->loginUser($b);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#entre-nous', 'Voir Kribi ensemble');
        $crawler = $this->client->request('GET', '/couple/atelier');
        $this->assertSelectorTextContains('#reves', 'Voir Kribi ensemble');
        $this->assertSelectorTextContains('#reves', 'Kribi, Cameroun · été 2027 · budget 900 000 FCFA');
        $this->assertSelectorTextContains('#reves', 'Un cours de danse');
        $tokenB = $crawler->filter('form[action="/couple/vision"] input[name=_csrf_token]')->attr('value');
        $this->client->request('POST', '/couple/elements/'.$trip->getId(), ['category' => 'PLANNED', '_csrf_token' => $tokenB]);
        $this->assertResponseRedirects('/couple/atelier#reve-'.$trip->getId());
        $this->client->request('POST', '/couple/elements/'.$trip->getId(), ['category' => 'LIVED', '_csrf_token' => $tokenB]);
        $this->client->request('POST', '/couple/elements/'.$trip->getId(), ['memory' => "La plage au lever du soleil.\nMerci Seigneur.", '_csrf_token' => $tokenB]);
        $this->em()->clear();
        $trip = $this->em()->find(CoupleItem::class, $trip->getId());
        $this->assertTrue($trip->isLived());
        $this->assertNotNull($trip->getLivedAt());
        $notesA = $this->em()->getRepository(\App\Notification\Entity\Notification::class)->findBy(['user' => $a]);
        $this->assertContains('Un rêve vécu ensemble', array_map(fn ($n) => $n->getTitle(), $notesA));

        $this->client->request('GET', '/couple/atelier');
        $this->assertSelectorTextContains('#vecu + .cs-memory', 'Voir Kribi ensemble');
        $this->assertSelectorTextContains('.cs-memory', 'La plage au lever du soleil.');
        // Le souvenir s'inscrit aussi dans « Notre livre de bord » de l'accueil
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('#livre-de-bord', 'La plage au lever du soleil.');

        // Un statut inconnu est ignoré
        $this->client->request('POST', '/couple/elements/'.$trip->getId(), ['category' => 'HAVE', '_csrf_token' => $tokenB]);
        $this->em()->clear();
        $this->assertSame('LIVED', $this->em()->find(CoupleItem::class, $trip->getId())->getCategory());
    }

    public function testCrossReportRespectsConsent(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $service = static::getContainer()->get(AssessmentService::class);
        foreach ([$a, $b] as $i => $u) {
            $answers = [];
            foreach (Instruments::items('profil-complet') as $k => $item) {
                $answers[$item['key']] = 0 === $i ? 4 : (($k % 5) + 1);
            }
            $service->record($u, 'profil-complet', $answers, 900);
        }

        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/rapport');
        $this->assertSelectorTextContains('main', 'Nos cinq grandes dimensions');
        $this->assertSelectorTextContains('main', 'Comment nous parler');
        // Repères sous les barres : mêmes mots que « Le regard » (10/12/2026)
        $this->assertMatchesRegularExpression('/\d+ % · (plutôt marqué|entre les deux|plutôt discret)/u', $this->client->getResponse()->getContent());

        $couple = $this->em()->find(Couple::class, $couple->getId());
        $couple->setSharesTests($couple->getPartnerB(), false);
        $this->em()->flush();
        $this->client->request('GET', '/couple/rapport');
        $this->assertSelectorTextContains('main', 'ne partage pas ses résultats');
        $this->assertSelectorTextNotContains('main', 'Nos cinq grandes dimensions');
    }

    public function testDissolveKeepsPersonalSpaces(): void
    {
        [$couple, $a] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->client->request('POST', '/plan-de-vie/assistant?step=1&single=1', ['_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE, 'purpose_statement' => 'Mon but personnel']);
        $crawler = $this->client->request('GET', '/couple');
        $this->client->submit($crawler->selectButton('Fermer l\'espace couple')->form());
        $this->assertNull($this->couples()->coupleOf($this->findUser($a->getEmail())));
        $this->assertSame('Mon but personnel', $this->findUser($a->getEmail())->getPlanDeVie()->getPurpose()->getStatement());
    }

    /** Salon (10/12/2026) : question du soir, rituel « Vécu », rappel du mois précédent, journal et pont vers l'Autel. */
    public function testSalonEnhancements(): void
    {
        [$couple, $a] = $this->activeCouple();

        // Revue du mois précédent pour tester le rappel et le journal complet
        $lastMonth = new \DateTimeImmutable('first day of last month midnight');
        $past = (new \App\Couple\Entity\CoupleReview($couple, $lastMonth))->setAnswers([
            'gratitude' => 'Un week-end paisible',
            'good' => 'Notre écoute mutuelle',
            'improve' => 'Moins d\'écrans le soir',
            'decision' => 'Dîner sans téléphone chaque vendredi',
            'prayer' => 'Sagesse pour les enfants',
        ]);
        $this->em()->persist($past);
        $this->em()->flush();

        $this->client->loginUser($a);
        $crawler = $this->client->request('GET', '/couple/salon');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#question-du-soir', 'Une question pour ce soir');
        $this->assertSelectorTextContains('#revue', 'Dîner sans téléphone chaque vendredi');
        $this->assertSelectorTextContains('#revue', 'Un week-end paisible');

        // Ajouter un rituel via une idée puis le marquer comme vécu
        $token = $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $this->client->request('POST', '/couple/elements', [
            'kind' => 'RITUAL', 'title' => 'Notre marche du dimanche', 'category' => 'WEEKLY', '_csrf_token' => $token,
        ]);
        $this->em()->clear();
        $ritual = $this->em()->find(Couple::class, $couple->getId())->itemsOfKind('RITUAL')[0];
        $this->assertNull($ritual->getLivedAt());

        $this->client->request('POST', '/couple/elements/'.$ritual->getId(), ['action' => 'lived', '_csrf_token' => $token]);
        $this->em()->clear();
        $this->assertNotNull($this->em()->find(CoupleItem::class, $ritual->getId())->getLivedAt());

        // Enregistrer la revue du mois avec prochain rendez-vous et dépôt des sujets de prière sur l'Autel (sans doublon)
        $payload = [
            'answers' => [
                'gratitude' => 'Paix dans la maison',
                'good' => 'Nos lectures du soir',
                'improve' => 'Le rythme du matin',
                'decision' => 'Bloquer le samedi matin à deux',
                'prayer' => 'Paix et clarté pour notre projet',
            ],
            'nextDate' => '2027-01-25',
            'addToAltar' => '1',
            '_csrf_token' => $token,
        ];
        $this->client->request('POST', '/couple/revue', $payload);
        $this->client->request('POST', '/couple/revue', $payload);

        $this->em()->clear();
        $freshCouple = $this->em()->find(Couple::class, $couple->getId());
        $intentions = $freshCouple->itemsOfKind('INTENTION');
        $this->assertCount(1, $intentions, 'Le sujet de prière est déposé une seule fois sur l\'Autel');
        $this->assertSame('Paix et clarté pour notre projet', $intentions[0]->getTitle());

        // Auteur et prochain rendez-vous rangés à part : les réponses ne gardent que les 5 questions (10/12/2026)
        $review = $this->em()->getRepository(\App\Couple\Entity\CoupleReview::class)->findOneBy(['couple' => $freshCouple, 'month' => new \DateTimeImmutable('first day of this month midnight')]);
        $this->assertEqualsCanonicalizing(array_keys(\App\Couple\Entity\CoupleReview::QUESTIONS), array_keys($review->getAnswers()));
        $this->assertSame('2027-01-25', $review->getNextDate()?->format('Y-m-d'));
        $this->assertSame($a->getId(), $review->getUpdatedBy()?->getId());

        $this->client->request('GET', '/couple/salon');
        $this->assertSelectorTextContains('#revue', 'par '.$a->getDisplayName());
        $this->assertSelectorTextContains('#revue', '25 janvier 2027');
    }

    /** Règle du 10/12/2026 : un compte gratuit ne crée ni ne rejoint un espace couple ; le Duo du conjoint lui ouvre la porte. */
    public function testFreeAccountCannotCreateOrJoinButDuoOpensTheInvitation(): void
    {
        $free = $this->createUser();
        $this->client->loginUser($free);
        $this->client->request('GET', '/couple');
        $this->assertSelectorExists('#couple-pro');
        $this->assertSelectorNotExists('form[action$="/couple/creer"]');
        try {
            $this->couples()->create($free, null);
            $this->fail('Un compte gratuit ne crée pas d\'espace couple');
        } catch (\DomainException) {
        }

        $a = $this->createUser(pro: true);
        $couple = $this->couples()->create($a, $free->getEmail());
        $this->client->request('GET', '/couple');
        $this->assertSelectorExists('#couple-pro');
        $this->assertSelectorNotExists('form[action*="/couple/rejoindre/"]');
        try {
            $this->couples()->join($free, $couple, true);
            $this->fail('Un compte gratuit ne rejoint pas d\'espace couple');
        } catch (\DomainException) {
        }

        // Le Duo réglé par la personne qui invite rend PRO la personne invitée, qui peut alors accepter
        $a = $this->findUser($a->getEmail());
        $manager = static::getContainer()->get(SubscriptionManager::class);
        $manager->validate($manager->declare($a, 'DUO', 'XAF', 'MOBILE_MONEY', 'DUO-'.uniqid(), null, null));
        $free = $this->findUser($free->getEmail());
        $this->assertTrue(static::getContainer()->get(Entitlements::class)->isPro($free));
        $this->couples()->join($free, $this->couples()->coupleOf($a), true);
        $this->assertTrue($this->couples()->coupleOf($free)->isActive());
    }

    /** Quand l'un n'est plus PRO, l'espace reste ouvert 15 jours (avec un avis), puis se ferme sans rien effacer. */
    public function testCoupleSpaceGracePeriod(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->couples()->addItem($couple, $a, 'VALUE', ['title' => 'Fidélité']);
        $this->endPro($b, 5);
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple');
        $this->assertSelectorExists('#couple-grace');
        $this->assertSelectorTextContains('#couple-grace', 'reste ouvert jusqu');

        $this->endPro($b, 20);
        $this->client->request('GET', '/couple');
        $this->assertSelectorTextContains('main', 'Choisir Duo');
        $this->em()->clear();
        $this->assertCount(1, $this->em()->find(Couple::class, $couple->getId())->itemsOfKind('VALUE'), 'Rien n\'est effacé');
    }
}
