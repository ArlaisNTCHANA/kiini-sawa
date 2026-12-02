<?php

namespace App\Tests\Mobile;

use App\Journal\Entity\ReflectionNote;
use App\Planner\Entity\PlannerTask;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** La Bible dans l'application mobile (02/12/2026) : traductions à télécharger, notes et mises en pratique (lot 2). */
final class MobileBibleTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return array{status: int, json: array<string, mixed>, cache: ?string} */
    private function api(string $method, string $path, ?array $payload = null, ?string $bearer = null): array
    {
        $headers = ['HTTP_ACCEPT' => 'application/json'];
        if (null !== $payload) {
            $headers['CONTENT_TYPE'] = 'application/json';
        }
        if (null !== $bearer) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$bearer;
        }
        $this->client->request($method, $path, server: $headers, content: null !== $payload ? json_encode($payload, JSON_THROW_ON_ERROR) : null);
        $r = $this->client->getResponse();

        return ['status' => $r->getStatusCode(), 'json' => json_decode((string) $r->getContent(), true) ?? [], 'cache' => $r->headers->get('Cache-Control')];
    }

    private function login(): array
    {
        $user = $this->createUser();
        $res = $this->api('POST', '/api/mobile/v1/connexion', ['email' => $user->getEmail(), 'password' => 'mot-de-passe-solide', 'appareil' => 'Test Phone']);
        $this->assertSame(200, $res['status']);

        return [$user, $res['json']['accessToken']];
    }

    public function testTheAppGetsTranslationsBooksAndTheFileToKeep(): void
    {
        $this->assertSame(401, $this->api('GET', '/api/mobile/v1/bible')['status']);
        [, $token] = $this->login();
        $res = $this->api('GET', '/api/mobile/v1/bible', bearer: $token);
        $this->assertSame(200, $res['status']);
        $this->assertStringContainsString('no-store', (string) $res['cache']);
        $this->assertSame(['lsg', 'darby', 'bsb', 'web'], array_column($res['json']['traductions'], 'code'));
        $this->assertSame('lsg', $res['json']['parDefaut']);
        $lsg = $res['json']['traductions'][0];
        $this->assertSame('/bible/hors-ligne/lsg.json?v='.$lsg['version'], $lsg['fichier']);
        $this->assertCount(66, $res['json']['livres']);
        $this->assertSame(['code' => 'JOH', 'adresse' => 'jean', 'nom' => 'Jean', 'testament' => 'NT', 'unChapitre' => false], $res['json']['livres'][42]);
        $this->assertSame('1CO', $res['json']['abreviations']['1 co']);
        $this->assertContains('Pensée', array_column($res['json']['typesDeNote'], 'libelle'));
        $this->assertSame([], $res['json']['objectifs']['croissance']);

        // Le fichier lui-même est public (le téléphone le télécharge sans jeton)
        $this->client->request('GET', $lsg['fichier']);
        $this->assertResponseIsSuccessful();
    }

    public function testNotesAndPracticeFromThePhone(): void
    {
        [$user, $token] = $this->login();
        $res = $this->api('POST', '/api/mobile/v1/bible/notes', ['passage' => 'JOH 3:16-18', 'contenu' => 'Merci Seigneur.', 'type' => 'PRAYER'], $token);
        $this->assertSame(201, $res['status']);
        $this->assertSame(['JOH 3:16-18', 'Jean 3:16-18', 'PRAYER', 'Prière', 'Merci Seigneur.'], [$res['json']['note']['passage'], $res['json']['note']['libelle'], $res['json']['note']['type'], $res['json']['note']['typeLibelle'], $res['json']['note']['contenu']]);

        $this->assertSame(201, $this->api('POST', '/api/mobile/v1/bible/pratique', ['passage' => 'JOH 3', 'type' => 'agenda', 'titre' => 'Lire Jean 3 à ma famille', 'date' => '2027-02-01'], $token)['status']);
        $error = $this->api('POST', '/api/mobile/v1/bible/pratique', ['passage' => 'JOH 3', 'type' => 'action', 'titre' => 'Sans objectif'], $token);
        $this->assertSame(400, $error['status']);
        $this->assertSame('INVALID_PRACTICE', $error['json']['code']);
        $this->assertSame(400, $this->api('POST', '/api/mobile/v1/bible/notes', ['passage' => 'JOH 99:1', 'contenu' => 'x'], $token)['status']);
        $this->assertSame(400, $this->api('POST', '/api/mobile/v1/bible/notes', ['passage' => 'JOH 3:1', 'contenu' => ' '], $token)['status']);

        $res = $this->api('GET', '/api/mobile/v1/bible/JOH/3', bearer: $token);
        $this->assertSame(200, $res['status']);
        $this->assertCount(1, $res['json']['notes']);
        $this->assertSame([16, 17, 18], $res['json']['versetsCommentes']);
        $this->assertSame([['type' => 'agenda', 'titre' => 'Lire Jean 3 à ma famille', 'passage' => 'JOH 3', 'libelle' => 'Jean 3']], $res['json']['misesEnPratique']);
        $this->assertSame(404, $this->api('GET', '/api/mobile/v1/bible/JOH/99', bearer: $token)['status']);

        $this->assertSame('JOH 3:16-18', $this->em()->getRepository(ReflectionNote::class)->findOneBy(['user' => $user->getId()])->getBibleRef());
        $this->assertSame('2027-02-01', $this->em()->getRepository(PlannerTask::class)->findOneBy(['user' => $user->getId()])->getDate()->format('Y-m-d'));

        // Rien d'un autre compte
        [, $other] = $this->login();
        $this->assertSame([], $this->api('GET', '/api/mobile/v1/bible/JOH/3', bearer: $other)['json']['notes']);
    }

    /** Design du 02/12/2026 : surligner, titre, modifier et supprimer une note, liste de tout. */
    public function testHighlightsAndEditableNotesFromThePhone(): void
    {
        [, $token] = $this->login();
        $meta = $this->api('GET', '/api/mobile/v1/bible', bearer: $token)['json'];
        $this->assertSame(['jaune', 'vert', 'bleu', 'rose', 'orange'], array_column($meta['couleurs'], 'cle'));

        $res = $this->api('POST', '/api/mobile/v1/bible/surligner', ['passage' => 'JOH 3:16-17', 'couleur' => 'vert'], $token);
        $this->assertSame(200, $res['status']);
        $this->assertSame(['16' => 'vert', '17' => 'vert'], $res['json']['surlignages']);
        $this->assertSame(['16' => 'vert'], $this->api('POST', '/api/mobile/v1/bible/surligner', ['passage' => 'JOH 3:17', 'couleur' => ''], $token)['json']['surlignages']);
        $this->assertSame(400, $this->api('POST', '/api/mobile/v1/bible/surligner', ['passage' => 'JOH 3', 'couleur' => 'vert'], $token)['status']);

        $note = $this->api('POST', '/api/mobile/v1/bible/notes', ['passage' => 'JOH 3:16-18', 'titre' => 'Aimé', 'contenu' => 'Merci.', 'type' => 'PRAYER'], $token)['json']['note'];
        $this->assertSame(['Aimé', 16, 18], [$note['titre'], $note['debut'], $note['fin']]);
        $chapter = $this->api('GET', '/api/mobile/v1/bible/JOH/3', bearer: $token)['json'];
        $this->assertSame(['16' => 'vert'], $chapter['surlignages']);
        $this->assertSame(['18' => [$note['id']]], $chapter['notesParVerset']);

        $res = $this->api('PATCH', '/api/mobile/v1/bible/notes/'.$note['id'], ['titre' => '', 'contenu' => 'Merci encore.', 'type' => 'REFLECTION'], $token);
        $this->assertSame([null, 'Merci encore.', 'Pensée'], [$res['json']['note']['titre'], $res['json']['note']['contenu'], $res['json']['note']['typeLibelle']]);

        $groups = $this->api('GET', '/api/mobile/v1/bible/mes-passages', bearer: $token)['json']['groupes'];
        $this->assertSame('Jean 3', $groups[0]['libelle']);
        $this->assertSame('vert', $groups[0]['surlignages'][0]['couleur']);
        $this->assertStringStartsWith('Car Dieu a tant aimé', $groups[0]['surlignages'][0]['texte']);
        $this->assertSame('Merci encore.', $groups[0]['notes'][0]['contenu']);
        $this->assertSame([], $this->api('GET', '/api/mobile/v1/bible/mes-passages?couleur=rose', bearer: $token)['json']['groupes']);

        [, $other] = $this->login();
        $this->assertSame(404, $this->api('DELETE', '/api/mobile/v1/bible/notes/'.$note['id'], bearer: $other)['status']);
        $this->assertSame(200, $this->api('DELETE', '/api/mobile/v1/bible/notes/'.$note['id'], bearer: $token)['status']);
        $this->assertSame([], $this->api('GET', '/api/mobile/v1/bible/JOH/3', bearer: $token)['json']['notes']);
    }

    /** Lot 3 (02/12/2026) : verset du jour et plans de lecture depuis le téléphone. */
    public function testVerseOfTheDayAndReadingPlansFromThePhone(): void
    {
        [, $token] = $this->login();
        $today = $this->api('GET', '/api/mobile/v1/bible/aujourdhui', bearer: $token)['json'];
        $this->assertNotEmpty($today['verset']['texte']);
        $this->assertFalse($today['verset']['personnel']);
        $this->assertSame([], $today['lectures']);

        $plans = $this->api('GET', '/api/mobile/v1/bible/plans', bearer: $token)['json']['plans'];
        $this->assertSame(['bible-un-an', 'nouveau-testament-90-jours', 'evangiles-30-jours', 'psaumes-30-jours', 'proverbes-31-jours'], array_column($plans, 'cle'));

        $res = $this->api('POST', '/api/mobile/v1/bible/plans/proverbes-31-jours/commencer', bearer: $token);
        $this->assertSame(201, $res['status']);
        $this->assertTrue($res['json']['rituelCree']);
        $this->assertSame([1, 'Proverbes 1', [['livre' => 'PRO', 'chapitre' => 1]]], [$res['json']['suivi']['jour'], $res['json']['suivi']['libelle'], $res['json']['suivi']['chapitres']]);

        $res = $this->api('POST', '/api/mobile/v1/bible/plans/proverbes-31-jours/jour', ['jour' => 1, 'fait' => true], $token);
        $this->assertSame(2, $res['json']['suivi']['jour']);
        $this->assertSame(400, $this->api('POST', '/api/mobile/v1/bible/plans/proverbes-31-jours/jour', ['jour' => 40], $token)['status']);

        $plan = $this->api('GET', '/api/mobile/v1/bible/plans/proverbes-31-jours', bearer: $token)['json'];
        $this->assertCount(31, $plan['calendrier']);
        $this->assertTrue($plan['calendrier'][0]['lu']);
        $this->assertSame('Proverbes 2', $this->api('GET', '/api/mobile/v1/bible/aujourdhui', bearer: $token)['json']['lectures'][0]['libelle']);

        $this->api('POST', '/api/mobile/v1/bible/plans/proverbes-31-jours/arreter', bearer: $token);
        $this->assertSame([], $this->api('GET', '/api/mobile/v1/bible/aujourdhui', bearer: $token)['json']['lectures']);
        $this->assertSame(404, $this->api('GET', '/api/mobile/v1/bible/plans/inconnu', bearer: $token)['status']);
    }
}
