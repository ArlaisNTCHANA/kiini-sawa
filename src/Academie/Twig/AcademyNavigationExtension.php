<?php

namespace App\Academie\Twig;

use App\Academie\Entity\Course;
use App\Academie\Entity\CourseEnrollment;
use App\Academie\Entity\Lesson;
use App\Academie\Service\AcademyNavigation;
use App\Compte\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** Cadre de l'Académie : pièces, avancée, sommaire d'un parcours, état du rythme (voir `AcademyNavigation`). */
final class AcademyNavigationExtension extends AbstractExtension
{
    public function __construct(private readonly AcademyNavigation $navigation, private readonly Security $security)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('academie_pieces', fn () => $this->navigation->rooms($this->user())),
            new TwigFunction('academie_avancee', fn () => $this->navigation->overview($this->user())),
            new TwigFunction('academie_sommaire', fn (Course $c, ?CourseEnrollment $e = null, ?Lesson $l = null) => $this->navigation->outline($this->user(), $c, $e, $l)),
            new TwigFunction('academie_rythme', fn (?CourseEnrollment $e) => $this->navigation->paceState($e)),
        ];
    }

    private function user(): User
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);

        return $user;
    }
}
