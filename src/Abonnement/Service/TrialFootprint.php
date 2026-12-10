<?php

namespace App\Abonnement\Service;

use App\Bilan\Entity\WeeklyReview;
use App\Compte\Entity\User;
use App\Journal\Entity\ReflectionNote;
use App\Livres\Entity\Book;
use App\Personnalite\Entity\Assessment;
use App\PlanDIntendance\Entity\StewardshipItem;
use App\Rituels\Entity\HabitLog;
use App\Social\Entity\AccountabilityCommitment;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Ce que vous avez déjà bâti » (10/12/2026) : avant et après la fin de l'essai PRO, rappeler au membre ce qu'il a
 * déjà construit, pour qu'il choisisse de continuer un élan plutôt que de payer une promesse.
 * Seulement des **compteurs** (jamais le texte de ses plans, de son journal ou ses résultats), comme MemberFile.
 */
final class TrialFootprint
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Les éléments non nuls, dans l'ordre d'affichage.
     *
     * @return list<array{key: string, n: int, label: string}>
     */
    public function items(User $user): array
    {
        $count = fn (string $class, string $field = 'user') => (int) $this->em->getRepository($class)->count([$field => $user]);
        $ticks = (int) $this->em->createQueryBuilder()->select('COUNT(l.id)')->from(HabitLog::class, 'l')
            ->join('l.habit', 'h')->where('h.user = :u')->andWhere('l.status = true')->setParameter('u', $user)
            ->getQuery()->getSingleScalarResult();
        $plans = \count(array_filter([
            null !== $user->getPlanDeVie(),
            null !== $user->getPlanDeCroissance(),
            null !== $user->getPlanDeDeveloppementPersonnel(),
            null !== $user->getPlanDHygiene(),
            $count(StewardshipItem::class) > 0,
            null !== $user->getPlanDeTransmission(),
        ]));
        $tests = (int) $this->em->createQueryBuilder()->select('COUNT(DISTINCT a.instrument)')->from(Assessment::class, 'a')
            ->where('a.user = :u')->setParameter('u', $user)->getQuery()->getSingleScalarResult();

        $all = [
            'plans' => [$plans, 'plan commencé sur 6', 'plans commencés sur 6'],
            'rituels' => [$ticks, 'rituel tenu', 'rituels tenus'],
            'notes' => [$count(ReflectionNote::class), 'note dans votre journal', 'notes dans votre journal'],
            'revues' => [$count(WeeklyReview::class), 'revue de la semaine', 'revues de la semaine'],
            'tests' => [$tests, 'test de personnalité passé', 'tests de personnalité passés'],
            'livres' => [$count(Book::class), 'livre dans votre bibliothèque', 'livres dans votre bibliothèque'],
            'partenaires' => [$count(AccountabilityCommitment::class, 'owner'), 'Partenaire de Redevabilité', 'Partenaires de Redevabilité'],
        ];
        $out = [];
        foreach ($all as $key => [$n, $one, $many]) {
            if ($n > 0) {
                $out[] = ['key' => $key, 'n' => $n, 'label' => 1 === $n ? $one : $many];
            }
        }

        return $out;
    }

    /** Une phrase pour les e-mails, ou null s'il n'y a encore rien : « Pendant votre essai, vous avez déjà : 3 plans… ». */
    public function sentence(User $user): ?string
    {
        $parts = array_map(fn (array $i) => $i['n'].' '.$i['label'], $this->items($user));
        if ([] === $parts) {
            return null;
        }
        $last = array_pop($parts);

        return 'Vous avez déjà bâti : '.([] === $parts ? $last : implode(', ', $parts).' et '.$last).'.';
    }
}
