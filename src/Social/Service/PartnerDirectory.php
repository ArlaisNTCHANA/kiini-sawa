<?php

namespace App\Social\Service;

use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\Notifier;
use App\Social\Entity\AccountabilityCommitment;
use App\Social\Entity\Connection;
use App\Social\Entity\ConnectionInvitation;
use App\Social\Enum\ShareScope;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Point 6 (26/11/2026) : une seule rubrique « Mes Partenaires de Redevabilité ». Un Partenaire de Redevabilité est une
 * personne, inscrite ou non :
 * - un membre de KIINI SAWA avec qui l'on partage ses plans (Connection) ;
 * - et/ou une personne qui nous interpelle sur un objectif ou un rituel (AccountabilityCommitment, par e-mail).
 * Ce service regroupe les deux par personne, et porte la demande de partage entre membres.
 */
final class PartnerDirectory
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Entitlements $entitlements,
        private readonly Notifier $notifier,
        private readonly ?MailerInterface $mailer = null,
        private readonly ?UrlGeneratorInterface $urls = null,
        private readonly ?\App\Shared\Security\RateLimits $limits = null,
        #[Autowire('%app.mailer_from%')] private readonly string $from = 'bonjour@kiinisawa.com',
    ) {
    }

    /**
     * Demande de partage à un membre. Ne révèle jamais si un compte existe pour cette adresse : sans compte, rien ne se
     * passe et la réponse est la même qu'en cas de succès.
     *
     * @return string|null message d'erreur, ou null si la demande est partie (ou si l'adresse n'a pas de compte)
     */
    public function requestConnection(User $user, string $email, bool $emailIfNoAccount = true): ?string
    {
        $email = mb_strtolower(trim($email));
        $active = \count(array_filter(array_merge($user->getConnections()->toArray(), $user->getConnectedTo()->toArray()), fn ($c) => 'REJECTED' !== $c->getStatus()))
            + $this->em->getRepository(ConnectionInvitation::class)->count(['requester' => $user]);
        $this->entitlements->requireBelowLimit($user, 'connections', $active, 'Limite de Partenaires de Redevabilité de l\'offre gratuite atteinte : passez à PRO pour en inviter d\'autres.');

        if ('' === $email) {
            return 'L\'adresse e-mail est manquante.';
        }
        if ($email === mb_strtolower((string) $user->getEmail())) {
            return 'Choisissez une autre personne que vous-même.';
        }
        $receiver = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (!$receiver instanceof User) {
            $this->invite($user, $email, $emailIfNoAccount);

            return null;
        }
        $repo = $this->em->getRepository(Connection::class);
        if ($repo->findOneBy(['requester' => $user, 'receiver' => $receiver]) || $repo->findOneBy(['requester' => $receiver, 'receiver' => $user])) {
            return 'Une demande de partage existe déjà avec cette personne.';
        }

        $connection = new Connection();
        $connection->setRequester($user);
        $connection->setReceiver($receiver);
        $connection->setStatus('PENDING');
        $connection->setType('FRIEND');
        $connection->setShareScope(ShareScope::TITLES_ONLY);
        $this->em->persist($connection);
        $this->em->flush();

        $this->notifier->notify($receiver, NotificationType::CONNECTION_REQUEST, 'Nouvelle demande de partage',
            sprintf('%s souhaite que vous soyez son Partenaire de Redevabilité.', $user->getDisplayName()), '/social');

        return null;
    }

    /**
     * Adresse sans compte (08/12/2026) : la demande est gardée, et la personne reçoit une invitation à créer son compte
     * (sauf si un engagement part en même temps : son e-mail suffit, pas deux e-mails à la fois).
     * Au plus une demande par adresse et par membre ; l'e-mail suit la limite des invitations (3 par jour).
     */
    private function invite(User $user, string $email, bool $sendEmail = true): void
    {
        $repo = $this->em->getRepository(ConnectionInvitation::class);
        if (null !== $repo->findOneBy(['requester' => $user, 'email' => $email])) {
            return;
        }
        $this->em->persist(new ConnectionInvitation($user, $email));
        $this->em->flush();
        if (!$sendEmail || null === $this->mailer || null === $this->urls || !($this->limits?->allow('accountability_invite', (string) $user->getId()) ?? true)) {
            return;
        }
        $this->mailer->send((new TemplatedEmail())->from(Address::create($this->from))->to($email)
            ->subject($user->getDisplayName().' vous invite à devenir son Partenaire de Redevabilité')
            ->htmlTemplate('social/email/connection_invitation.html.twig')
            ->context([
                'inviter' => $user->getDisplayName(),
                'url' => $this->urls->generate('app_register', [], UrlGeneratorInterface::ABSOLUTE_URL),
            ]));
    }

    /**
     * À l'inscription (et à chaque visite de la page Partenaires) : les demandes faites à son adresse avant qu'elle ait
     * un compte deviennent des demandes ordinaires, avec une notification. @return int nombre de demandes reçues
     */
    public function claimInvitations(User $user): int
    {
        $email = mb_strtolower(trim((string) $user->getEmail()));
        if ('' === $email || !$user->isVerified()) {
            return 0;
        }
        $invitations = $this->em->getRepository(ConnectionInvitation::class)->findBy(['email' => $email]);
        if ([] === $invitations) {
            return 0;
        }
        $connections = $this->em->getRepository(Connection::class);
        $created = [];
        foreach ($invitations as $invitation) {
            $requester = $invitation->getRequester();
            $this->em->remove($invitation);
            if ($requester === $user || $connections->findOneBy(['requester' => $requester, 'receiver' => $user]) || $connections->findOneBy(['requester' => $user, 'receiver' => $requester])) {
                continue;
            }
            $connection = (new Connection())->setRequester($requester)->setReceiver($user)->setStatus('PENDING')->setType('FRIEND')->setShareScope(ShareScope::TITLES_ONLY);
            $this->em->persist($connection);
            $created[] = $requester;
        }
        $this->em->flush();
        foreach ($created as $requester) {
            $this->notifier->notify($user, NotificationType::CONNECTION_REQUEST, 'Nouvelle demande de partage',
                sprintf('%s souhaite que vous soyez son Partenaire de Redevabilité.', $requester->getDisplayName()), '/social');
        }

        return \count($created);
    }

    /** Le premier pas « Inviter un Partenaire de Redevabilité » : un partage entre membres ou un engagement. */
    public function hasAny(User $user): bool
    {
        $connections = $this->em->getRepository(Connection::class);

        return $connections->count(['requester' => $user]) + $connections->count(['receiver' => $user]) > 0
            || $this->em->getRepository(AccountabilityCommitment::class)->count(['owner' => $user]) > 0;
    }

    /**
     * Les Partenaires de Redevabilité de la personne, une entrée par personne : d'abord les membres avec qui elle
     * partage, puis les personnes qui ne suivent qu'un engagement. Un membre à la fois dans le partage et dans un
     * engagement n'apparaît qu'une fois.
     *
     * @param list<array{connectionId: int, partnerId: int, partnerName: string, partnerEmail: string}> $activePartners
     * @param list<AccountabilityCommitment>                                                         $commitments
     *
     * @return list<array{key: string, name: string, member: bool, connection: ?array, commitments: list<AccountabilityCommitment>}>
     */
    public function people(array $activePartners, array $commitments): array
    {
        $people = [];
        foreach ($activePartners as $p) {
            $people['u'.$p['partnerId']] = ['key' => 'u'.$p['partnerId'], 'name' => $p['partnerName'], 'member' => true, 'connection' => $p, 'commitments' => []];
        }
        foreach ($commitments as $c) {
            $partner = $c->getPartnerUser();
            $key = null !== $partner ? 'u'.$partner->getId() : 'e'.mb_strtolower($c->getPartnerEmail());
            $people[$key] ??= ['key' => $key, 'name' => $c->getPartnerName(), 'member' => null !== $partner, 'connection' => null, 'commitments' => []];
            $people[$key]['commitments'][] = $c;
        }

        return array_values($people);
    }
}
