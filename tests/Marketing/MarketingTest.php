<?php

namespace App\Tests\Marketing;

use App\Compte\Entity\User;
use App\Compte\Repository\UserRepository;
use App\Marketing\Entity\MarketingPublication;
use App\Marketing\Service\MarketingLibrary;
use App\Tests\Support\FixedCsrfTokenManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Admin › Marketing (09/12/2026) : la réserve d'idées à publier sur les réseaux sociaux.
 * Les citations du livre sont mot pour mot, les versets existent, le nom du fondateur n'apparaît pas,
 * et seul l'administrateur voit la page et suit ses publications.
 */
class MarketingTest extends WebTestCase
{
    private function library(): MarketingLibrary
    {
        return static::getContainer()->get(MarketingLibrary::class);
    }

    public function testEveryIdeaIsValidAndQuotesAreVerbatim(): void
    {
        static::bootKernel();
        $ideas = $this->library()->ideas();
        $this->assertGreaterThanOrEqual(30, \count($ideas));

        $ids = [];
        foreach ($ideas as $idea) {
            $this->assertSame([], $this->library()->problems($idea), $idea['id']);
            $this->assertNotContains($idea['id'], $ids, 'identifiant en double');
            $ids[] = $idea['id'];
            if ($idea['quote']) {
                $this->assertNotNull($idea['chapter'], $idea['id'].' : citation introuvable dans le livre');
            }
            if ($idea['verse']) {
                $this->assertNotEmpty($idea['verseText'], $idea['id'].' : verset introuvable');
            }
            foreach (['FACEBOOK', 'INSTAGRAM', 'WHATSAPP', 'VIDEO'] as $network) {
                $this->assertNotEmpty($this->library()->text($idea, $network), $idea['id'].' : '.$network);
            }
        }
    }

    public function testAMisquotedVerseIsReported(): void
    {
        static::bootKernel();
        $idea = ['texts' => [
            'WHATSAPP' => "« Le cœur de l'homme médite sa voie, mais c'est l'Éternel qui dirige ses pas. » Proverbes 16:9",
            'VIDEO' => "Proverbes 16:9 : « Le cœur de l'homme médite sa voie… »\nUne phrase « libre » sur la ligne suivante.",
        ]];
        $this->assertCount(1, $this->library()->misquotedVerses($idea));
    }

    public function testFounderNameIsAbsent(): void
    {
        $dir = \dirname(__DIR__, 2);
        foreach (['content/marketing/publications.yaml', 'content/textes/marketing/message.md'] as $file) {
            $content = mb_strtolower((string) file_get_contents($dir.'/'.$file));
            $this->assertStringNotContainsString('ntchana', $content, $file);
            $this->assertStringNotContainsString('arlais', $content, $file);
        }
    }

    public function testTrackedLinks(): void
    {
        $idea = ['id' => 'but-fonction', 'theme' => 'raison-d-etre', 'link' => '/boussole'];
        $this->assertSame(
            'https://kiinisawa.com/boussole?utm_source=facebook&utm_medium=post&utm_campaign=raison-d-etre&utm_content=but-fonction',
            MarketingLibrary::trackedLink($idea, 'FACEBOOK', 'https://kiinisawa.com/'),
        );
        $this->assertSame('https://kiinisawa.com/?utm_source=instagram&utm_medium=bio', MarketingLibrary::trackedLink($idea, 'INSTAGRAM', 'https://kiinisawa.com'));
    }

    public function testOnlyAdminsSeeThePage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/marketing');
        $this->assertResponseRedirects();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())->setEmail('mk-'.uniqid().'@exemple.org')->setPassword('non-utilise')->setIsVerified(true);
        $em->persist($user);
        $em->flush();
        $client->loginUser($user);
        $client->request('GET', '/admin/marketing');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testAdminFollowsAPublication(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneByEmail('admin@kiinisawa.com'));
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('DELETE FROM '.MarketingPublication::class.' p')->execute();

        $client->request('GET', '/admin/marketing');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'La réserve d\'idées');

        $crawler = $client->request('GET', '/admin/marketing/idee/but-fonction');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('utm_content=but-fonction', $crawler->filter('#reseau-facebook pre')->text());
        $this->assertStringNotContainsString('{lien}', $crawler->filter('#reseau-facebook pre')->text());

        $post = fn (array $data) => $client->request('POST', '/admin/marketing/idee/but-fonction/FACEBOOK', $data + ['_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $find = fn () => $em->getRepository(MarketingPublication::class)->findOneBy(['idea' => 'but-fonction', 'network' => 'FACEBOOK']);

        $post(['action' => 'text', 'text' => 'Mon texte retouché {lien}']);
        $this->assertResponseRedirects();
        $em->clear();
        $this->assertSame('Mon texte retouché {lien}', $find()->getText());

        $post(['action' => 'reset']);
        $em->clear();
        $this->assertNull($find()->getText());

        $post(['action' => 'plan', 'date' => '2027-01-05']);
        $em->clear();
        $this->assertSame('2027-01-05', $find()->getPlannedOn()?->format('Y-m-d'));

        $post(['action' => 'published']);
        $em->clear();
        $this->assertNotNull($find()->getPublishedOn());

        // Le calendrier ne touche pas à ce qui est déjà publié ou daté.
        $client->request('POST', '/admin/marketing/calendrier', ['start' => '2027-02-01', '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects();
        $em->clear();
        $this->assertSame('2027-01-05', $find()->getPlannedOn()?->format('Y-m-d'));
        $first = $em->getRepository(MarketingPublication::class)->findOneBy(['idea' => 'mauvaise-direction', 'network' => 'WHATSAPP']);
        $this->assertSame('2027-02-01', $first?->getPlannedOn()?->format('Y-m-d'));
        // L'idée déjà datée ne prend pas de jour : la suivante s'enchaîne au lendemain, sans trou.
        $third = $em->getRepository(MarketingPublication::class)->findOneBy(['idea' => 'boussole-360', 'network' => 'FACEBOOK']);
        $this->assertSame('2027-02-02', $third?->getPlannedOn()?->format('Y-m-d'));
        $this->assertNull($em->getRepository(MarketingPublication::class)->findOneBy(['idea' => 'but-fonction', 'network' => 'WHATSAPP'])?->getPlannedOn());

        // La date proposée ensuite est le lendemain de la dernière publication prévue.
        $last = $em->createQuery('SELECT MAX(p.plannedOn) FROM '.MarketingPublication::class.' p')->getSingleScalarResult();
        $crawler = $client->request('GET', '/admin/marketing');
        $this->assertSame((new \DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d'), $crawler->filter('#mk-start')->attr('value'));

        $em->createQuery('DELETE FROM '.MarketingPublication::class.' p')->execute();
    }
}
