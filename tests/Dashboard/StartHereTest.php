<?php

namespace App\Tests\Dashboard;

use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Commencer ici » (09/12/2026) : tant que les premiers pas ne sont pas faits, le premier est montré en tête de
 * l'accueil, dans le menu du téléphone et, sur les autres pages, dans un bandeau sous le menu.
 */
final class StartHereTest extends WebTestCase
{
    use AccountTestTrait;

    public function testNewMemberSeesStartHereFirstOnTheDashboard(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $client->loginUser($user);
        $crawler = $client->request('GET', '/dashboard');
        $this->assertResponseIsSuccessful();

        $this->assertSelectorTextContains('#commencer-ici', 'Commencer ici');
        $html = (string) $client->getResponse()->getContent();
        $this->assertLessThan(strpos($html, 'class="dash-hero"'), strpos($html, 'id="commencer-ici"'), 'Avant « Bonjour »');
        $this->assertCount(1, $crawler->filter('.ks-sheet__start'), 'Dans le menu du téléphone');
        $this->assertSelectorNotExists('.ks-start-pill', 'Pas de pastille sur l\'accueil : la carte suffit');
        $this->assertSelectorNotExists('.ks-start-bar', 'Plus de bandeau');
    }

    public function testOtherPagesRemindWhereToStart(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $client->loginUser($user);
        $crawler = $client->request('GET', '/mes-tests/');
        $this->assertResponseIsSuccessful();
        $bar = $crawler->filter('a.ks-start-pill');
        $this->assertCount(1, $bar);
        $this->assertSelectorNotExists('.ks-start-bar', 'Plus de bandeau en haut des pages');
        $this->assertStringContainsString('Commencer ici', $bar->text());
        $this->assertStringContainsString('1 sur', (string) $bar->attr('aria-label'), 'Lu en entier par un lecteur d\'écran');
        $this->assertMatchesRegularExpression('/1\/[45]/', $bar->text(), '4 premiers pas avec le parcours du Plan de Vie publié, 5 sans');
    }
}
