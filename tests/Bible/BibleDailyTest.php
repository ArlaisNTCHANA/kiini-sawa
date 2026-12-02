<?php

namespace App\Tests\Bible;

use App\Bible\Entity\BibleHighlight;
use App\Bible\Entity\ReadingPlanProgress;
use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use App\Bible\Service\ReadingPlans;
use App\Bible\Service\VerseOfDay;
use App\Rituels\Entity\Habit;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** La Bible, lot 3 (02/12/2026) : verset du jour et plans de lecture. */
class BibleDailyTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testEveryCalendarCoversItsBooksOnceInOrder(): void
    {
        $plans = static::getContainer()->get(ReadingPlans::class);
        $bible = static::getContainer()->get(BibleLibrary::class);
        $expected = ['bible-un-an' => 1189, 'nouveau-testament-90-jours' => 260, 'evangiles-30-jours' => 89, 'psaumes-30-jours' => 150, 'proverbes-31-jours' => 31];
        foreach (ReadingPlans::PLANS as $key => $p) {
            $calendar = $plans->calendar($key);
            $this->assertCount($p[2], $calendar, $key);
            $flat = array_merge(...$calendar);
            $this->assertCount($expected[$key], $flat, $key);
            $this->assertSame(\count($flat), \count(array_unique(array_map(fn ($c) => $c[0].' '.$c[1], $flat))), $key.' : aucun chapitre en double');
            foreach ($calendar as $day) {
                $this->assertNotEmpty($day, $key);
                $this->assertLessThanOrEqual(5, \count($day), $key);
            }
        }
        $this->assertSame(['GEN', 1], $plans->calendar('bible-un-an')[0][0]);
        $this->assertSame(['REV', 22], array_slice($plans->calendar('bible-un-an')[364], -1)[0]);
        $this->assertSame('Genèse 1-3', ReadingPlans::label($plans->calendar('bible-un-an')[0]));
        $this->assertSame('Genèse 50 · Exode 1', ReadingPlans::label([['GEN', 50], ['EXO', 1]]));
        $this->assertSame('Proverbes 31', ReadingPlans::label($plans->calendar('proverbes-31-jours')[30]));
        unset($bible);
    }

    public function testFollowingAPlanWithItsRitual(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->client->request('GET', '/bible/plans');
        $this->assertResponseIsSuccessful();
        $token = (string) $this->client->getCrawler()->filter('[data-bible-plan="psaumes-30-jours"] input[name="_token"]')->attr('value');

        $this->client->request('POST', '/mes-passages/plans/psaumes-30-jours/commencer', ['_token' => $token]);
        $this->assertResponseRedirects('/mes-passages/plans/psaumes-30-jours');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[data-bible-plan-today]', 'Jour 1');
        $this->assertSelectorTextContains('[data-bible-plan-today]', 'Psaumes 1-5');
        $habit = $this->em()->getRepository(Habit::class)->findOneBy(['user' => $user->getId()]);
        $this->assertSame('Lecture biblique : Les Psaumes en un mois', $habit->getTitle());

        // Cocher le jour 1 coche aussi le rituel du jour ; le plan passe au jour 2
        $this->client->request('POST', '/mes-passages/plans/psaumes-30-jours/jour', ['_token' => $token, 'jour' => 1, 'fait' => 1]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[data-bible-plan-today]', 'Psaumes 6-10');
        $this->em()->clear();
        $habit = $this->em()->getRepository(Habit::class)->find($habit->getId());
        $this->assertTrue($habit->getLogs()->first()->isStatus());

        // Accueil : verset du jour et lecture du jour
        $this->client->request('GET', '/dashboard');
        if ($this->client->getResponse()->isRedirect()) {
            $user = $this->em()->getRepository(\App\Compte\Entity\User::class)->find($user->getId());
            $user->setIsOnboardingCompleted(true);
            $this->em()->flush();
            $this->client->request('GET', '/dashboard');
        }
        $this->assertSelectorExists('[data-bible-verse-of-day]');
        $this->assertSelectorTextContains('[data-bible-reading="psaumes-30-jours"]', 'Psaumes 6-10');

        // Retard : plan commencé il y a 5 jours, 1 jour lu
        $progress = $this->em()->getRepository(ReadingPlanProgress::class)->findOneBy(['user' => $user->getId()]);
        $status = static::getContainer()->get(ReadingPlans::class)->status($progress, $progress->getStartedOn()->modify('+5 days'));
        $this->assertSame([2, 6, 4], [$status['next'], $status['expected'], $status['behind']]);

        // Arrêter
        $this->client->request('POST', '/mes-passages/plans/psaumes-30-jours/arreter', ['_token' => $token]);
        $this->assertResponseRedirects('/bible/plans');
        $this->assertSame([], static::getContainer()->get(ReadingPlans::class)->active($this->em()->getRepository(\App\Compte\Entity\User::class)->find($user->getId())));

        $this->client->restart();
        $this->client->request('GET', '/bible/plans');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('[data-bible-plan="bible-un-an"]', 'Créer mon compte gratuit');
        $this->client->request('GET', '/mes-passages/plans/bible-un-an');
        $this->assertResponseRedirects();
    }

    public function testTheVerseOfTheDayAlternatesBetweenMyHighlightsAndTheList(): void
    {
        $user = $this->createUser();
        $verses = static::getContainer()->get(VerseOfDay::class);
        $this->assertGreaterThanOrEqual(60, \count($verses->curated()), 'Liste du fondateur (document bible.versets_du_jour)');

        $even = new \DateTimeImmutable('2026-12-02');
        $odd = new \DateTimeImmutable('2026-12-03');
        $this->assertFalse($verses->forUser($user, $even)['mine'], 'Sans surlignage : la liste');

        foreach ([16, 17] as $v) {
            $this->em()->persist(new BibleHighlight($user, 'JOH', 3, $v, 'jaune'));
        }
        $this->em()->flush();
        $seeds = array_map(fn ($d) => $verses->forUser($user, $d), [$even, $odd]);
        $mine = array_values(array_filter($seeds, fn ($v) => $v['mine']));
        $this->assertCount(1, $mine, 'Un jour sur deux : un verset surligné');
        $this->assertSame('Jean 3:16-17', $mine[0]['ref']->label());
        $this->assertStringStartsWith('Car Dieu a tant aimé', $mine[0]['text']);
        $this->assertSame($verses->forUser($user, $even)['ref']->key(), $verses->forUser($user, $even)['ref']->key(), 'Le même toute la journée');
        unset($seeds);
        $this->assertTrue(isset(BibleBooks::BOOKS['JOH']));
    }
}
