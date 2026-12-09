<?php

namespace App\Livres\Service;

use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Couple\Service\CoupleService;
use App\Livres\Entity\Book;
use App\Social\Entity\AccountabilityCommitment;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Ajouter à ma bibliothèque » (10/12/2026) : un livre vu chez son conjoint (Notre bibliothèque, Salon) ou chez la
 * personne que l'on accompagne comme Partenaire de Redevabilité peut être copié dans sa propre bibliothèque.
 * Seules les informations du livre sont copiées (titre, auteur, ISBN, éditeur, année, pages, couverture, présentation
 * de l'éditeur) : jamais l'avancement, les notes, la note sur 5 ni la fiche de fin de lecture.
 */
final class BookCopier
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CoupleService $couples,
        private readonly CoupleLibrary $coupleLibrary,
        private readonly Library $library,
        private readonly Entitlements $entitlements,
    ) {
    }

    /** Ce livre d'une autre personne est-il visible par $viewer, qui a lui-même « Mes livres » ? */
    public function canCopy(User $viewer, Book $book): bool
    {
        $owner = $book->getUser();
        if (null === $owner || $owner === $viewer || !$this->entitlements->can($viewer, 'livres')) {
            return false;
        }
        $couple = $this->couples->coupleOf($viewer);
        if (null !== $couple && $this->couples->canUse($couple) && $this->coupleLibrary->canSee($couple, $viewer, $book)) {
            return true;
        }

        return null !== $this->em->getRepository(AccountabilityCommitment::class)->findOneBy([
            'owner' => $owner, 'partnerUser' => $viewer, 'targetType' => AccountabilityCommitment::TARGET_BOOK,
            'targetId' => $book->getId(), 'status' => [AccountabilityCommitment::STATUS_ACTIVE, AccountabilityCommitment::STATUS_PAUSED],
        ]);
    }

    /** Le même livre est-il déjà dans la bibliothèque de $viewer ? */
    public function alreadyHas(User $viewer, Book $book): ?Book
    {
        return $this->library->duplicateOf($viewer, ['title' => $book->getTitle(), 'author' => $book->getAuthor(), 'isbn' => $book->getIsbn()]);
    }

    /** Copie le livre « À lire » (ou rend celui que la personne a déjà). */
    public function copy(User $viewer, Book $book): Book
    {
        if (!$this->canCopy($viewer, $book)) {
            throw new \DomainException('Livre introuvable.');
        }
        if (null !== ($existing = $this->alreadyHas($viewer, $book))) {
            return $existing;
        }
        $copy = $this->library->create($viewer, [
            'title' => $book->getTitle(), 'author' => $book->getAuthor(), 'isbn' => $book->getIsbn(),
            'publisher' => $book->getPublisher(), 'year' => $book->getYear(), 'pageCount' => $book->getPageCount(),
            'description' => $book->getDescription(), 'status' => 'TO_READ',
        ]);
        if (null === $copy->getCover() && null !== $book->getCover()) {
            $copy->setCover($book->getCover());
        }
        $this->em->flush();

        return $copy;
    }
}
