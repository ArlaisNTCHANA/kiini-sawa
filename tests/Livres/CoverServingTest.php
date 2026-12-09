<?php

namespace App\Tests\Livres;

use App\Livres\Service\CoverStore;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Couvertures servies sans connexion ni base de données (10/12/2026) : une page de livres en demande une vingtaine à la
 * fois, et l'hébergeur limite les connexions simultanées à la base.
 */
class CoverServingTest extends WebTestCase
{
    use AccountTestTrait;

    private function cover(): string
    {
        $img = imagecreatetruecolor(60, 90);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 46, 107, 83));
        ob_start();
        imagepng($img);

        return (string) static::getContainer()->get(CoverStore::class)->save((string) ob_get_clean());
    }

    public function testCoverIsServedWithoutSessionNorDatabase(): void
    {
        $client = static::createClient();
        $name = $this->cover();

        // Même avec une session ouverte (le cookie part avec chaque image)
        $client->loginUser($this->createUser(pro: true));
        $client->request('GET', '/mes-livres');
        $client->enableProfiler();
        $client->request('GET', '/mes-livres/couverture/'.$name);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'image/png');
        $this->assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));
        $this->assertSame(0, $client->getProfile()->getCollector('db')->getQueryCount(), 'Aucune requête à la base');
        $this->assertEmpty($client->getResponse()->headers->getCookies(), 'Pas de session touchée');

        // Sans être connecté (Partenaire de Redevabilité sans compte, page de suivi)
        $client->restart();
        $client->request('GET', '/mes-livres/couverture/'.$name);
        $this->assertResponseIsSuccessful();

        // Un nom inventé ou mal formé : introuvable
        $client->request('GET', '/mes-livres/couverture/'.str_repeat('0', 32).'.jpg');
        $this->assertResponseStatusCodeSame(404);
        $client->request('GET', '/mes-livres/couverture/..%2F..%2F.env');
        $this->assertNotSame(200, $client->getResponse()->getStatusCode());
    }
}
