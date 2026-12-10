<?php

namespace App\Tests\Organisation;

use App\Abonnement\Service\Entitlements;
use App\Admin\Entity\AppConfig;
use App\Compte\Repository\UserRepository;
use App\Organisation\Entity\Membership;
use App\Organisation\Entity\Organisation;
use App\Organisation\Entity\SeatOrder;
use App\Organisation\Service\OrganisationService;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Offre Organisation : création, invitation, consentement, rôles, confidentialité, places.
 */
class OrganisationTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $config = $this->em()->getRepository(AppConfig::class)->find('default');
        $config->setBankTransferInstructions('IBAN FR76 0000')->setProMonthlyPriceXaf(6500)->setYearlyDiscountPct(32.7)->setOrgSeatDiscountPct(61.9)
            ->setOrgPack25Pct(10)->setOrgPack50Pct(15)->setOrgPack100Pct(25)->setOrgPack250Pct(35); // une place : 20 000 FCFA
        $this->em()->flush();
    }

    private function orgs(): OrganisationService
    {
        return static::getContainer()->get(OrganisationService::class);
    }

    private function licensed(int $seats = 10): array
    {
        $owner = $this->createUser();
        $org = $this->orgs()->create($owner, 'Église Test '.uniqid(), 'EGLISE');
        $org->setSeats($seats)->setSeatsValidUntil(new \DateTimeImmutable('+6 months'));
        $this->em()->flush();

        return [$org, $owner];
    }

    public function testPackPricesWithVolumeDiscount(): void
    {
        $this->assertSame(304.9, $this->orgs()->packPrice(10, 'EUR'), '200 000 FCFA à la parité fixe');
        $this->assertSame(2286.74, $this->orgs()->packPrice(100, 'EUR'), '−25 % à partir de 100 places');
        $this->assertSame(1500000.0, $this->orgs()->packPrice(100, 'XAF'), '100 places × 20 000 FCFA − 25 %');
    }

    public function testCreateOrganisationFromTheApp(): void
    {
        $owner = $this->createUser();
        $this->client->loginUser($owner);
        $crawler = $this->client->request('GET', '/organisation');
        $this->assertSelectorTextContains('main', 'Packs de places');
        $this->client->submit($crawler->selectButton('Créer l\'organisation')->form(), ['name' => 'Église de Bonapriso', 'type' => 'EGLISE']);
        // Sans places actives, l'organisation est fermée : le propriétaire est mené au choix des places (10/12/2026)
        $this->client->followRedirect();
        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertStringEndsWith('/places', $this->client->getRequest()->getPathInfo());
        $this->assertSelectorExists('#org-ferme');
    }

    public function testInvitationLinkJoinWithConsentAndPro(): void
    {
        [$org] = $this->licensed();
        $member = $this->createUser();

        // Sans compte : page d'accueil de l'invitation, puis retour après connexion
        $this->client->request('GET', '/rejoindre/'.$org->getInviteCode());
        $this->assertSelectorTextContains('h1', 'vous invite');
        $this->client->loginUser($member);
        $crawler = $this->client->request('GET', '/rejoindre/'.$org->getInviteCode());
        $this->client->submit($crawler->selectButton('Rejoindre '.$org->getName())->form(), ['sharePlans' => '1']);
        $this->assertResponseRedirects('/organisation?org='.$org->getId());

        $m = $this->orgs()->membershipOf($member, $org);
        $this->assertTrue($m->isActive());
        $this->assertTrue($m->isSharePlans());
        $this->assertTrue(static::getContainer()->get(Entitlements::class)->isPro($this->findUser($member->getEmail())), 'Une place rend PRO');

        // Places échues : 15 jours de grâce (toujours PRO, avis affiché), puis retour en gratuit et organisation fermée
        $org = $this->em()->find(Organisation::class, $org->getId());
        $org->setSeatsValidUntil(new \DateTimeImmutable('-1 day'));
        $this->em()->flush();
        $this->assertTrue(static::getContainer()->get(Entitlements::class)->isPro($this->findUser($member->getEmail())), 'Période de grâce');
        $this->client->request('GET', '/organisation?org='.$org->getId());
        $this->assertSelectorExists('#org-grace');

        $org = $this->em()->find(Organisation::class, $org->getId());
        $org->setSeatsValidUntil(new \DateTimeImmutable('-16 days'));
        $this->em()->flush();
        $this->assertFalse(static::getContainer()->get(Entitlements::class)->isPro($this->findUser($member->getEmail())));
        $this->client->request('GET', '/organisation?org='.$org->getId());
        $this->assertSelectorExists('#org-fermee');
        $this->client->request('GET', '/organisation/'.$org->getId().'/moi');
        $this->assertResponseIsSuccessful('« Ma place » reste ouverte pour pouvoir partir');
    }

    /** Règle du 10/12/2026 : sans places valides, personne ne rejoint l'organisation. */
    public function testNobodyJoinsWithoutValidSeats(): void
    {
        $owner = $this->createUser();
        $org = $this->orgs()->create($owner, 'Église Sans Places '.uniqid(), 'EGLISE');
        $member = $this->createUser();
        $this->client->loginUser($member);
        $this->client->request('GET', '/rejoindre/'.$org->getInviteCode());
        $this->assertSelectorExists('#org-sans-places');
        $this->expectException(\DomainException::class);
        $this->orgs()->join($member, $org, false);
    }

    public function testFullOrganisationRefusesNewMembers(): void
    {
        [$org] = $this->licensed(1); // la seule place est prise par le responsable
        $this->expectException(\DomainException::class);
        $this->orgs()->join($this->createUser(), $org, false);
    }

    public function testPrivacyRulesForLeadersAndMentors(): void
    {
        [$org, $owner] = $this->licensed();
        $mentorUser = $this->createUser();
        $sharing = $this->createUser();
        $private = $this->createUser();
        $other = $this->createUser();
        $mentor = $this->orgs()->join($mentorUser, $org, false)->setRole('MENTOR');
        $mSharing = $this->orgs()->join($sharing, $org, true)->setMentor($mentor);
        $mPrivate = $this->orgs()->join($private, $org, false);
        $mOther = $this->orgs()->join($other, $org, true);
        $this->em()->flush();
        $ownerM = $this->orgs()->membershipOf($owner, $org);

        // Le responsable voit tout le monde, mais ne lit que les plans partagés
        $this->assertCount(5, $this->orgs()->visibleMembers($ownerM));
        $this->assertTrue($this->orgs()->canReadPlans($ownerM, $mSharing));
        $this->assertFalse($this->orgs()->canReadPlans($ownerM, $mPrivate));

        // L'accompagnateur ne voit que les membres qui lui sont confiés
        $visible = array_map(fn (Membership $m) => $m->getId(), $this->orgs()->visibleMembers($mentor));
        $this->assertContains($mSharing->getId(), $visible);
        $this->assertNotContains($mOther->getId(), $visible);
        $this->assertFalse($this->orgs()->canReadPlans($mentor, $mOther), 'Partage accepté, mais membre non confié');

        // En HTTP : plan partagé lisible, plan privé refusé, journal jamais exposé
        $this->client->loginUser($owner);
        $this->client->request('POST', '/plan-de-vie/assistant?step=1&single=1', ['_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE]); // assure un Plan de Vie au responsable
        $this->client->loginUser($sharing);
        $this->client->request('POST', '/plan-de-vie/assistant?step=1&single=1', ['_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE, 'purpose_statement' => 'Servir les jeunes de mon quartier.']);
        $this->client->jsonRequest('POST', '/api/journal/entries/create', ['content' => 'Pensée très intime']);

        $this->client->loginUser($owner);
        $this->client->request('GET', "/organisation/{$org->getId()}/membre/{$mSharing->getId()}/plan");
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Servir les jeunes de mon quartier.', $this->client->getResponse()->getContent());
        $this->assertStringNotContainsString('Pensée très intime', $this->client->getResponse()->getContent());

        $this->client->request('GET', "/organisation/{$org->getId()}/membre/{$mPrivate->getId()}/plan");
        $this->assertResponseStatusCodeSame(403);

        // Un simple membre ne voit pas le tableau des membres
        $this->client->loginUser($other);
        $this->client->request('GET', '/organisation');
        $this->assertSelectorTextNotContains('main', 'Inviter des membres');
        $this->assertSelectorTextContains('main', 'Ma place dans');
    }

    public function testOrganisationSpaceHasItsOwnFrameAndRoomsByRole(): void
    {
        [$org, $owner] = $this->licensed(2);
        $member = $this->createUser();
        $m = $this->orgs()->join($member, $org, false);
        $this->em()->flush();
        $id = $org->getId();

        // Responsable principal : les cinq pièces, le cadre de l'espace à la place du menu du site
        $this->client->loginUser($owner);
        $this->client->request('GET', '/organisation');
        $this->assertSelectorExists('#ks-top-nav.sp-side');
        $this->assertSelectorTextContains('#ks-top-nav', 'Quitter l\'espace');
        $rooms = $this->client->getCrawler()->filter('#ks-top-nav .sp-rooms')->text();
        foreach (['Accueil', 'Membres', 'Inviter', 'Places et paiements', 'Ma place'] as $room) {
            $this->assertStringContainsString($room, $rooms);
        }
        $this->assertStringContainsString('Plus de place libre', $rooms, '2 places, 2 occupées');
        $this->assertSelectorTextContains('main', 'Pas encore démarré');
        foreach (["/organisation/$id/membres", "/organisation/$id/invitations", "/organisation/$id/places", "/organisation/$id/moi"] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
            $this->assertSelectorExists('main h1.ks-header__title', $url);
        }
        // Sur téléphone, chaque ligne devient une fiche : chaque case porte le nom de sa colonne (09/12/2026)
        $this->client->request('GET', "/organisation/$id/membres");
        $this->assertSelectorExists('.og-members__table td[data-label="Engagement"]');

        // Une action ramène à sa pièce
        $this->client->request('POST', "/organisation/$id/membre/{$m->getId()}", ['action' => 'role', 'role' => 'MENTOR', '_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects("/organisation/$id/membres");

        // Simple membre : Accueil et Ma place seulement ; les autres pièces le ramènent à l'accueil
        $other = $this->createUser();
        $org = $this->em()->find(Organisation::class, $id);
        $org->setSeats(5);
        $this->orgs()->join($other, $org, false);
        $this->em()->flush();
        $this->client->loginUser($other);
        $this->client->request('GET', '/organisation');
        $rooms = $this->client->getCrawler()->filter('#ks-top-nav .sp-rooms')->text();
        $this->assertStringContainsString('Ma place', $rooms);
        $this->assertStringNotContainsString('Inviter', $rooms);
        $this->assertStringNotContainsString('Places', $rooms);
        $this->client->request('GET', "/organisation/$id/places");
        $this->assertResponseRedirects("/organisation?org=$id");
        $this->client->request('POST', "/organisation/$id/moi", ['sharePlans' => '1', '_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects("/organisation/$id/moi");

        // Quelqu'un d'extérieur : rien
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', "/organisation/$id/moi");
        $this->assertResponseStatusCodeSame(404);

        // Le reste du site garde son menu
        $this->client->loginUser($owner);
        $this->client->request('GET', '/abonnement');
        $this->assertSelectorNotExists('.sp-side');
    }

    public function testSeatOrderValidatedByAdmin(): void
    {
        $owner = $this->createUser();
        $org = $this->orgs()->create($owner, 'Association Test '.uniqid(), 'ASSOCIATION');
        $this->client->loginUser($owner);
        $crawler = $this->client->request('GET', "/organisation/{$org->getId()}/places");
        $token = $crawler->filter('form[action$="/places"] input[name=_csrf_token]')->attr('value');
        $reference = 'VIR-ORG-'.uniqid();
        $this->client->request('POST', "/organisation/{$org->getId()}/places", ['seats' => 25, 'currency' => 'XAF', 'method' => 'BANK_TRANSFER', 'reference' => $reference, '_csrf_token' => $token]);
        $order = $this->em()->getRepository(SeatOrder::class)->findOneBy(['reference' => $reference]);
        $this->assertSame(450000.0, $order->getAmount(), '25 places × 20 000 FCFA − 10 %');

        $admin = static::getContainer()->get(UserRepository::class)->findOneByEmail('admin@kiinisawa.com');
        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/paiements');
        $this->assertSelectorTextContains('body', $reference);
        $this->client->submit($crawler->filter('form[action="/admin/commandes-places/'.$order->getId().'/valider"]')->form());

        $this->em()->clear();
        $org = $this->em()->find(Organisation::class, $org->getId());
        $this->assertTrue($org->isLicenseValid());
        $this->assertSame(25, $org->getSeats());
        $this->assertSame((new \DateTimeImmutable('today +1 year'))->format('Y-m-d'), $org->getSeatsValidUntil()->format('Y-m-d'));
        $this->assertMatchesRegularExpression('/^KS-\d{4}-\d{5}$/', $this->em()->find(SeatOrder::class, $order->getId())->getReceiptNumber());

        $this->client->loginUser($this->findUser($owner->getEmail()));
        $this->client->request('GET', "/organisation/{$org->getId()}/recu/{$order->getId()}");
        $this->assertResponseHeaderSame('content-type', 'application/pdf');
    }

    public function testOnlyManagersCanManage(): void
    {
        [$org] = $this->licensed();
        $member = $this->createUser();
        $m = $this->orgs()->join($member, $org, false);
        $this->client->loginUser($member);
        $crawler = $this->client->request('GET', "/organisation/{$org->getId()}/moi");
        $token = $crawler->filter('input[name=_csrf_token]')->first()->attr('value');
        $this->client->request('POST', "/organisation/{$org->getId()}/membre/{$m->getId()}", ['action' => 'role', 'role' => 'OWNER', '_csrf_token' => $token]);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testExportOfMentorDoesNotLeakOtherMembers(): void
    {
        [$org, $owner] = $this->licensed();
        $member = $this->createUser();
        $m = $this->orgs()->join($member, $org, true)->setMentor($this->orgs()->membershipOf($owner, $org));
        $this->em()->flush();

        $this->client->loginUser($owner);
        $this->client->request('GET', '/profil/export');
        $data = json_decode($this->client->getResponse()->getContent(), true)['donnees'];
        $memberships = $data['Organisation/Membership'] ?? [];
        $this->assertCount(1, $memberships, 'Seule l\'appartenance du responsable est exportée');
        $this->assertSame($owner->getId(), $memberships[0]['userId']);
    }
}
