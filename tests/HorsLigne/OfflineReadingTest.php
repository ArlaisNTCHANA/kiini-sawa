<?php

namespace App\Tests\HorsLigne;

use App\Compte\Entity\User;
use App\Methode\Service\BookLibrary;
use App\Personnalite\Entity\Assessment;
use App\Personnalite\Psychometrie\DiscBank;
use App\PlanDeVie\Service\PlanCatalog;
use App\Planner\Entity\PlannerTask;
use App\Rapide\Service\QuickDay;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Lecture hors ligne, lot 1 (29/11/2026, docs/ETUDE-hors-ligne.md) : la coquille ne contient aucune donnée personnelle,
 * la copie est réservée à la personne connectée et respecte ce qu'elle a le droit de lire en ligne.
 */
class OfflineReadingTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function copyFor(User $user): array
    {
        $this->client->loginUser($user);
        $this->client->request('GET', '/api/hors-ligne/copie', server: ['HTTP_ACCEPT' => 'application/json']);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        return json_decode($this->client->getResponse()->getContent(), true);
    }

    public function testTheReadingPageIsTheSameForEveryoneAndContainsNoPersonalData(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $this->client->request('GET', '/hors-ligne/lecture');
        $this->assertResponseIsSuccessful();
        $page = $this->client->getResponse()->getContent();
        $this->assertStringNotContainsString($user->getDisplayName(), $page);
        $this->assertStringNotContainsString($user->getEmail(), $page);

        $this->client->restart();
        $this->client->request('GET', '/hors-ligne/lecture');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('ks-lecture', $this->client->getResponse()->getContent());
    }

    public function testTheCopyNeedsALoggedInUser(): void
    {
        $this->client->request('GET', '/api/hors-ligne/copie', server: ['HTTP_ACCEPT' => 'application/json']);
        $this->assertNotSame(200, $this->client->getResponse()->getStatusCode());
        $this->assertStringNotContainsString('"book"', (string) $this->client->getResponse()->getContent());
    }

    public function testAFreeAccountGetsWhatItCanReadOnline(): void
    {
        $user = $this->createUser(pro: false);
        $em = $this->em();
        $em->persist((new PlannerTask())->setUser($user)->setTitle('Revue avec Paul')->setDate(new \DateTime('+3 days')));
        $em->persist((new PlannerTask())->setUser($user)->setTitle('Trop loin')->setDate(new \DateTime('+60 days')));
        $em->flush();

        $copy = $this->copyFor($user);
        $this->assertSame(static::getContainer()->get(QuickDay::class)->accountKey($user), $copy['account']);
        $this->assertFalse($copy['pro']);

        // Livre : chapitres publics en entier, les autres fermés comme en ligne
        $library = static::getContainer()->get(BookLibrary::class);
        foreach ($copy['book'] as $ch) {
            $public = $library->isPublic($ch['slug']);
            $this->assertSame(!$public, $ch['locked'], $ch['slug']);
            $public ? $this->assertNotEmpty($ch['html']) : $this->assertNull($ch['html']);
        }
        // Plans : seulement ceux qui sont ouverts au compte gratuit
        $keys = array_column($copy['plans'], 'key');
        $this->assertContains('VIE', $keys);
        $this->assertLessThan(\count(PlanCatalog::PLANS), \count($keys));
        $this->assertStringContainsString('<html', $copy['plans'][0]['html']);
        // Agenda : les 30 prochains jours seulement
        $titles = array_column($copy['agenda'], 'title');
        $this->assertContains('Revue avec Paul', $titles);
        $this->assertNotContains('Trop loin', $titles);
    }

    public function testAProAccountGetsTheWholeBookItsPlansAndItsLatestReports(): void
    {
        $user = $this->createUser(pro: true);
        $answers = array_fill_keys(array_map(fn ($b) => 'disc:'.$b, array_keys(DiscBank::BLOCKS)), 'DC');
        $a = (new Assessment($user, 'disc', $answers, 600))->setScores(DiscBank::score($answers));
        $this->em()->persist($a);
        $this->em()->flush();

        $copy = $this->copyFor($user);
        $this->assertTrue($copy['pro']);
        $this->assertSame([], array_filter($copy['book'], fn ($c) => $c['locked'] || empty($c['html'])));
        $this->assertCount(\count(PlanCatalog::PLANS), $copy['plans']);
        $this->assertSame(['disc'], array_column($copy['tests'], 'instrument'));
        $this->assertStringContainsString('Les 16 profils DISC', $copy['tests'][0]['html']);
        // Rien qui concerne une autre personne
        $this->assertArrayNotHasKey('partners', $copy);
        $this->assertArrayNotHasKey('couple', $copy);
    }

    public function testTheServiceWorkerFallsBackToTheReadingPage(): void
    {
        $sw = (string) file_get_contents(__DIR__.'/../../public/sw.js');
        $this->assertStringContainsString("const READING_URL = '/hors-ligne/lecture'", $sw);
        $this->assertMatchesRegularExpression('/PRECACHE = \[[^\]]*READING_URL/', $sw);
        $this->assertStringContainsString('READING_FALLBACK.test(url.pathname)', $sw);
    }
}
