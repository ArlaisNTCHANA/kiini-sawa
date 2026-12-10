<?php

namespace App\Livres\Service;

use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Livres\Entity\Book;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Mes lectures » montrées à quelqu'un d'autre (10/12/2026) : à un Partenaire de Redevabilité (lot D) ou à
 * l'accompagnateur de l'organisation (lot E1). Livres en cours (les plus récemment avancés d'abord) et les 5 derniers
 * lus, avec titre, auteur, couverture et avancement. Jamais les livres « À lire », les notes, citations ni fiches de
 * fin de lecture. Rien si la personne n'a pas (ou plus) « Mes livres ».
 */
final class SharedReadings
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Entitlements $entitlements)
    {
    }

    /** @return array{reading: list<Book>, read: list<Book>}|null */
    public function of(User $owner): ?array
    {
        if (!$this->entitlements->can($owner, 'livres')) {
            return null;
        }
        $repo = $this->em->getRepository(Book::class);

        return [
            'reading' => $repo->findBy(['user' => $owner, 'status' => 'READING'], ['progressAt' => 'DESC', 'startedAt' => 'DESC'], 8),
            'read' => $repo->findBy(['user' => $owner, 'status' => 'READ'], ['finishedAt' => 'DESC'], 5),
        ];
    }
}
