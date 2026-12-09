<?php

namespace App\Organisation\Service;

use App\Organisation\Entity\Membership;
use App\Organisation\Entity\SeatOrder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le menu de l'espace organisation (09/12/2026, « A à E OK ») : les pièces que le rôle du membre lui ouvre, et ce qui
 * attend dans chacune (« Commande en vérification », « Plus de place libre »…). Calculs légers : le menu s'affiche
 * sur chaque pièce ; le détail par membre reste sur l'accueil et la page des membres.
 */
final class OrganisationNavigation
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OrganisationService $orgs,
    ) {
    }

    /**
     * @return list<array{key: string, label: string, short: string, route: string, params: array, icon: string, hint: ?array{code: string, text: string, vars: array, tone: string}}>
     */
    public function rooms(Membership $me, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $org = $me->getOrganisation();
        $id = ['id' => $org->getId()];
        $hint = static fn (string $code, string $text, string $tone, array $vars = []) => ['code' => 'organisation.cadre.indice.'.$code, 'text' => $text, 'vars' => $vars, 'tone' => $tone];
        $rooms = [];

        $rooms[] = ['key' => 'accueil', 'label' => 'Accueil', 'short' => 'Accueil', 'route' => 'app_organisation_index', 'params' => ['org' => $org->getId()], 'icon' => 'home',
            'hint' => $me->isManager() && !$org->isLicenseValid() ? $hint('places_inactives', 'Places non actives', 'action') : null];

        if ($me->isManager() || 'MENTOR' === $me->getRole()) {
            $n = \count($this->orgs->visibleMembers($me)) - 1;
            $rooms[] = ['key' => 'membres', 'label' => $me->isManager() ? 'Membres' : 'Mes membres', 'short' => 'Membres', 'route' => 'app_organisation_members', 'params' => $id, 'icon' => 'users',
                'hint' => $n > 0 ? (1 === $n ? $hint('membre', '1 membre', 'calm') : $hint('membres', '{n} membres', 'calm', ['n' => $n])) : null];
        }

        if ($me->isManager()) {
            $free = $org->getSeats() - $org->getUsedSeats();
            $rooms[] = ['key' => 'inviter', 'label' => 'Inviter', 'short' => 'Inviter', 'route' => 'app_organisation_invite_page', 'params' => $id, 'icon' => 'user-plus',
                'hint' => !$org->isLicenseValid() ? null : ($free <= 0
                    ? $hint('complet', 'Plus de place libre', 'action')
                    : (1 === $free ? $hint('place_libre', '1 place libre', 'calm') : $hint('places_libres', '{n} places libres', 'calm', ['n' => $free])))];
        }

        if ($me->isOwner()) {
            $pending = null !== $this->em->getRepository(SeatOrder::class)->findOneBy(['organisation' => $org, 'status' => 'PENDING']);
            $until = $org->getSeatsValidUntil();
            $rooms[] = ['key' => 'places', 'label' => 'Places et paiements', 'short' => 'Places', 'route' => 'app_organisation_seats', 'params' => $id, 'icon' => 'ticket',
                'hint' => match (true) {
                    $pending => $hint('commande', 'Commande en vérification', 'calm'),
                    !$org->isLicenseValid() => $hint('activer', 'À activer', 'action'),
                    null !== $until && $until < $now->modify('+30 days') => $hint('renouveler', 'À renouveler avant le {date}', 'action', ['date' => $until->format('d/m')]),
                    default => null,
                }];
        }

        $rooms[] = ['key' => 'moi', 'label' => 'Ma place', 'short' => 'Ma place', 'route' => 'app_organisation_me', 'params' => $id, 'icon' => 'user-round',
            'hint' => $me->isSharePlans() ? $hint('partage', 'Plans partagés', 'calm') : $hint('prive', 'Plans non partagés', 'calm')];

        return $rooms;
    }
}
