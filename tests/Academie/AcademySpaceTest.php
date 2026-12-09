<?php

namespace App\Tests\Academie;

use App\Academie\Entity\Course;
use App\Academie\Entity\CourseEnrollment;
use App\Academie\Service\AcademyNavigation;
use App\Compte\Entity\User;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * L'Académie, un espace à part (09/12/2026, « A à E OK ») : cadre et pièces, Mes parcours, mode leçon (sommaire du
 * parcours dans la colonne), indications vivantes (reprendre, rythme).
 */
final class AcademySpaceTest extends WebTestCase
{
    use AccountTestTrait;
    use AcademyFixturesTrait;

    private const THREE = [['Première leçon', null, null], ['Deuxième leçon', null, null], ['Troisième leçon', null, null]];

    public function testFrameRoomsAndMyCourses(): void
    {
        $client = static::createClient();
        $course = $this->makeCourse('VIE', lessons: self::THREE);
        $client->loginUser($this->createUser());

        // Rien de commencé : Mes parcours invite à commencer
        $client->request('GET', '/academie/mes-parcours');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#ks-top-nav.sp-side');
        $rooms = $client->getCrawler()->filter('#ks-top-nav .sp-rooms')->text();
        foreach (['Mes parcours', 'Tous les parcours', 'Par où commencer'] as $room) {
            $this->assertStringContainsString($room, $rooms);
        }
        $this->assertSelectorTextContains('main', 'pas encore commencé');
        $this->assertSelectorExists('main h1.ks-header__title');

        // Une leçon faite : « Reprendre » mène à la suivante
        $client->request('GET', '/academie/'.$course->getSlug().'/lecon-1');
        $client->request('POST', '/academie/'.$course->getSlug().'/lecon-1/terminer', ['mode' => 'skip', '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $crawler = $client->request('GET', '/academie/mes-parcours');
        $this->assertSelectorTextContains('.academie-resume', 'Deuxième leçon');
        $this->assertSame('/academie/'.$course->getSlug().'/lecon-2', $crawler->filter('.academie-resume a.ks-btn--primary')->attr('href'));
        $this->assertStringContainsString('1 parcours en cours', $crawler->filter('#ks-top-nav')->text());
        $this->assertStringContainsString('1 séance faite', $crawler->filter('#ks-top-nav')->text());

        // Le catalogue n'affiche plus les parcours en cours : un rappel mène à Mes parcours
        $crawler = $client->request('GET', '/academie');
        $this->assertSame('/academie/mes-parcours', $crawler->filter('[data-academie-continue]')->attr('href'));
        $this->assertStringContainsString($course->getTitle(), $crawler->filter('[data-academie-continue]')->text());
    }

    public function testLessonModeShowsTheCourseOutline(): void
    {
        $client = static::createClient();
        $course = $this->makeCourse('VIE', lessons: self::THREE);
        $client->loginUser($this->createUser());
        $client->request('GET', '/academie/'.$course->getSlug().'/lecon-1');
        $client->request('POST', '/academie/'.$course->getSlug().'/lecon-1/terminer', ['mode' => 'skip', '_csrf_token' => FixedCsrfTokenManager::VALUE]);

        $crawler = $client->request('GET', '/academie/'.$course->getSlug().'/lecon-3');
        $this->assertResponseIsSuccessful();
        $side = $crawler->filter('#ks-top-nav.sp-side');
        $this->assertStringContainsString($course->getTitle(), $side->text());
        $this->assertCount(0, $side->filter('.sp-rooms'), 'Dans un parcours, la colonne est le sommaire');
        $this->assertStringContainsString('Première leçon', $side->filter('.sp-step.is-done')->text());
        $this->assertStringContainsString('Deuxième leçon', $side->filter('.sp-step.is-next')->text());
        $this->assertStringContainsString('Troisième leçon', $side->filter('.sp-step.is-here[aria-current=step]')->text());
        $this->assertStringContainsString('1 sur 3 leçons faites', $side->filter('.sp-progress')->text());
        // Téléphone : précédente, sommaire
        $this->assertCount(1, $crawler->filter('#ks-bottom-nav a[href="/academie/'.$course->getSlug().'/lecon-2"]'));
        $this->assertCount(1, $crawler->filter('#ks-bottom-nav a[href="/academie/'.$course->getSlug().'"]'));

        // La page du parcours aussi ; un parcours PRO fermé montre ses leçons sous cadenas, sans lien
        $client->request('GET', '/academie/'.$course->getSlug());
        $this->assertSelectorExists('#ks-top-nav .sp-outline');
        $pro = $this->makeCourse('CROISSANCE', free: false, lessons: self::THREE);
        $crawler = $client->request('GET', '/academie/'.$pro->getSlug());
        $this->assertCount(3, $crawler->filter('#ks-top-nav span.sp-step.is-locked'));
    }

    public function testPaceHints(): void
    {
        $course = $this->makeCourse('VIE', lessons: self::THREE);
        $nav = static::getContainer()->get(AcademyNavigation::class);
        $e = new CourseEnrollment(new User(), $course);
        $monday = new \DateTimeImmutable('2026-12-07');

        $e->setPace(CourseEnrollment::PACE_FREE);
        $this->assertNull($nav->paceState($e, $monday)['hint']);

        $e->setPace(CourseEnrollment::PACE_DAILY);
        $this->assertTrue($nav->paceState($e, $monday)['due']);
        $this->assertSame('Séance du jour disponible', $nav->paceState($e, $monday)['hint']['text']);

        $e->setPace(CourseEnrollment::PACE_THREE_PER_WEEK);
        // Lundi, mercredi, vendredi : mardi, la prochaine est demain ; samedi, c'est lundi
        $this->assertSame('Prochaine séance demain', $nav->paceState($e, $monday->modify('+1 day'))['hint']['text']);
        $state = $nav->paceState($e, $monday->modify('+5 days'));
        $this->assertFalse($state['due']);
        $this->assertSame(['jour' => 'lundi'], $state['hint']['vars']);
    }
}
