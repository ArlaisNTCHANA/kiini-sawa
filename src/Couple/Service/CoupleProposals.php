<?php

namespace App\Couple\Service;

use App\Compte\Entity\User;
use App\Contenu\Service\SiteTexts;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleProposal;
use App\Livres\Entity\Book;
use App\Livres\Service\CoupleLibrary;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Propositions entre conjoints (10/12/2026) : un parcours de L'Autel, un défi ou un livre « à lire ensemble » ne
 * démarre qu'une fois accepté par l'autre. Le parcours ou le défi en cours continue tant que rien n'est accepté.
 */
final class CoupleProposals
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CoupleSanctuaryService $sanctuary,
        private readonly CoupleSanctuaryTexts $texts,
        private readonly CoupleLibrary $library,
        private readonly Notifier $notifier,
        private readonly SiteTexts $siteTexts,
    ) {
    }

    /** @return list<CoupleProposal> propositions en attente, les plus anciennes d'abord */
    public function pending(Couple $couple): array
    {
        return $this->em->getRepository(CoupleProposal::class)->findBy(
            ['couple' => $couple, 'status' => CoupleProposal::PENDING],
            ['createdAt' => 'ASC', 'id' => 'ASC']
        );
    }

    /** @return array<string, CoupleProposal> propositions en attente de ce genre, par code */
    public function pendingByCode(Couple $couple, string $kind): array
    {
        $out = [];
        foreach ($this->pending($couple) as $p) {
            if ($p->getKind() === $kind) {
                $out[$p->getCode()] = $p;
            }
        }

        return $out;
    }

    /**
     * Pour l'application mobile.
     *
     * @return array{id: ?int, kind: string, code: string, title: string, note: ?string, proposedByMe: bool, proposedBy: ?string, canAnswer: bool, status: string, createdAt: string}
     */
    public function serialize(CoupleProposal $p, User $viewer): array
    {
        $mine = $p->getProposedBy() === $viewer;

        return [
            'id' => $p->getId(),
            'kind' => $p->getKind(),
            'code' => $p->getCode(),
            'title' => $p->getTitle(),
            'note' => $p->getNote(),
            'proposedByMe' => $mine,
            'proposedBy' => $p->getProposedBy()?->getDisplayName(),
            'canAnswer' => $p->isPending() && !$mine,
            'status' => $p->getStatus(),
            'createdAt' => $p->getCreatedAt()->format(\DATE_ATOM),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function serializeAll(array $proposals, User $viewer): array
    {
        return array_values(array_map(fn (CoupleProposal $p) => $this->serialize($p, $viewer), $proposals));
    }

    /**
     * Propose au conjoint. Si le conjoint avait déjà proposé la même chose, c'est un accord : elle démarre tout de
     * suite. Pour un parcours ou un défi, une nouvelle proposition remplace celle qui attendait.
     */
    public function propose(Couple $couple, User $by, string $kind, string $code, ?string $note = null): CoupleProposal
    {
        $partner = $couple->partnerOf($by);
        if (null === $partner) {
            throw new \DomainException($this->t('couple.propositions.erreur_seul', 'Votre conjoint n\'a pas encore rejoint l\'espace couple.'));
        }
        $title = $this->titleOf($couple, $by, $kind, $code);

        foreach ($this->pending($couple) as $p) {
            if ($p->getKind() !== $kind) {
                continue;
            }
            if ($p->getCode() === $code) {
                if ($p->getProposedBy() === $partner) {
                    $this->accept($p, $by);

                    return $p;
                }

                return $p; // déjà proposée par moi : rien à refaire
            }
            if (CoupleProposal::BOOK !== $kind) {
                $p->close(CoupleProposal::REPLACED);
            }
        }

        $proposal = new CoupleProposal($couple, $by, $kind, $code, $title, $note);
        $this->em->persist($proposal);
        $this->em->flush();

        $message = $this->t('couple.propositions.notif_'.strtolower($kind), match ($kind) {
            CoupleProposal::MEDITATION => '{prenom} vous propose le parcours « {titre} ». Acceptez-le pour le commencer ensemble.',
            CoupleProposal::CHALLENGE => '{prenom} vous propose le défi « {titre} ». Acceptez-le pour le commencer ensemble.',
            default => '{prenom} vous propose de lire ensemble « {titre} ».',
        });
        $this->notify($partner, $this->t('couple.propositions.notif_titre', 'Une proposition de {prenom}'), $message, $by, $proposal, 'proposee');

        return $proposal;
    }

    public function accept(CoupleProposal $proposal, User $by): void
    {
        $this->checkAnswerer($proposal, $by);
        $couple = $proposal->getCouple();
        $proposer = $proposal->getProposedBy();
        match ($proposal->getKind()) {
            CoupleProposal::MEDITATION => $this->sanctuary->startMeditation($couple, $by, $proposal->getCode(), false),
            CoupleProposal::CHALLENGE => $this->sanctuary->startChallenge($couple, $by, $proposal->getCode(), false),
            default => $this->markTogether($couple, $proposer ?? $by, $proposal->getCode()),
        };
        $proposal->close(CoupleProposal::ACCEPTED);
        $this->em->flush();

        if (null !== $proposer) {
            $this->notify($proposer, $this->t('couple.propositions.acceptee_titre', '{prenom} a accepté'),
                $this->t('couple.propositions.acceptee', '{prenom} a accepté « {titre} ». C\'est parti, à deux.'), $by, $proposal, 'acceptee');
        }
    }

    public function decline(CoupleProposal $proposal, User $by, ?string $note = null): void
    {
        $this->checkAnswerer($proposal, $by);
        $proposal->close(CoupleProposal::DECLINED, $note);
        $this->em->flush();

        if (null !== ($proposer = $proposal->getProposedBy())) {
            $message = $this->t('couple.propositions.declinee', '{prenom} préfère ne pas commencer « {titre} » pour l\'instant.');
            if (null !== $proposal->getAnswerNote()) {
                $message .= ' « '.$proposal->getAnswerNote().' »';
            }
            $this->notify($proposer, $this->t('couple.propositions.declinee_titre', 'Réponse de {prenom}'), $message, $by, $proposal, 'declinee');
        }
    }

    public function withdraw(CoupleProposal $proposal, User $by): void
    {
        if ($proposal->getProposedBy() !== $by) {
            throw new \DomainException($this->t('couple.propositions.erreur_retirer', 'Seul celui qui a fait la proposition peut la retirer.'));
        }
        $proposal->close(CoupleProposal::WITHDRAWN);
        $this->em->flush();
    }

    private function checkAnswerer(CoupleProposal $proposal, User $by): void
    {
        if (!$proposal->isPending()) {
            throw new \DomainException($this->t('couple.propositions.erreur_repondue', 'Cette proposition a déjà reçu une réponse.'));
        }
        if ($proposal->getProposedBy() === $by) {
            throw new \DomainException($this->t('couple.propositions.erreur_soi', 'C\'est à votre conjoint de répondre à votre proposition.'));
        }
    }

    private function titleOf(Couple $couple, User $by, string $kind, string $code): string
    {
        $title = match ($kind) {
            CoupleProposal::MEDITATION => $this->texts->meditation($code)['title'] ?? null,
            CoupleProposal::CHALLENGE => $this->texts->challenge($code)['title'] ?? null,
            CoupleProposal::BOOK => $this->visibleBook($couple, $by, $code)?->getTitle(),
            default => null,
        };
        if (null === $title) {
            throw new \InvalidArgumentException($this->t('couple.propositions.erreur_introuvable', 'Ce que vous proposez est introuvable.'));
        }

        return $title;
    }

    private function visibleBook(Couple $couple, User $viewer, string $id): ?Book
    {
        $book = ctype_digit($id) ? $this->em->find(Book::class, (int) $id) : null;

        return null !== $book && $this->library->canSee($couple, $viewer, $book) ? $book : null;
    }

    /** La marque suit le livre, pas l'exemplaire : elle se pose sur chaque exemplaire du couple. */
    private function markTogether(Couple $couple, User $viewer, string $id): void
    {
        $book = $this->visibleBook($couple, $viewer, $id);
        if (null === $book) {
            throw new \InvalidArgumentException($this->t('couple.propositions.erreur_livre', 'Ce livre n\'est plus dans votre bibliothèque commune.'));
        }
        foreach ($this->library->copiesOf($couple, $viewer, $book) as $copy) {
            $copy->setTogether(true);
            // Proposer un de ses livres à lire ensemble, c'est le montrer à l'autre
            if (null !== $copy->getUser() && !$couple->sharesLibrary($copy->getUser())) {
                $copy->setSharedWithCouple(true);
            }
        }
    }

    private function notify(User $to, string $title, string $message, User $from, CoupleProposal $proposal, string $event): void
    {
        $vars = ['{prenom}' => $from->getDisplayName(), '{titre}' => $proposal->getTitle()];
        $this->notifier->notify($to, NotificationType::COUPLE_SANCTUARY, strtr($title, $vars), strtr($message, $vars),
            '/couple#propositions', 'couple-proposal-'.$event.'-'.$proposal->getId());
    }

    private function t(string $code, string $default): string
    {
        return $this->siteTexts->get($code, $default);
    }
}
