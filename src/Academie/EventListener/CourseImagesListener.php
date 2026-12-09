<?php

namespace App\Academie\EventListener;

use App\Academie\Entity\Course;
use App\Academie\Service\AcademyImages;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;

/**
 * Les images d'un parcours suivent le parcours (09/12/2026).
 *
 * - Parcours supprimé, par n'importe quel chemin : ses images sont effacées après l'enregistrement (avant, seul le
 *   bouton du studio le faisait, et des dossiers orphelins restaient).
 * - Nouveau parcours : son dossier part vide. Si la base a été recréée (numéros repris à 1), un ancien dossier du même
 *   numéro ne lui donne pas des images qui ne sont pas les siennes. Sans risque : les images d'un parcours ne
 *   s'enregistrent qu'une fois le parcours enregistré (il faut son numéro).
 */
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::preRemove)]
#[AsDoctrineListener(event: Events::postFlush)]
final class CourseImagesListener
{
    /** @var list<int> numéros des parcours supprimés pendant l'enregistrement en cours */
    private array $removed = [];

    public function __construct(private readonly AcademyImages $images)
    {
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $course = $args->getObject();
        if ($course instanceof Course && null !== $course->getId()) {
            $this->images->deleteAll((int) $course->getId());
        }
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        $course = $args->getObject();
        // Doctrine efface le numéro après la suppression : on le note avant.
        if ($course instanceof Course && null !== $course->getId()) {
            $this->removed[] = (int) $course->getId();
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        $removed = $this->removed;
        $this->removed = [];
        foreach ($removed as $id) {
            $this->images->deleteAll($id);
        }
    }
}
