<?php

namespace App\Livres\Service;

use App\Compte\Entity\User;
use App\PlanDIntendance\Entity\StewardshipItem;
use App\PlanDeVie\Service\PlanCatalog;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les objectifs de chacun des six plans d'une personne, pour y rattacher une action tirée d'un livre.
 * Valeur d'un objectif : « PRÉFIXE:id », mêmes préfixes que les Rituels (GOAL, GROWTH, SKILL, HYGIENE, LEGACY),
 * plus STEWARD pour un élément du Plan d'Intendance.
 */
final class PlanGoals
{
    /** Plan => [préfixe, classe de l'objectif]. */
    public const PREFIXES = [
        'VIE' => ['GOAL', \App\PlanDeVie\Entity\LifeGoal::class],
        'CROISSANCE' => ['GROWTH', \App\PlanDeCroissance\Entity\GrowthGoal::class],
        'DEVELOPPEMENT' => ['SKILL', \App\PlanDeDeveloppement\Entity\SkillGoal::class],
        'HYGIENE' => ['HYGIENE', \App\PlanDHygiene\Entity\HygieneDomain::class],
        'INTENDANCE' => ['STEWARD', StewardshipItem::class],
        'TRANSMISSION' => ['LEGACY', \App\PlanDeTransmission\Entity\LegacyGoal::class],
    ];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Objectifs de la personne, plan par plan (les six plans toujours présents, liste vide possible).
     *
     * @return array<string, array{label: string, options: list<array{value: string, label: string}>}>
     */
    public function groups(User $user): array
    {
        $items = [
            'VIE' => [$user->getPlanDeVie()?->getLifeGoals() ?? [], static fn ($g) => $g->getTitle()],
            'CROISSANCE' => [$user->getPlanDeCroissance()?->getGrowthGoals() ?? [], static fn ($g) => $g->getTitle()],
            'DEVELOPPEMENT' => [$user->getPlanDeDeveloppementPersonnel()?->getSkillGoals() ?? [], static fn ($g) => $g->getTitle()],
            'HYGIENE' => [$user->getPlanDHygiene()?->getHygieneDomains() ?? [], static fn ($d) => $d->getName()],
            'INTENDANCE' => [$this->em->getRepository(StewardshipItem::class)->findBy(['user' => $user], ['position' => 'ASC']), static fn ($i) => $i->getLabel()],
            'TRANSMISSION' => [$user->getPlanDeTransmission()?->getLegacyGoals() ?? [], static fn ($g) => $g->getTitle()],
        ];
        $groups = [];
        foreach (PlanCatalog::PLANS as $key => $plan) {
            $options = [];
            [$list, $title] = $items[$key];
            foreach ($list as $item) {
                $label = trim((string) $title($item));
                if ('' !== $label) {
                    $options[] = ['value' => self::PREFIXES[$key][0].':'.$item->getId(), 'label' => $label];
                }
            }
            $groups[$key] = ['label' => $plan['label'], 'options' => $options];
        }

        return $groups;
    }

    /**
     * Objectif choisi, seulement s'il appartient au plan indiqué et à la personne.
     *
     * @return array{value: string, label: string, entity: object}|null
     */
    public function resolve(User $user, string $plan, ?string $link): ?array
    {
        if (null === $link || '' === $link || !isset(self::PREFIXES[$plan])) {
            return null;
        }
        foreach ($this->groups($user)[$plan]['options'] as $option) {
            if ($option['value'] === $link) {
                $entity = $this->em->find(self::PREFIXES[$plan][1], (int) explode(':', $link)[1]);

                return null === $entity ? null : $option + ['entity' => $entity];
            }
        }

        return null;
    }
}
