<?php

namespace App\Tests\Media;

use App\Media\Service\WeeklyFigures;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Les chiffres du lundi (10/12/2026) : des totaux anonymes envoyés aux administrateurs, une fois le lundi. */
class WeeklyFiguresTest extends WebTestCase
{
    use AccountTestTrait;

    public function testCountsSignupsReturnsAndOpeningsFromTheReminder(): void
    {
        $client = static::createClient();
        $figures = static::getContainer()->get(WeeklyFigures::class);
        $tomorrow = new \DateTimeImmutable('tomorrow'); // la semaine compte jusqu'à « hier » : demain, elle inclut aujourd'hui
        $before = $figures->figures($tomorrow);

        $user = $this->createUser();
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $this->em()->getConnection()->update('`user`', ['last_active_at' => (new \DateTimeImmutable('-10 days'))->format('Y-m-d H:i:s')], ['id' => $user->getId()]);
        $this->em()->clear();
        $client->loginUser($this->findUser($user->getEmail()));
        $client->request('GET', '/dashboard');
        $this->assertSelectorExists('#bon-retour');
        $client->request('GET', '/rapide?depuis=rappel');
        $this->assertResponseIsSuccessful();
        $client->request('GET', '/rapide');

        $after = $figures->figures($tomorrow);
        $this->assertSame($before['signups'][0] + 1, $after['signups'][0]);
        $this->assertSame($before['returns'][0] + 1, $after['returns'][0], 'Un retour après 7 jours d\'absence');
        $this->assertSame($before['fromReminder'][0] + 1, $after['fromReminder'][0], 'Seulement l\'ouverture depuis le rappel');
        $this->assertGreaterThanOrEqual(1, $after['active']);
    }

    public function testSentToAdministratorsOnMondaysOnlyAndOnce(): void
    {
        static::createClient();
        $figures = static::getContainer()->get(WeeklyFigures::class);
        $monday = new \DateTimeImmutable('next monday');
        $this->em()->getConnection()->delete('usage_count', ['section' => WeeklyFigures::SENT_MARK, 'day' => $monday->format('Y-m-d')]);

        $this->assertSame(0, $figures->sendIfMonday($monday->modify('+1 day')), 'Pas le mardi');
        $sent = $figures->sendIfMonday($monday);
        $this->assertGreaterThanOrEqual(1, $sent, 'Au moins l\'administrateur de test');
        $email = $this->lastEmail();
        $this->assertStringStartsWith('Les chiffres de la semaine', (string) $email->getSubject());
        $html = (string) $email->getHtmlBody();
        $this->assertStringContainsString('Nouveaux inscrits', $html);
        $this->assertStringContainsString('Paiements PRO validés', $html);
        $this->assertStringContainsString('/admin/paiements', $html);
        $this->assertSame(0, $figures->sendIfMonday($monday), 'Une seule fois le même lundi');
    }
}
