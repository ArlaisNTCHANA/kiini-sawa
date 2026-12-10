<?php

namespace App\Tests\Dashboard;

use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** « Repartir en paix » (10/12/2026) : un mot de bienvenue sans reproche, une seule fois, après 7 jours d'absence. */
class WelcomeBackTest extends WebTestCase
{
    use AccountTestTrait;

    private function absentFor(int $days): \App\Compte\Entity\User
    {
        $user = $this->createUser();
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $this->em()->getConnection()->update('`user`', ['last_active_at' => (new \DateTimeImmutable('-'.$days.' days'))->format('Y-m-d H:i:s')], ['id' => $user->getId()]);
        $this->em()->clear();

        return $this->findUser($user->getEmail());
    }

    public function testShownOnceAfterALongAbsence(): void
    {
        $client = static::createClient();
        $client->loginUser($this->absentFor(10));
        $client->request('GET', '/dashboard');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#bon-retour', 'Cela faisait 10 jours');
        $this->assertSelectorExists('#bon-retour a[href="/rapide"]');

        $client->request('GET', '/dashboard');
        $this->assertSelectorNotExists('#bon-retour');
    }

    /** Audit du 10/12/2026 : les tâches restées en retard se remettent à aujourd'hui d'un clic, sans rien supprimer. */
    public function testLateTasksCanBeMovedToToday(): void
    {
        $client = static::createClient();
        $user = $this->absentFor(10);
        $make = function (string $title, string $date, bool $done = false, ?string $start = null) use ($user) {
            $task = (new \App\Planner\Entity\PlannerTask())->setUser($user)->setTitle($title)->setDate(new \DateTime($date))->setIsCompleted($done);
            if (null !== $start) {
                $task->setIsAllDay(false)->setStartTime(new \DateTime($start))->setEndTime(new \DateTime($start.' +1 hour'));
            }
            $this->em()->persist($task);

            return $task;
        };
        $late = $make('Appeler Paul', '-5 days');
        $timed = $make('Réunion', '-3 days 09:30', false, '-3 days 09:30');
        $done = $make('Déjà faite', '-4 days', true);
        $future = $make('Plus tard', '+2 days');
        $this->em()->flush();

        $client->loginUser($user);
        $client->request('GET', '/dashboard');
        $this->assertSelectorTextContains('#taches-en-retard', '2 tâches de votre Agenda sont restées en retard');

        $client->request('POST', '/planner/retard/aujourdhui', ['_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects('/planner');
        $this->em()->clear();
        $repo = $this->em()->getRepository(\App\Planner\Entity\PlannerTask::class);
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $this->assertSame($today, $repo->find($late->getId())->getDate()->format('Y-m-d'));
        $timed = $repo->find($timed->getId());
        $this->assertSame($today.' 09:30', $timed->getStartTime()->format('Y-m-d H:i'), 'Même heure, aujourd\'hui');
        $this->assertSame($today.' 10:30', $timed->getEndTime()->format('Y-m-d H:i'));
        $this->assertNotSame($today, $repo->find($done->getId())->getDate()->format('Y-m-d'), 'Une tâche faite ne bouge pas');
        $this->assertNotSame($today, $repo->find($future->getId())->getDate()->format('Y-m-d'));
        $this->assertSame(0, static::getContainer()->get(\App\Planner\Service\OverdueTasks::class)->count($user, new \DateTimeImmutable('today')));

        $client->request('POST', '/planner/retard/aujourdhui', ['_csrf_token' => 'faux']);
        $this->assertResponseStatusCodeSame(403);
    }

    /** Sans tâche en retard, rien de plus dans le mot de bienvenue. */
    public function testNoLateTasksLine(): void
    {
        $client = static::createClient();
        $client->loginUser($this->absentFor(10));
        $client->request('GET', '/dashboard');
        $this->assertSelectorExists('#bon-retour');
        $this->assertSelectorNotExists('#taches-en-retard');
    }

    public function testNotShownAfterAShortAbsence(): void
    {
        $client = static::createClient();
        $client->loginUser($this->absentFor(3));
        $client->request('GET', '/dashboard');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('#bon-retour');
    }

    /** Arrivé sur une autre page, le mot attend l'accueil. */
    public function testWaitsForTheHomePage(): void
    {
        $client = static::createClient();
        $client->loginUser($this->absentFor(20));
        $client->request('GET', '/journal');
        $client->request('GET', '/dashboard');
        $this->assertSelectorTextContains('#bon-retour', 'Cela faisait 20 jours');
    }

    /** Le cas courant : on revient en se connectant (la connexion met aussitôt à jour la dernière visite). */
    public function testShownAfterLoggingInAgain(): void
    {
        $client = static::createClient();
        $user = $this->absentFor(12);
        $crawler = $client->request('GET', '/login');
        $client->submit($crawler->selectButton('Se connecter')->form(['email' => $user->getEmail(), 'password' => 'mot-de-passe-solide']));
        $client->request('GET', '/dashboard');
        $this->assertSelectorTextContains('#bon-retour', 'Cela faisait 12 jours');
    }
}
