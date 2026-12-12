<?php

namespace App\Tests\Academie;

use App\Academie\Command\ImportCourseCommand;
use App\Academie\Entity\Course;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Yaml\Yaml;

/**
 * 27/11/2026 : « Mon Plan de Vie » était déjà publié, l'import refusait (à raison) de le remplacer. La commande
 * app:academie:remplacer-phrase corrige titres, présentation et consignes d'un parcours publié, sans toucher au texte
 * des leçons ni aux adresses des séances, et n'enregistre rien sans --enregistrer.
 */
class AcademyReplacePhraseTest extends KernelTestCase
{
    private function em(): \Doctrine\ORM\EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    private function runPhrase(array $args): CommandTester
    {
        $tester = new CommandTester((new Application(static::bootKernel()))->find('app:academie:remplacer-phrase'));
        $tester->execute($args);

        return $tester;
    }

    public function testPublishedCourseWordingIsFixedWithoutTouchingLessonTextOrAddresses(): void
    {
        self::bootKernel();
        $data = Yaml::parseFile(__DIR__.'/../../content/academie/parcours-plan-de-vie.yaml');
        // La consigne s'adresse au membre : « pour votre vie » (12/12/2026)
        $this->assertStringStartsWith('Écrivez le But de Dieu pour votre vie', $data['modules'][0]['lessons'][0]['practice']['prompt']);
        $slug = 'remplacer-phrase-'.uniqid();
        $data['slug'] = $slug;
        // L'état publié en production : l'ancienne formulation
        $data['description'] = str_replace('le But de Dieu pour ma vie', 'votre But de Dieu', $data['description']);
        $data['modules'][0]['lessons'][0]['title'] = 'Votre But de Dieu';
        $data['modules'][0]['lessons'][0]['practice']['prompt'] = str_replace('le But de Dieu pour votre vie', 'votre But de Dieu', $data['modules'][0]['lessons'][0]['practice']['prompt']);
        $course = ImportCourseCommand::build($data)->publish();
        $this->em()->persist($course);
        $this->em()->flush();
        $lesson = $course->getLessons()[0];
        $lessonSlug = $lesson->getSlug();
        $content = $lesson->getContentMarkdown();
        $id = $course->getId();
        $this->em()->clear();

        // Aperçu : rien n'est enregistré
        $tester = $this->runPhrase(['parcours' => $slug, 'ancien' => 'Votre But de Dieu', 'nouveau' => 'Le But de Dieu pour ma vie']);
        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('rien n\'est enregistré', $tester->getDisplay());
        $this->em()->clear();
        $this->assertSame('Votre But de Dieu', $this->em()->find(Course::class, $id)->getLessons()[0]->getTitle());

        $this->runPhrase(['parcours' => $slug, 'ancien' => 'Votre But de Dieu', 'nouveau' => 'Le But de Dieu pour ma vie', '--enregistrer' => true]);
        $this->runPhrase(['parcours' => $slug, 'ancien' => 'votre But de Dieu', 'nouveau' => 'le But de Dieu pour ma vie', '--enregistrer' => true]);

        $this->em()->clear();
        $course = $this->em()->find(Course::class, $id);
        $lesson = $course->getLessons()[0];
        $this->assertSame('Le But de Dieu pour ma vie', $lesson->getTitle());
        $this->assertStringContainsString('Vous voyez toujours où vous en êtes : le But de Dieu pour ma vie,', (string) $course->getDescription());
        $this->assertStringStartsWith('Écrivez le But de Dieu pour ma vie avec la formule de la méthode KIINI', (string) $lesson->getPracticePrompt());
        $this->assertSame($lessonSlug, $lesson->getSlug(), 'L\'adresse de la séance ne change pas');
        $this->assertSame($content, $lesson->getContentMarkdown(), 'Le texte de la leçon n\'est pas touché');
        $this->assertTrue($course->isPublished());

        $this->em()->remove($course);
        $this->em()->flush();
    }

