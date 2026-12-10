<?php

namespace App\Couple\Service;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleTopic;
use Doctrine\ORM\EntityManagerInterface;

/** Liste « À aborder » du Salon (RFC-003, lot R2). */
final class CoupleTopicService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array{open: list<CoupleTopic>, done: list<CoupleTopic>} les sujets ouverts, puis les 10 derniers abordés */
    public function list(Couple $couple): array
    {
        $repo = $this->em->getRepository(CoupleTopic::class);
        $open = $repo->findBy(['couple' => $couple, 'doneAt' => null], ['createdAt' => 'ASC', 'id' => 'ASC']);
        $done = $this->em->createQueryBuilder()->select('t')->from(CoupleTopic::class, 't')
            ->where('t.couple = :c AND t.doneAt IS NOT NULL')->setParameter('c', $couple)
            ->orderBy('t.doneAt', 'DESC')->setMaxResults(10)->getQuery()->getResult();

        return ['open' => $open, 'done' => $done];
    }

    /**
     * @return bool false si le sujet est déjà dans la liste (pas de doublon)
     *
     * @throws \InvalidArgumentException sujet vide ou liste pleine
     */
    public function add(Couple $couple, User $by, string $text, ?string $source = null): bool
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ('' === $text) {
            throw new \InvalidArgumentException('Écrivez le sujet à aborder.');
        }
        $text = mb_substr($text, 0, CoupleTopic::MAX_LENGTH);
        $open = $this->list($couple)['open'];
        foreach ($open as $t) {
            if (mb_strtolower($t->getText()) === mb_strtolower($text)) {
                return false;
            }
        }
        if (\count($open) >= CoupleTopic::MAX_OPEN) {
            throw new \InvalidArgumentException('Votre liste compte déjà '.CoupleTopic::MAX_OPEN.' sujets : parlez de quelques-uns avant d\'en ajouter.');
        }
        $this->em->persist(new CoupleTopic($couple, $by, $text, $source));
        $this->em->flush();

        return true;
    }

    public function find(Couple $couple, int $id): ?CoupleTopic
    {
        return $this->em->getRepository(CoupleTopic::class)->findOneBy(['id' => $id, 'couple' => $couple]);
    }

    public function toggle(CoupleTopic $topic): void
    {
        $topic->toggleDone();
        $this->em->flush();
    }

    public function remove(CoupleTopic $topic): void
    {
        $this->em->remove($topic);
        $this->em->flush();
    }
}
