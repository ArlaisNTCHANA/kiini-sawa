<?php

namespace App\Tests\Social;

use App\Compte\Entity\User;
use App\Notification\Entity\Notification;
use App\Social\Entity\AccountabilityCommitment;
use App\Social\Entity\AccountabilityNudge;
use App\Social\Entity\PartnerFollowPage;
use App\Social\Service\PartnerFollowPages;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Page de suivi du Partenaire de Redevabilité sans compte (lot D0, 10/12/2026) : un lien permanent par personne et par
 * partenaire, tous les engagements avec lui, l'encouragement, le lien renouvelable qui s'éteint avec les engagements.
 */
class PartnerFollowPageTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function commitment(User $owner, string $email, string $label, bool $active = true): AccountabilityCommitment
    {
        $c = new AccountabilityCommitment($owner, 'Paul', $email, AccountabilityCommitment::TARGET_FREE, null, $label, 'Tenir dans la durée');
        if ($active) {
            $c->accept();
        }
        $this->em()->persist($c);
        $this->em()->flush();

        return $c;
    }

    private function pages(): PartnerFollowPages
    {
        return static::getContainer()->get(PartnerFollowPages::class);
    }

    public function testOneLinkGathersEveryCommitmentWithThatPartnerAndNothingElse(): void
    {
        $owner = $this->createUser(pro: true);
        $email = 'paul-'.uniqid().'@exemple.org';
        $a = $this->commitment($owner, $email, 'Courir trois fois par semaine');
        $b = $this->commitment($owner, strtoupper($email), 'Lire la Bible chaque jour', false);
        $other = $this->commitment($owner, 'autre-'.uniqid().'@exemple.org', 'Engagement confié à quelqu\'un d\'autre');
        $nudge = new AccountabilityNudge($a, AccountabilityNudge::REASON_OWNER_REQUEST, 'Semaine difficile');
        $this->em()->persist($nudge);
        $this->em()->flush();

        $url = $this->pages()->url($a);
        $this->assertSame($url, $this->pages()->url($b), 'Le même lien pour tous les engagements avec ce partenaire');
        $this->assertNotSame($url, $this->pages()->url($other));

        $this->client->request('GET', parse_url($url, \PHP_URL_PATH));
        $this->assertResponseIsSuccessful();
        $main = $this->client->getCrawler()->filter('main')->text();
        $this->assertStringContainsString('Courir trois fois par semaine', $main);
        $this->assertStringContainsString('Lire la Bible chaque jour', $main);
        $this->assertStringContainsString('Attend votre réponse', $main);
        $this->assertStringNotContainsString('quelqu\'un d\'autre', $main);
        $this->assertStringContainsString('Demande de coup de main', $main);
        $this->assertSelectorExists('a[href="/redevabilite/reponse/'.$nudge->getToken().'"]');
        $this->assertSelectorExists('a[href="/inscription"]');
        $this->assertSelectorTextContains('#encourager', 'Envoyer un encouragement');
    }

    public function testPartnerCanEncourageOncePerDay(): void
    {
        $owner = $this->createUser(pro: true);
        $c = $this->commitment($owner, 'paul-'.uniqid().'@exemple.org', 'Prier le matin');
        $path = parse_url($this->pages()->url($c), \PHP_URL_PATH);

        $this->client->request('POST', $path, ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'action' => 'encourage', 'note' => 'Je prie pour toi']);
        $this->assertResponseRedirects($path);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'a reçu votre encouragement');
        $this->client->request('POST', $path, ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'action' => 'encourage', 'note' => 'Encore']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'déjà encouragé');

        $notes = $this->em()->getRepository(Notification::class)->findBy(['user' => $owner->getId()]);
        $mine = array_filter($notes, fn (Notification $n) => str_contains((string) $n->getTitle(), 'vous encourage'));
        $this->assertCount(1, $mine);
        $this->assertStringContainsString('Je prie pour toi', (string) array_values($mine)[0]->getMessage());
    }

    public function testRenewedLinkReplacesTheOldOneAndLinkStopsWhenCommitmentsEnd(): void
    {
        $owner = $this->createUser(pro: true);
        $email = 'paul-'.uniqid().'@exemple.org';
        $c = $this->commitment($owner, $email, 'Jeûner le vendredi');
        $old = parse_url($this->pages()->url($c), \PHP_URL_PATH);

        // Un autre utilisateur ne peut pas renouveler
        $this->client->loginUser($this->createUser());
        $this->client->request('POST', '/social/redevabilite/'.$c->getId().'/nouveau-lien', ['_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseStatusCodeSame(404);

        $this->client->loginUser($owner);
        $this->client->request('GET', '/social');
        $this->assertSelectorTextContains('#engagement-'.$c->getId(), 'Renouveler le lien de sa page');
        $this->client->request('POST', '/social/redevabilite/'.$c->getId().'/nouveau-lien', ['_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects();
        $mails = array_values(array_filter($this->getMailerMessages(), fn ($m) => $m->getTo()[0]->getAddress() === $email));
        $this->assertCount(1, $mails);
        $this->em()->clear();
        $page = $this->em()->getRepository(PartnerFollowPage::class)->findOneBy(['owner' => $owner->getId()]);
        $new = '/redevabilite/suivi/'.$page->getToken();
        $this->assertNotSame($old, $new);
        $this->assertStringContainsString($new, (string) $mails[0]->getHtmlBody());

        $this->client->restart();
        $this->client->request('GET', $old);
        $this->assertResponseStatusCodeSame(404);
        $this->client->request('GET', $new);
        $this->assertResponseIsSuccessful();

        // L'engagement s'arrête : le lien s'éteint
        $c = $this->em()->find(AccountabilityCommitment::class, $c->getId());
        $c->stop('OWNER');
        $this->em()->flush();
        $this->client->request('GET', $new);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testEmailsToThePartnerCarryThePermanentLink(): void
    {
        $owner = $this->createUser(pro: true);
        $email = 'paul-'.uniqid().'@exemple.org';
        $c = $this->commitment($owner, $email, 'Marcher chaque soir');
        $this->client->loginUser($owner);
        $this->client->request('POST', '/social/redevabilite/'.$c->getId().'/interpeller', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'message' => 'Aide-moi']);
        $mails = array_values(array_filter($this->getMailerMessages(), fn ($m) => $m->getTo()[0]->getAddress() === $email));
        $this->assertCount(1, $mails);
        $this->assertStringContainsString(parse_url($this->pages()->url($c), \PHP_URL_PATH), (string) $mails[0]->getHtmlBody());
        $this->assertStringContainsString('ouvrir ma page de suivi', (string) $mails[0]->getHtmlBody());

        // Sur la page d'accord, un bouton mène à la page de suivi
        $this->client->restart();
        $this->client->request('GET', '/redevabilite/'.$c->getPartnerToken());
        $this->assertSelectorExists('a[href$="'.parse_url($this->pages()->url($c), \PHP_URL_PATH).'"]');
    }
}
