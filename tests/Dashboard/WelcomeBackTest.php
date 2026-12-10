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
