<?php

namespace App\Livres\Service;

use App\Couple\Service\CoupleService;
use App\Livres\Entity\Book;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\Notifier;
use App\Social\Entity\AccountabilityCommitment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Partager sa lecture (09/12/2026, « Lots 1 et 2 ») : quand la personne commence ou finit un livre qu'elle a confié,
 * un mot sobre part au conjoint (« Nous lisons ») et aux Partenaires de Redevabilité qui suivent ce livre.
 * Jamais les notes ni les citations : le titre, l'auteur et l'avancement seulement. Un seul mot par livre et par
 * événement (clé anti-doublon). Le conjoint coupe ces mots dans ses préférences (espace couple) ; le partenaire,
 * en arrêtant son rôle.
 */
final class ReadingNews
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
        private readonly CoupleService $couples,
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire('%app.mailer_from%')] private readonly string $from,
    ) {
    }

    public function statusChanged(Book $book, string $before): void
    {
        $event = match (true) {
            'READING' === $book->getStatus() && 'TO_READ' === $before => 'start',
            'READ' === $book->getStatus() => 'finish',
            default => null,
        };
        $owner = $book->getUser();
        if (null === $event || null === $owner || null === $book->getId()) {
            return; // un livre tout juste ajouté n'a encore été confié à personne
        }
        $name = $owner->getDisplayName();
        $title = 'start' === $event ? $name.' commence un livre' : $name.' a fini un livre';
        $what = '« '.$book->getTitle().' »'.($book->getAuthor() ? ', de '.$book->getAuthor() : '');

        if ($book->isSharedWithCouple() && null !== ($couple = $this->couples->coupleOf($owner)) && $couple->isActive()
            && null !== ($spouse = $couple->partnerOf($owner))) {
            $this->notifier->notify($spouse, NotificationType::COUPLE_SANCTUARY, $title, $what.'.', '/couple/salon#nous-lisons',
                'livre-'.$event.'-'.$book->getId(), ['send' => false]);
        }

        foreach ($this->commitments($book) as $c) {
            $partner = $c->getPartnerUser();
            if (null !== $partner && $partner->isVerified()) {
                $this->notifier->notify($partner, NotificationType::ACCOUNTABILITY, $title, $what.'. Un mot de votre part l\'encouragera.',
                    '/social', 'livre-'.$event.'-'.$book->getId().'-'.$c->getId(), ['send' => false]);
                continue;
            }
            // Partenaire sans compte : un court e-mail, avec le lien pour arrêter
            $this->mailer->send((new TemplatedEmail())->from(Address::create($this->from))->to($c->getPartnerEmail())
                ->subject($title)->htmlTemplate('livres/email/news.html.twig')->context([
                    'c' => $c, 'owner' => $name, 'event' => $event, 'book' => $book,
                    'stopUrl' => $this->urls->generate('app_accountability_partner', ['token' => $c->getPartnerToken()], UrlGeneratorInterface::ABSOLUTE_URL),
                ]));
        }
    }

    /** @return list<AccountabilityCommitment> engagements actifs qui suivent ce livre */
    public function commitments(Book $book): array
    {
        return $this->em->getRepository(AccountabilityCommitment::class)->findBy([
            'owner' => $book->getUser(), 'targetType' => AccountabilityCommitment::TARGET_BOOK, 'targetId' => $book->getId(),
            'status' => AccountabilityCommitment::STATUS_ACTIVE,
        ]);
    }
}
