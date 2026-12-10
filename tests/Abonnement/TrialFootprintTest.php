<?php

namespace App\Tests\Abonnement;

use App\Abonnement\Service\Entitlements;
use App\Abonnement\Service\TrialFootprint;
use App\Compte\Entity\User;
use App\Journal\Entity\ReflectionNote;
use App\Notification\Service\ReminderService;
use App\Rituels\Entity\Habit;
use App\Rituels\Entity\HabitLog;
use App\Rituels\Enum\HabitFrequency;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** « Ce que vous avez déjà bâti » avant et après la fin de l'essai PRO (10/12/2026). */
class TrialFootprintTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** Un membre en essai qui a tenu 3 fois un rituel (un 4e jour non coché) et écrit 1 note. */
    private function trialMember(): User
    {
        $user = $this->createUser();
        static::getContainer()->get(Entitlements::class)->startTrial($user);
        $habit = (new Habit())->setTitle('Prier')->setFrequency(HabitFrequency::DAILY);
        $habit->setUser($user);
        $this->em()->persist($habit);
        foreach ([1 => true, 2 => true, 3 => true, 4 => false] as $d => $done) {
            $this->em()->persist((new HabitLog())->setHabit($habit)->setDate(new \DateTime('-'.$d.' days'))->setStatus($done));
        }
        $this->em()->persist((new ReflectionNote())->setUser($user)->setContent('Une pensée')->setDate(new \DateTime()));
        $this->em()->flush();

        return $user;
    }

    public function testCountsOnlyWhatWasBuilt(): void
    {
        $user = $this->trialMember();
        $items = static::getContainer()->get(TrialFootprint::class)->items($user);
        $this->assertSame(['rituels' => 3, 'notes' => 1], array_column($items, 'n', 'key'));
        $this->assertSame('Vous avez déjà bâti : 3 rituels tenus et 1 note dans votre journal.', static::getContainer()->get(TrialFootprint::class)->sentence($user));
        $this->assertNull(static::getContainer()->get(TrialFootprint::class)->sentence($this->createUser()), 'Rien bâti : pas de phrase');
    }

    public function testShownOnTheSubscriptionPageDuringTheTrialOnly(): void
    {
        $user = $this->trialMember();
        $this->client->loginUser($user);
        $this->client->request('GET', '/abonnement');
        $this->assertSelectorTextContains('#deja-bati', 'Ce que vous avez déjà bâti pendant votre essai');
        $this->assertSelectorTextContains('#deja-bati', '3 rituels tenus');

        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/abonnement');
        $this->assertSelectorNotExists('#deja-bati');
    }

    public function testTheTrialEmailsStartWithIt(): void
    {
        $user = $this->trialMember();
        $end = new \DateTimeImmutable('-1 day');
        $user->getSubscription()->setTrialEndAt(\DateTime::createFromImmutable($end));
        $this->em()->flush();

        $this->assertTrue(static::getContainer()->get(ReminderService::class)->trialEnded($user, new \DateTimeImmutable('today')));
        $this->assertStringContainsString('Vous avez déjà bâti : 3 rituels tenus', (string) $this->lastEmail()->getHtmlBody());

        // Après l'essai, sans abonnement : la page le montre encore
        $this->client->loginUser($this->findUser($user->getEmail()));
        $this->client->request('GET', '/abonnement');
        $this->assertSelectorTextContains('#deja-bati', 'Ce que vous avez bâti pendant votre essai');
    }
}
