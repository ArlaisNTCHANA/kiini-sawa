<?php

namespace App\Tests\Bible;

use App\Media\Service\ReferralService;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Partager le verset du jour sur WhatsApp (10/12/2026) : le verset seul et le lien de parrainage du membre. */
class VerseShareTest extends WebTestCase
{
    use AccountTestTrait;

    public function testHomeAndQuickDayOfferTheVerseWithTheReferralLink(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $client->loginUser($user);
        $code = static::getContainer()->get(ReferralService::class)->codeFor($user);

        $crawler = $client->request('GET', '/dashboard');
        $this->assertResponseIsSuccessful();
        $link = $crawler->filter('[data-verse-share]');
        $this->assertCount(1, $link);
        $href = (string) $link->attr('href');
        $this->assertStringStartsWith('https://wa.me/?text=', $href);
        $text = urldecode(substr($href, \strlen('https://wa.me/?text=')));
        $verse = $crawler->filter('[data-bible-verse-of-day]')->text();
        $this->assertStringContainsString(trim($verse, '« »'), $text, 'Le verset lui-même');
        $this->assertStringContainsString('/i/'.$code.'?via=verset', $text, 'Le lien de parrainage du membre');
        $this->assertStringNotContainsString((string) $user->getEmail(), $text, 'Rien de personnel');

        $client->request('GET', '/api/rapide/aujourdhui');
        $snap = json_decode($client->getResponse()->getContent(), true);
        $this->assertStringEndsWith('/i/'.$code.'?via=verset', (string) $snap['verse']['link']);
    }

    public function testTheSharedLinkCountsAsAVerseShare(): void
    {
        $client = static::createClient();
        $code = static::getContainer()->get(ReferralService::class)->codeFor($this->createUser());
        $client->request('GET', '/i/'.$code.'?via=verset');
        $location = (string) $client->getResponse()->headers->get('Location');
        $this->assertStringContainsString('utm_source=parrainage', $location);
        $this->assertStringContainsString('utm_medium=whatsapp', $location);
        $this->assertStringContainsString('utm_campaign=verset', $location);
        $this->assertNotNull($client->getCookieJar()->get(ReferralService::COOKIE), 'Le parrainage est retenu comme pour un lien ordinaire');
    }
}
