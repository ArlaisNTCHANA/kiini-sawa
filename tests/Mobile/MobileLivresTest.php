<?php

namespace App\Tests\Mobile;

use App\Livres\Entity\BookReference;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * API mobile de « Mes livres » : réservé à PRO (403 pro_required), code-barres (ISBN), recherche par titre,
 * notes, citations courtes, actions reliées aux plans, fiche de fin de lecture, données privées.
 */
final class MobileLivresTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return array{status: int, json: array<string, mixed>} */
    private function api(string $method, string $path, ?array $payload = null, ?string $bearer = null): array
    {
        $headers = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        if (null !== $bearer) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$bearer;
        }
        $this->client->request($method, $path, server: $headers, content: null !== $payload ? json_encode($payload, \JSON_THROW_ON_ERROR) : null);
        $json = json_decode((string) $this->client->getResponse()->getContent(), true);

        return ['status' => $this->client->getResponse()->getStatusCode(), 'json' => \is_array($json) ? $json : []];
    }

    private function login(string $email): string
    {
        $res = $this->api('POST', '/api/mobile/v1/connexion', ['email' => $email, 'password' => 'mot-de-passe-solide', 'appareil' => 'Test']);
        $this->assertSame(200, $res['status']);

        return $res['json']['accessToken'];
    }

    public function testFreeAccountGetsProRequiredAndSeesTheFeatureFlag(): void
    {
        $user = $this->createUser();
        $token = $this->login($user->getEmail());
        $res = $this->api('GET', '/api/mobile/v1/livres', bearer: $token);
        $this->assertSame(403, $res['status']);
        $this->assertSame('pro_required', $res['json']['code']);
        $this->assertSame('livres', $res['json']['feature']);

        $login = $this->api('POST', '/api/mobile/v1/connexion', ['email' => $user->getEmail(), 'password' => 'mot-de-passe-solide', 'appareil' => 'Test']);
        $this->assertFalse($this->findFeature($login['json'], 'livres'));
    }

    /** Le drapeau « livres » se trouve dans les droits renvoyés à la connexion, où qu'ils soient rangés. */
    private function findFeature(array $json, string $feature): ?bool
    {
        $found = null;
        array_walk_recursive($json, function ($value, $key) use ($feature, &$found): void {
            if ($key === $feature && \is_bool($value)) {
                $found = $value;
            }
        });

        return $found;
    }

    public function testTheReadingCircuitFromThePhone(): void
    {
        $this->em()->createQuery('DELETE FROM '.BookReference::class.' r WHERE r.isbn = :i')->setParameter('i', '9782070612758')->execute();
        $user = $this->createUser(pro: true);
        $token = $this->login($user->getEmail());

        // Code-barres scanné
        $scan = $this->api('GET', '/api/mobile/v1/livres/isbn/9782070612758', bearer: $token);
        $this->assertSame(200, $scan['status']);
        $this->assertTrue($scan['json']['found']);
        $this->assertSame('Le Petit Prince', $scan['json']['book']['title']);
        $this->assertStringStartsWith('/api/mobile/v1/livres/couverture/', $scan['json']['book']['cover']);
        $this->assertSame(400, $this->api('GET', '/api/mobile/v1/livres/isbn/9782070612759', bearer: $token)['status']);
        $unknown = $this->api('GET', '/api/mobile/v1/livres/isbn/9791000000008', bearer: $token);
        $this->assertFalse($unknown['json']['found']);

        // Titre lu sur la couverture
        $search = $this->api('GET', '/api/mobile/v1/livres/recherche?q=petit%20prince', bearer: $token);
        $this->assertCount(2, $search['json']['results']);

        // Ajout, avec le résumé capté sur la quatrième de couverture
        $created = $this->api('POST', '/api/mobile/v1/livres', ['title' => 'Le Petit Prince', 'author' => 'Antoine de Saint-Exupéry', 'isbn' => '9782070612758', 'summary' => 'Un aviateur rencontre un petit prince.', 'status' => 'READING', 'tags' => ['Famille']], $token);
        $this->assertSame(201, $created['status']);
        $book = $created['json']['book'];
        $this->assertSame('READING', $book['status']);
        $this->assertNotNull($book['cover']);
        $this->assertSame([['id' => $book['tags'][0]['id'], 'name' => 'Famille']], $book['tags']);
        $id = $book['id'];

        $this->client->request('GET', $book['cover'], server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        $this->assertResponseIsSuccessful();

        // Citation (texte lu sur la photo de la page) et note
        $quote = $this->api('POST', "/api/mobile/v1/livres/$id/notes", ['kind' => 'QUOTE', 'content' => 'On ne voit bien qu\'avec le cœur.', 'page' => '72', 'comment' => 'Regarder les gens autrement.'], $token);
        $this->assertSame(201, $quote['status']);
        $this->assertSame(422, $this->api('POST', "/api/mobile/v1/livres/$id/notes", ['kind' => 'QUOTE', 'content' => str_repeat('x', 1001)], $token)['status']);
        $this->api('POST', "/api/mobile/v1/livres/$id/notes", ['kind' => 'NOTE', 'content' => 'Relire avec mes enfants.'], $token);

        // Les plans et leurs objectifs, puis une action reliée au Plan de Transmission
        $goals = $this->api('GET', '/api/mobile/v1/livres/objectifs', bearer: $token);
        $this->assertSame(['VIE', 'CROISSANCE', 'DEVELOPPEMENT', 'HYGIENE', 'INTENDANCE', 'TRANSMISSION'], array_column($goals['json']['plans'], 'key'));
        $action = $this->api('POST', "/api/mobile/v1/livres/$id/actions", ['title' => 'Lire un chapitre chaque soir à mes enfants', 'plan' => 'TRANSMISSION', 'form' => 'RITUEL', 'frequency' => 'DAILY', 'sourceId' => $quote['json']['note']['id']], $token);
        $this->assertSame(201, $action['status']);
        $this->assertSame('RITUEL', $action['json']['action']['form']);
        $this->assertSame('Inspiré par : Le Petit Prince, p. 72', $action['json']['action']['inspiredBy']);
        $this->assertSame(422, $this->api('POST', "/api/mobile/v1/livres/$id/actions", ['title' => 'Sans plan'], $token)['status']);

        $done = $this->api('POST', '/api/mobile/v1/livres/actions/'.$action['json']['action']['id'].'/fait', ['done' => true], $token);
        $this->assertTrue($done['json']['action']['done']);

        // Fin de lecture
        $updated = $this->api('PATCH', "/api/mobile/v1/livres/$id", ['status' => 'READ', 'learned' => 'L\'essentiel est invisible.', 'willDo' => 'Prendre du temps.', 'passOn' => 'Mes enfants.', 'rating' => 5], $token);
        $this->assertSame('READ', $updated['json']['book']['status']);
        $this->assertNotNull($updated['json']['book']['finishedAt']);
        $this->assertSame('Mes enfants.', $updated['json']['book']['passOn']);

        $detail = $this->api('GET', "/api/mobile/v1/livres/$id", bearer: $token)['json']['book'];
        $this->assertCount(1, $detail['quotes']);
        $this->assertCount(1, $detail['notes']);
        $this->assertCount(1, $detail['actions']);

        $list = $this->api('GET', '/api/mobile/v1/livres', bearer: $token)['json'];
        $this->assertSame(1, $list['counts']['READ']);
        $this->assertSame(1000, $list['quoteMax']);

        // Un autre compte ne voit rien
        $other = $this->createUser(pro: true);
        $otherToken = $this->login($other->getEmail());
        $this->assertSame(404, $this->api('GET', "/api/mobile/v1/livres/$id", bearer: $otherToken)['status']);
        $this->assertSame(404, $this->api('DELETE', '/api/mobile/v1/livres/notes/'.$quote['json']['note']['id'], bearer: $otherToken)['status']);
        $this->assertSame([], $this->api('GET', '/api/mobile/v1/livres', bearer: $otherToken)['json']['books']);

        $this->assertSame(200, $this->api('DELETE', "/api/mobile/v1/livres/$id", bearer: $token)['status']);
        $this->assertSame(404, $this->api('GET', "/api/mobile/v1/livres/$id", bearer: $token)['status']);
    }
    /** Test d'intrusion du 08/12/2026 : une liste à la place d'un texte, un nombre démesuré, une date impossible. */
    public function testMalformedInputIsRefusedCleanly(): void
    {
        $token = $this->login($this->createUser(pro: true)->getEmail());
        $this->assertSame(422, $this->api('POST', '/api/mobile/v1/livres', ['title' => ['a']], $token)['status']);
        $this->assertSame(422, $this->api('POST', '/api/mobile/v1/livres', ['title' => ['x' => 1]], $token)['status']);

        $created = $this->api('POST', '/api/mobile/v1/livres', ['title' => 'Robuste', 'year' => 1e30, 'tags' => [['a'], 'Foi']], $token);
        $this->assertSame(201, $created['status']);
        $this->assertNull($created['json']['book']['year']);
        $id = $created['json']['book']['id'];

        $this->assertSame(422, $this->api('POST', "/api/mobile/v1/livres/$id/notes", ['content' => ['a']], $token)['status']);
        $this->assertSame(422, $this->api('POST', "/api/mobile/v1/livres/$id/actions", ['title' => ['a'], 'plan' => 'VIE'], $token)['status']);
        $this->assertSame(422, $this->api('POST', "/api/mobile/v1/livres/$id/actions", ['title' => 'a', 'plan' => ['VIE']], $token)['status']);
        $this->assertSame(422, $this->api('POST', "/api/mobile/v1/livres/$id/actions", ['title' => 'a', 'plan' => 'VIE', 'form' => 'AGENDA', 'date' => '2026-13-45'], $token)['status']);
        $this->assertSame(201, $this->api('POST', "/api/mobile/v1/livres/$id/actions", ['title' => 'a', 'plan' => 'VIE', 'form' => 'AGENDA', 'date' => '2026-12-24'], $token)['status']);
    }
}
