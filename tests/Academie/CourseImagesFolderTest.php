<?php

namespace App\Tests\Academie;

use App\Academie\Entity\Course;
use App\Academie\Service\AcademyImages;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Les images d'un parcours suivent le parcours (09/12/2026). Cause des échecs au hasard de SousPressionCourseTest et
 * AcademyImportTest : la base de test recréée reprenait des numéros de parcours dont le dossier d'images existait encore.
 */
class CourseImagesFolderTest extends KernelTestCase
{
    private function images(): AcademyImages
    {
        return static::getContainer()->get(AcademyImages::class);
    }

    private function em(): \Doctrine\ORM\EntityManagerInterface
    {
        return static::getContainer()->get('doctrine')->getManager();
    }

    private function png(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ci').'.png';
        imagepng(imagecreatetruecolor(30, 20), $path);

        return new UploadedFile($path, 'image.png', 'image/png', null, true);
    }

    private function course(): Course
    {
        return (new Course())->setSlug('dossier-images-'.uniqid())->setTitle('Essai');
    }

    public function testTestsUseTheirOwnFolder(): void
    {
        self::bootKernel();
        $this->assertStringEndsWith('/var/test/academie-images', static::getContainer()->getParameter('app.academie_images_dir'));
    }

    public function testANewCourseNeverInheritsLeftoverImages(): void
    {
        self::bootKernel();
        try {
            // MySQL 8 garde ce chiffre en cache ; MariaDB (production) n'a pas ce réglage et donne la valeur à jour.
            $this->em()->getConnection()->executeStatement('SET SESSION information_schema_stats_expiry = 0');
        } catch (\Throwable) {
        }
        $next = (int) $this->em()->getConnection()->fetchOne(
            "SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'academy_course'"
        );
        // Dossier laissé par un ancien parcours qui portait le même numéro
        $this->images()->deleteAll($next);
        $this->images()->store($next, $this->png());
        $this->assertCount(1, $this->images()->list($next));

        $course = $this->course();
        $this->em()->persist($course);
        $this->em()->flush();
        $this->assertSame($next, $course->getId());
        $this->assertSame([], $this->images()->list($next));

        $this->em()->remove($course);
        $this->em()->flush();
    }

    public function testDeletingACourseDeletesItsImages(): void
    {
        self::bootKernel();
        $course = $this->course();
        $this->em()->persist($course);
        $this->em()->flush();
        $id = (int) $course->getId();
        $this->images()->store($id, $this->png());
        $this->assertCount(1, $this->images()->list($id));

        $this->em()->remove($course);
        $this->em()->flush();
        $this->assertSame([], $this->images()->list($id));
    }
}