    /** Règle « la Bible et le livre KIINI » (27/11/2026) : une liste de remplacements, tous les parcours, texte des leçons compris. */
    public function testListOfRewritesReachesLessonTextOnlyWithTheOption(): void
    {
        self::bootKernel();
        $data = Yaml::parseFile(__DIR__.'/../../content/academie/parcours-plan-de-vie.yaml');
        $slug = 'reformulations-'.uniqid();
        $data['slug'] = $slug;
        $data['modules'][0]['lessons'][0]['content'] = "Voici ce qu'en dit le livre KIINI, au chapitre 4.\n\nSi rien de clair ne vient, le livre le dit aussi : patience.";
        $course = ImportCourseCommand::build($data)->publish();
        $this->em()->persist($course);
        $this->em()->flush();
        $id = $course->getId();
        $this->em()->clear();
        $file = __DIR__.'/../../content/academie/reformulations-livre.yaml';

        $this->runPhrase(['parcours' => 'tous', '--fichier' => $file, '--enregistrer' => true]);
        $this->em()->clear();
        $this->assertStringContainsString("ce qu'en dit le livre KIINI", $this->em()->find(Course::class, $id)->getLessons()[0]->getContentMarkdown(), 'Sans --lecons, le texte des leçons ne change pas');

        $tester = $this->runPhrase(['parcours' => 'tous', '--fichier' => $file, '--lecons' => true, '--enregistrer' => true]);
        $this->assertSame(0, $tester->getStatusCode());
        $this->em()->clear();
        $text = $this->em()->find(Course::class, $id)->getLessons()[0]->getContentMarkdown();
        $this->assertStringContainsString('Voici ce que propose le livre KIINI, au chapitre 4.', $text);
        $this->assertStringContainsString('le livre KIINI le rappelle', $text);

        $this->em()->remove($this->em()->find(Course::class, $id));
        $this->em()->flush();
    }

    public function testUnknownCourseIsRefused(): void
    {
        $this->assertSame(1, $this->runPhrase(['parcours' => 'inconnu-'.uniqid(), 'ancien' => 'a', 'nouveau' => 'b'])->getStatusCode());
    }

    /**
     * Relecture du 29/11/2026 : deux parcours retouchés dans le studio refusent --textes. La liste de corrections
     * ramène leurs leçons exactement au texte relu du fichier, sans rien toucher d'autre.
     */
    public function testProofreadingListBringsStudioEditedCoursesToTheReviewedText(): void
    {
        self::bootKernel();
        $file = __DIR__.'/../../content/academie/corrections/relecture-2026-11-29.yaml';
        $pairs = Yaml::parseFile($file)['pairs'];
        foreach (['de-la-productivite-a-la-fecondite', 'parcours-plan-de-transmission'] as $name) {
            $data = Yaml::parseFile(__DIR__.'/../../content/academie/'.$name.'.yaml');
            $reviewed = ImportCourseCommand::build($data);
            // Le texte en ligne avant la relecture : les corrections à l'envers
            $old = $data;
            array_walk_recursive($old, function (&$v) use ($pairs) {
                if (\is_string($v)) {
                    foreach ($pairs as [$before, $after]) {
                        $v = str_replace($after, $before, $v);
                    }
                }
            });
            $slug = 'relecture-'.uniqid();
            $old['slug'] = $slug;
            $course = ImportCourseCommand::build($old)->publish();
            $this->em()->persist($course);
            $this->em()->flush();
            $id = $course->getId();
            $this->em()->clear();

            $tester = $this->runPhrase(['parcours' => $slug, '--fichier' => $file, '--lecons' => true, '--enregistrer' => true]);
            $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
            $this->assertStringContainsString('changement(s) enregistré(s)', $tester->getDisplay());

            $this->em()->clear();
            $course = $this->em()->find(Course::class, $id);
            $expected = array_map(fn ($l) => $l->getContentMarkdown(), iterator_to_array($reviewed->getLessons()));
            $this->assertSame(array_values($expected), array_map(fn ($l) => $l->getContentMarkdown(), array_values(iterator_to_array($course->getLessons()))), $name);
            $this->em()->remove($course);
            $this->em()->flush();
        }
    }
}
