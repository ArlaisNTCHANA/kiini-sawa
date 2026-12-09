<?php

namespace App\Tests\Shared;

use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tour sur téléphone (09/12/2026) : ce qui peut se vérifier sans navigateur.
 */
final class PhoneLayoutTest extends WebTestCase
{
    use AccountTestTrait;

    public function testNextStepKeepsCapitalsAndWraps(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());
        $crawler = $client->request('GET', '/mes-plans');
        $this->assertResponseIsSuccessful();
        $next = $crawler->filter('.pc__next');
        $this->assertCount(1, $next);
        $this->assertStringContainsString('écrire le But de Dieu pour ma vie', $next->text(), '« Dieu » garde sa majuscule');
    }

    public function testAgendaArrowsHaveNamesAndOpenOnTheDayOnPhones(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());
        $crawler = $client->request('GET', '/planner');
        $this->assertResponseIsSuccessful();
        $this->assertSame(['Période précédente', 'Période suivante'], $crawler->filter('.planner-nav-btn')->each(fn ($b) => $b->attr('aria-label')));
        $this->assertStringContainsString("matchMedia('(max-width: 639px)').matches ? 'day' : 'month'", (string) $client->getResponse()->getContent());
    }
}
