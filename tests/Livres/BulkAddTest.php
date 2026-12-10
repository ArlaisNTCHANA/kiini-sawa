<?php

namespace App\Tests\Livres;

use App\Livres\Entity\Book;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Plusieurs livres d'un coup (lot A, 10/12/2026) : numéros ISBN scannés ou tapés, un par ligne ; caméra permise sur la
 * seule page d'ajout.
 */
class BulkAddTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** ISBN-13 valide fabriqué à partir de 12 chiffres (chiffre de contrôle calculé). */
    private static function isbn(string $twelve): string
    {
        $sum = 0;
        foreach (str_split($twelve) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }

        return $twelve.((10 - $sum % 10) % 10);
    }

    private function post(string $isbns, string $status = 'TO_READ'): void
    {
        $this->client->request('POST', '/mes-livres/ajouter-plusieurs', ['_csrf_token' => FixedCsrfTokenManager::VALUE, 'isbns' => $isbns, 'status' => $status]);
    }

    public function testFoundBooksAreAddedOthersAreReported(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $unknown = self::isbn('978030640615');

        $this->post("978-2-07-061275-8\n$unknown\n1234", 'READING');
        $this->assertResponseRedirects('/mes-livres');
        $this->client->followRedirect();
        $page = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('1 livre ajouté : « Le Petit Prince »', $page);
        $this->assertStringContainsString('Aucune base ne connaît ces numéros : '.$unknown, $page);
        $this->assertStringContainsString('Numéros non valides, ignorés : 1234', $page);

        $books = $this->em()->getRepository(Book::class)->findBy(['user' => $user]);
        $this->assertCount(1, $books);
        $this->assertSame('READING', $books[0]->getStatus());
        $this->assertSame('9782070612758', $books[0]->getIsbn());

        // Une seconde fois : rien en double
        $this->post('9782070612758');
        $this->client->followRedirect();
        $this->assertStringContainsString('Déjà dans votre bibliothèque : « Le Petit Prince »', $this->client->getResponse()->getContent());
        $this->assertCount(1, $this->em()->getRepository(Book::class)->findBy(['user' => $user]));
    }

    public function testAtMostTwentyAtOnceTheRestIsKeptInTheList(): void
    {
        $this->client->loginUser($this->createUser(pro: true));
        $isbns = array_map(fn (int $i) => self::isbn('9790000000'.str_pad((string) $i, 2, '0', \STR_PAD_LEFT)), range(1, 22));
        $this->post(implode(' ', $isbns));
        $this->assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        $this->assertStringContainsString('isbns='.$isbns[20], urldecode(str_replace('+', ' ', $location)));
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#lv-isbns', $isbns[21]);
        $this->assertStringContainsString('20 livres au plus à la fois', $this->client->getResponse()->getContent());
    }

    public function testCameraIsAllowedOnlyOnTheAddPage(): void
    {
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/mes-livres/ajouter');
        $this->assertResponseIsSuccessful();
        $this->assertStringStartsWith('camera=(self)', (string) $this->client->getResponse()->headers->get('Permissions-Policy'));
        $this->assertSelectorExists('form[data-controller="isbn-scanner"] textarea[name=isbns]');

        $this->client->request('GET', '/mes-livres');
        $this->assertStringStartsWith('camera=()', (string) $this->client->getResponse()->headers->get('Permissions-Policy'));
    }

    public function testEmptyListAsksForANumber(): void
    {
        $this->client->loginUser($this->createUser(pro: true));
        $this->post('  ');
        $this->assertResponseRedirects('/mes-livres/ajouter');
        $this->client->followRedirect();
        $this->assertStringContainsString('Scannez ou tapez au moins un numéro ISBN', $this->client->getResponse()->getContent());
    }
}
