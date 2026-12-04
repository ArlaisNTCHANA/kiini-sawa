<?php

namespace App\Tests\Methode;

use App\Methode\Command\SyncBookCommand;
use App\Methode\Service\BookExcerpts;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Le livre, source unique (04/12/2026) : l'application affiche les extraits nommés du livre au lieu de les recopier,
 * et une synchronisation qui perdrait un extrait utilisé s'arrête.
 */
class BookExcerptsTest extends WebTestCase
{
    use AccountTestTrait;

    private const SAMPLE = "## Chapitre 4 : Le But\n\nVoici la formule :\n\n<!-- extrait: equation-du-but -->\n> **À ce jour, je discerne que Dieu m'a fait pour \\[ACTION\\] afin que \\[CHANGEMENT\\].**\n<!-- /extrait -->\n\n- Suite.\n";

    public function testExcerptsAreReadFromTheManuscript(): void
    {
        $excerpts = BookExcerpts::extract(self::SAMPLE);
        $this->assertSame("À ce jour, je discerne que Dieu m'a fait pour [ACTION] afin que [CHANGEMENT].", $excerpts['equation-du-but']['text']);
        $this->assertSame('Chapitre 4 : Le But', $excerpts['equation-du-but']['chapter']);
        $this->assertSame([], BookExcerpts::problems($excerpts));
        $this->assertSame(['avant' => "À ce jour, je discerne que Dieu m'a fait pour", 'milieu' => 'afin que', 'fin' => '.'],
            BookExcerpts::splitEquation($excerpts['equation-du-but']['text']));
    }

    public function testMarkersNeverReachReadersAndKeepTheLayout(): void
    {
        $chapters = SyncBookCommand::split(self::SAMPLE);
        $chapter = $chapters['CHAP_04.md'];
        $this->assertStringNotContainsString('extrait', $chapter);
        $this->assertStringContainsString("Voici la formule :\n\n> **À ce jour", $chapter, 'les lignes vides autour de la citation restent');
        $this->assertStringContainsString("\\[CHANGEMENT\\].**\n\n- Suite.", $chapter);
    }

    public function testABrokenOrMissingExcerptStopsTheSync(): void
    {
        $this->assertNotEmpty(BookExcerpts::problems([]), 'extrait utilisé absent');
        $this->assertNotEmpty(BookExcerpts::problems(['equation-du-but' => ['text' => 'Dieu m\'a fait pour servir.', 'chapter' => '']]), 'blancs disparus');
        foreach (["<!-- extrait: a -->\ntexte\n", "<!-- /extrait -->\n", "<!-- extrait: a -->\nx\n<!-- /extrait -->\n<!-- extrait: a -->\ny\n<!-- /extrait -->\n"] as $broken) {
            try {
                BookExcerpts::extract($broken);
                $this->fail('balisage incorrect accepté : '.$broken);
            } catch (\UnexpectedValueException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** Le fichier versionné est à jour : chaque extrait utilisé existe et figure dans le chapitre publié. */
    public function testThePublishedExcerptsMatchTheBook(): void
    {
        $dir = \dirname(__DIR__, 2).'/content/livre';
        $excerpts = json_decode((string) file_get_contents($dir.'/'.BookExcerpts::FILE), true);
        $this->assertSame([], BookExcerpts::problems($excerpts));
        $chapter = str_replace(['**', '\\'], '', (string) file_get_contents($dir.'/CHAP_04.md'));
        $this->assertStringContainsString($excerpts['equation-du-but']['text'], $chapter);
    }

    public function testTheAppShowsTheBooksFormula(): void
    {
        $client = static::createClient();
        $formula = static::getContainer()->get(BookExcerpts::class)->equation();

        $client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.eq-line', $formula['avant']);
        $this->assertSelectorTextContains('.eq-line', $formula['milieu']);

        $user = $this->createUser();
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $client->loginUser($user);
        $crawler = $client->request('GET', '/plan-de-vie/assistant?step=1&single=1');
        $this->assertResponseIsSuccessful();
        $box = $crawler->filter('[data-purpose-equation]');
        $this->assertSame($formula['avant'], $box->attr('data-eq-avant'));
        $this->assertSame($formula['milieu'], $box->attr('data-eq-milieu'));
        $this->assertStringContainsString($formula['avant'], $crawler->filter('.wiz-equation__formula')->text());
    }
}
