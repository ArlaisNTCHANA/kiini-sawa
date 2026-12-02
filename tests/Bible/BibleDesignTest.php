<?php

namespace App\Tests\Bible;

use App\Bible\Entity\BibleHighlight;
use App\Journal\Entity\ReflectionNote;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * La Bible, design du 02/12/2026 : surligner en couleur, notes avec titre (modifier, supprimer), bulles dans la marge,
 * page « Mes surlignages et notes », filtre « La Bible » du journal.
 */
class BibleDesignTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function token(): string
    {
        $this->client->request('GET', '/bible/jean/3');

        return (string) $this->client->getCrawler()->filter('[data-bible-note-form] input[name="_token"]')->attr('value');
    }

    private function highlight(string $token, string $ref, string $color): array
    {
        $this->client->request('POST', '/mes-passages/surligner', ['_token' => $token, 'ref' => $ref, 'couleur' => $color]);

        return ['status' => $this->client->getResponse()->getStatusCode(), 'json' => json_decode((string) $this->client->getResponse()->getContent(), true)];
    }

    public function testHighlightingVersesInColour(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $token = $this->token();
        $this->assertSelectorExists('[data-bible-toolbar], .bb-toolbar [data-bible-tool="aa"]');
        $this->assertSelectorExists('[data-bible-selection] [data-bible-color="vert"]');

        $res = $this->highlight($token, 'JOH 3:16-18', 'jaune');
        $this->assertSame(200, $res['status']);
        $this->assertSame(['16' => 'jaune', '17' => 'jaune', '18' => 'jaune'], $res['json']['surlignages']);
        $res = $this->highlight($token, 'JOH 3:17', 'vert');
        $this->assertSame(['16' => 'jaune', '17' => 'vert', '18' => 'jaune'], $res['json']['surlignages']);
        $res = $this->highlight($token, 'JOH 3:18', '');
        $this->assertSame(['16' => 'jaune', '17' => 'vert'], $res['json']['surlignages']);

        $this->assertSame(400, $this->highlight($token, 'JOH 3', 'jaune')['status'], 'Un chapitre entier ne se surligne pas.');
        $this->assertSame(400, $this->highlight($token, 'JOH 3:1', 'violet')['status']);
        $this->assertSame(400, $this->highlight('faux', 'JOH 3:1', 'jaune')['status']);
        $this->assertSame(2, $this->em()->getRepository(BibleHighlight::class)->count(['user' => $user->getId()]));

        // La page du chapitre reçoit les surlignages ; un autre compte ne les voit pas
        $this->client->request('GET', '/bible/jean/3');
        $this->assertStringContainsString('&quot;16&quot;&#x3A;&quot;jaune&quot;', (string) $this->client->getResponse()->getContent());
        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/bible/jean/3');
        $this->assertStringNotContainsString('jaune&quot;', (string) $this->client->getResponse()->getContent());

        // Visiteur : pas de surlignage
        $this->client->restart();
        $this->client->request('POST', '/mes-passages/surligner', ['ref' => 'JOH 3:16', 'couleur' => 'jaune']);
        $this->assertResponseRedirects();
    }

    public function testANoteHasATitleCanBeEditedAndDeleted(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $token = $this->token();
        $this->client->request('POST', '/mes-passages/note', ['_token' => $token, 'ref' => 'JOH 3:16', 'title' => 'Dieu aime', 'content' => 'Tant aimé.', 'type' => 'REFLECTION']);
        $note = $this->em()->getRepository(ReflectionNote::class)->findOneBy(['user' => $user->getId()]);
        $this->assertSame('Dieu aime', $note->getTitle());

        $this->client->request('GET', '/bible/jean/3');
        $this->assertSelectorTextContains('[data-bible-note] .bb-note__title', 'Dieu aime');
        $this->assertSelectorExists('#v16 [data-bible-bubble="16"]');
        $this->assertSelectorExists('[data-bible-note-edit="'.$note->getId().'"]');

        $this->client->request('POST', '/mes-passages/note/'.$note->getId(), ['_token' => $token, 'ref' => 'JOH 3:16', 'title' => '', 'content' => 'Texte revu.', 'type' => 'PRAYER']);
        $this->assertResponseRedirects('/bible/jean/3#mes-notes');
        $this->em()->clear();
        $note = $this->em()->getRepository(ReflectionNote::class)->find($note->getId());
        $this->assertSame([null, 'Texte revu.', 'PRAYER'], [$note->getTitle(), $note->getContent(), $note->getType()->value]);

        // Le journal montre le titre ; le filtre « La Bible » ne garde que les notes écrites sous un passage
        $this->em()->persist((new ReflectionNote())->setUser($this->em()->getReference(\App\Compte\Entity\User::class, $user->getId()))->setTitle('Hors Bible')->setContent('Autre')->setDate(new \DateTime()));
        $this->em()->flush();
        $this->client->request('GET', '/api/journal/entries?type=BIBLE');
        $entries = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertSame(['Texte revu.'], array_column($entries['entries'], 'content'));
        $this->assertSame(1, $entries['totalCount']);
        $this->client->request('GET', '/api/journal/entries');
        $this->assertContains('Hors Bible', array_column(json_decode((string) $this->client->getResponse()->getContent(), true)['entries'], 'title'));

        // Supprimer : seulement sa propre note
        $other = $this->createUser();
        $this->client->loginUser($other);
        $otherToken = $this->token();
        $this->client->request('POST', '/mes-passages/note/'.$note->getId().'/supprimer', ['_token' => $otherToken, 'ref' => 'JOH 3']);
        $this->assertNotNull($this->em()->getRepository(ReflectionNote::class)->find($note->getId()));
        $this->client->loginUser($user);
        $this->client->request('POST', '/mes-passages/note/'.$note->getId().'/supprimer', ['_token' => $token, 'ref' => 'JOH 3']);
        $this->assertResponseRedirects('/bible/jean/3#mes-notes');
        $this->em()->clear();
        $this->assertNull($this->em()->getRepository(ReflectionNote::class)->find($note->getId()));
    }

    public function testTheOverviewListsHighlightsAndNotesInBibleOrder(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $token = $this->token();
        $this->highlight($token, 'JOH 3:16-17', 'bleu');
        $this->highlight($token, 'JOH 3:18', 'bleu');
        $this->highlight($token, 'GEN 1:1', 'rose');
        $this->client->request('POST', '/mes-passages/note', ['_token' => $token, 'ref' => 'PSA 23:1', 'title' => 'Mon berger', 'content' => 'Je ne manque de rien.', 'type' => 'PRAYER']);

        $this->client->request('GET', '/mes-passages');
        $this->assertResponseIsSuccessful();
        $chapters = $this->client->getCrawler()->filter('[data-bible-overview-chapter]')->each(fn ($n) => $n->attr('data-bible-overview-chapter'));
        $this->assertSame(['GEN 1', 'PSA 23', 'JOH 3'], $chapters);
        $this->assertSelectorTextContains('[data-bible-overview-chapter="JOH 3"] [data-bible-overview-highlight="bleu"]', 'Jean 3:16-18');
        $this->assertSelectorTextContains('[data-bible-overview-chapter="JOH 3"] [data-bible-overview-highlight="bleu"]', 'Car Dieu a tant aimé');
        $this->assertSelectorTextContains('[data-bible-overview-note]', 'Mon berger');

        $this->client->request('GET', '/mes-passages?couleur=rose');
        $this->assertSame(['GEN 1'], $this->client->getCrawler()->filter('[data-bible-overview-chapter]')->each(fn ($n) => $n->attr('data-bible-overview-chapter')));
        $this->client->request('GET', '/mes-passages?type=PRAYER');
        $this->assertSame(['PSA 23'], $this->client->getCrawler()->filter('[data-bible-overview-chapter]')->each(fn ($n) => $n->attr('data-bible-overview-chapter')));
        $this->client->request('GET', '/mes-passages?livre=JHN');
        $this->assertCount(3, $this->client->getCrawler()->filter('[data-bible-overview-chapter]'), 'Code inconnu : pas de filtre.');

        $this->client->restart();
        $this->client->request('GET', '/mes-passages');
        $this->assertResponseRedirects();
    }
}
