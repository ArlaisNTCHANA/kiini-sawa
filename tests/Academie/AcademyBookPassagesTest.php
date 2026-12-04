<?php

namespace App\Tests\Academie;

use App\Academie\Command\ImportCourseCommand;
use App\Academie\Service\LessonBlocks;
use App\Academie\Service\LessonRenderer;
use App\Compte\Repository\UserRepository;
use App\Methode\Service\BookExcerpts;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Le livre, source unique, étape 2 (04/12/2026) : les leçons des parcours de plan citent les passages du livre par
 * `[[livre:cle]]` au lieu de les recopier ; les membres lisent le texte du livre, le studio le montre en aperçu.
 */
class AcademyBookPassagesTest extends WebTestCase
{
    use AcademyFixturesTrait;

    private function book(): BookExcerpts
    {
        return new BookExcerpts(\dirname(__DIR__, 2).'/content/livre');
    }

    public function testEveryPassageCitedByTheCoursesExistsInTheBook(): void
    {
        $excerpts = json_decode((string) file_get_contents(\dirname(__DIR__, 2).'/content/livre/'.BookExcerpts::FILE), true);
        $used = [];
        foreach (glob(\dirname(__DIR__, 2).'/content/academie/*.yaml') as $file) {
            foreach (BookExcerpts::keysIn((string) file_get_contents($file)) as $key) {
                $used[$key] = basename($file);
            }
        }
        $this->assertGreaterThanOrEqual(38, \count($used), 'les passages recopiés des 6 parcours de plan');
        $this->assertSame([], BookExcerpts::problems($excerpts, $used));
        // Une synchronisation qui perdrait un passage cité s'arrête
        unset($excerpts['c04-prends-un-couteau-pour-quoi']);
        $this->assertNotEmpty(BookExcerpts::problems($excerpts, $used));
    }

    public function testMembersReadTheBooksText(): void
    {
        $book = $this->book();
        $lesson = "Introduction.\n\n[[livre:c04-prends-un-couteau-pour-quoi]]\n\nSuite.";
        $expanded = $book->expand($lesson);
        $this->assertStringContainsString("Introduction.\n\nPrends un couteau. Pour quoi est-il fait ? Pour couper.", $expanded);
        $this->assertStringEndsWith("\n\nSuite.", $expanded);
        $this->assertStringNotContainsString('[[livre:', $expanded);
        // Passage disparu du livre : rien d'affiché, jamais le code
        $this->assertSame("A\n\n\n\nB", $book->expand("A\n\n[[livre:passage-inconnu]]\n\nB"));
        // Le code n'agit que seul sur sa ligne
        $this->assertSame('Voir [[livre:c04-prends-un-couteau-pour-quoi]] ici', $book->expand('Voir [[livre:c04-prends-un-couteau-pour-quoi]] ici'));

        static::bootKernel();
        $html = static::getContainer()->get(LessonRenderer::class)->toHtml($lesson);
        $this->assertStringContainsString('Prends un couteau.', $html);
        $this->assertStringContainsString('<strong>chaque fois qu\'il rencontre une matière</strong>', $html);
    }

    /** Les parcours, une fois les passages développés, disent exactement ce que dit le livre aujourd'hui. */
    public function testCoursesStayReadableAndComplete(): void
    {
        $book = $this->book();
        $course = ImportCourseCommand::build(Yaml::parseFile(\dirname(__DIR__, 2).'/content/academie/parcours-plan-de-vie.yaml'));
        $first = $course->getLessons()[0];
        $this->assertStringContainsString('[[livre:c04-prends-un-couteau-pour-quoi]]', $first->getContentMarkdown());
        $this->assertStringContainsString('[[livre:equation-du-but]]', $first->getContentMarkdown());
        $text = $book->expand($first->getContentMarkdown());
        $this->assertStringContainsString('Prends un couteau.', $text);
        $this->assertStringContainsString($book->markdown('equation-du-but'), $text);
    }

    public function testTheStudioShowsThePassageAndKeepsTheReference(): void
    {
        $md = "Texte.\n\n[[livre:c04-prends-un-couteau-pour-quoi]]";
        $blocks = LessonBlocks::fromMarkdown($md);
        $this->assertSame(['paragraphe', 'livre'], array_column($blocks, 'type'));
        $this->assertSame($md, LessonBlocks::toMarkdown(LessonBlocks::sanitize($blocks)));
        $this->assertSame([], LessonBlocks::sanitize([['type' => 'livre', 'code' => '../x']]));

        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneByEmail('admin@kiinisawa.com'));
        $course = $this->makeCourse(published: false);
        $crawler = $client->request('GET', '/admin/academie/lecon/'.$course->getLessons()[0]->getId());
        $this->assertResponseIsSuccessful();
        $token = (string) $crawler->filter('form input[name="_csrf_token"]')->first()->attr('value');

        $client->request('POST', '/admin/academie/blocs', ['_csrf_token' => $token, 'content' => $md]);
        $block = json_decode((string) $client->getResponse()->getContent(), true)['blocks'][1];
        $this->assertSame('livre', $block['type']);
        $this->assertStringStartsWith('Chapitre 4', $block['chapitre']);
        $this->assertStringContainsString('Prends un couteau.', $block['apercu']);
        $this->assertStringStartsWith('Prends un couteau.', $block['markdown']);

        // Aperçu de la leçon : le passage du livre est développé
        $client->request('POST', '/admin/academie/apercu-texte', ['_csrf_token' => $token, 'content' => $md]);
        $this->assertStringContainsString('Prends un couteau.', (string) $client->getResponse()->getContent());
    }
}
