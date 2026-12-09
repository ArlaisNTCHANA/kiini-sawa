<?php

namespace App\Social\Service;

use App\Compte\Entity\User;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\Notifier;
use App\Social\Entity\AccountabilityCommitment;
use App\Social\Entity\AccountabilityNudge;
use App\Social\Entity\PartnerFollowPage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Pages de suivi des Partenaires de Redevabilité sans compte (lot D0, 10/12/2026). Une page par personne suivie et
 * par partenaire : tous les engagements ouverts, leurs nouvelles (dernière activité, livre), l'historique des
 * demandes et des réponses, et « Envoyer un encouragement ». Seulement ce que la personne a confié : jamais le
 * journal, les plans entiers ni les tests.
 */
final class PartnerFollowPages
{
    public const ENCOURAGE_MAX = 300;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UrlGeneratorInterface $urls,
        private readonly AccountabilityService $accountability,
        private readonly Notifier $notifier,
        private readonly MailerInterface $mailer,
        #[Autowire('%app.mailer_from%')] private readonly string $from,
    ) {
    }

    /** La page de ce partenaire pour cette personne (créée au premier besoin). */
    public function forCommitment(AccountabilityCommitment $c): PartnerFollowPage
    {
        $email = mb_strtolower(trim($c->getPartnerEmail()));
        $page = $this->em->getRepository(PartnerFollowPage::class)->findOneBy(['owner' => $c->getOwner(), 'partnerEmail' => $email]);
        if (null === $page) {
            $page = new PartnerFollowPage($c->getOwner(), $email);
            $this->em->persist($page);
            $this->em->flush();
        }

        return $page;
    }

    public function url(AccountabilityCommitment $c): string
    {
        return $this->urls->generate('app_partner_follow', ['token' => $this->forCommitment($c)->getToken()], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** La page de ce lien, seulement tant qu'un engagement avec ce partenaire est ouvert (sinon le lien s'éteint). */
    public function find(string $token): ?PartnerFollowPage
    {
        $page = $this->em->getRepository(PartnerFollowPage::class)->findOneBy(['token' => $token]);

        return null !== $page && [] !== $this->openCommitments($page) ? $page : null;
    }

    /** @return list<AccountabilityCommitment> engagements ouverts (en attente, actifs, en pause), actifs d'abord */
    public function openCommitments(PartnerFollowPage $page): array
    {
        $all = $this->em->getRepository(AccountabilityCommitment::class)->findBy(['owner' => $page->getOwner()], ['createdAt' => 'ASC']);
        $open = array_values(array_filter($all, static fn (AccountabilityCommitment $c) => $c->isOpen()
            && mb_strtolower(trim($c->getPartnerEmail())) === $page->getPartnerEmail()));
        $rank = [AccountabilityCommitment::STATUS_ACTIVE => 0, AccountabilityCommitment::STATUS_PENDING => 1, AccountabilityCommitment::STATUS_PAUSED => 2];
        usort($open, static fn ($a, $b) => $rank[$a->getStatus()] <=> $rank[$b->getStatus()]);

        return $open;
    }

    /**
     * Ce que la page montre pour chaque engagement : le livre suivi, la dernière activité, les dernières demandes.
     *
     * @return list<array{c: AccountabilityCommitment, book: ?\App\Livres\Entity\Book, lastActivity: ?\DateTimeImmutable, nudges: list<AccountabilityNudge>}>
     */
    public function cards(PartnerFollowPage $page): array
    {
        return array_map(fn (AccountabilityCommitment $c) => [
            'c' => $c,
            'book' => $c->isPending() ? null : $this->accountability->book($c),
            'lastActivity' => $c->isActive() ? $this->accountability->lastTargetActivity($c) : null,
            'nudges' => $this->em->getRepository(AccountabilityNudge::class)->findBy(['commitment' => $c], ['sentAt' => 'DESC'], 5),
        ], $this->openCommitments($page));
    }

    /** Le partenaire encourage la personne (un mot facultatif) ; au plus un encouragement par jour. */
    public function encourage(PartnerFollowPage $page, string $partnerName, string $note): bool
    {
        $note = mb_substr(trim($note), 0, self::ENCOURAGE_MAX);

        return $this->notifier->notify($page->getOwner(), NotificationType::ACCOUNTABILITY, $partnerName.' vous encourage',
            '' !== $note ? '« '.$note.' »' : 'Un signe d\'encouragement de votre Partenaire de Redevabilité.', '/social#partenaires',
            'encouragement-'.$page->getId().'-'.(new \DateTimeImmutable())->format('Y-m-d'));
    }

    /** La personne renouvelle le lien (s'il a été transféré par erreur) : l'ancien ne marche plus, le partenaire reçoit le nouveau. */
    public function renew(AccountabilityCommitment $c, User $owner): void
    {
        if ($c->getOwner() !== $owner || !$c->isOpen()) {
            throw new \DomainException('Engagement introuvable.');
        }
        $page = $this->forCommitment($c);
        $page->renew();
        $this->em->flush();
        $this->mailer->send((new TemplatedEmail())->from(Address::create($this->from))->to($c->getPartnerEmail())
            ->subject('Votre nouveau lien pour suivre '.$owner->getDisplayName())
            ->htmlTemplate('social/accountability/email/follow_link.html.twig')->context([
                'owner' => $owner->getDisplayName(),
                'partnerName' => $c->getPartnerName(),
                'url' => $this->urls->generate('app_partner_follow', ['token' => $page->getToken()], UrlGeneratorInterface::ABSOLUTE_URL),
            ]));
    }
}
