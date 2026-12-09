<?php

namespace App\Couple\Service;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleSignal;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Indications du menu de l'espace couple (09/12/2026, « A, B, C OK ») : à côté de chaque pièce, ce qui y attend
 * le membre connecté (« Samuel a validé, à vous », « Revue du mois à faire »…). Rien n'est affiché quand rien n'attend.
 *
 * Chaque indication : code et texte d'origine (pour `t()`), variables, et `tone` : `action` (quelque chose à faire)
 * ou `calm` (simple repère).
 */
final class CoupleNavigation
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CoupleSanctuaryService $sanctuary,
    ) {
    }

    /** @return array<string, array{code: string, text: string, vars: array<string, string|int>, tone: string}> clé : nom de la route de la pièce */
    public function hints(Couple $couple, User $user, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $data = $this->sanctuary->homeData($couple, $user);
        $partner = $couple->partnerOf($user);
        $p = ['prenom' => $partner?->getDisplayName() ?? ''];
        $hints = [];
        $hint = static fn (string $code, string $text, string $tone, array $vars = []) => ['code' => 'couple.cadre.indice.'.$code, 'text' => $text, 'vars' => $vars, 'tone' => $tone];

        // Accueil : un mot du conjoint depuis moins d'un jour.
        if (null !== $partner) {
            $last = $this->em->getRepository(CoupleSignal::class)->findOneBy(['couple' => $couple, 'sender' => $partner], ['createdAt' => 'DESC']);
            if (null !== $last && $last->getCreatedAt() > $now->modify('-1 day')) {
                $hints['app_couple'] = $hint('mot', 'Un mot de {prenom}', 'action', $p);
            }
        }

        // L'Autel : l'étape de méditation du jour.
        $med = $data['activeMeditation'];
        if (null !== $med && !$med['locked'] && !$med['stepDoneByMe']) {
            $hints['app_couple_altar'] = $med['stepDoneByPartner']
                ? $hint('meditation_partenaire', '{prenom} a médité, à vous', 'action', $p)
                : $hint('meditation', 'Étape du jour', 'action');
        } elseif ($data['counts']['intentions'] > 0) {
            $n = $data['counts']['intentions'];
            $hints['app_couple_altar'] = 1 === $n
                ? $hint('intention', '1 intention', 'calm')
                : $hint('intentions', '{n} intentions', 'calm', ['n' => $n]);
        }

        // Le Jardin des défis : retraite à confirmer, puis le jour du défi.
        $ch = $data['activeChallenge'];
        if (null !== $data['retreat'] && ($data['retreat']['canConfirm'] ?? false)) {
            $hints['app_couple_challenges'] = $hint('retraite', 'Retraite à confirmer', 'action');
        } elseif (null !== $ch && !$ch['locked'] && !$ch['todayDoneByMe']) {
            $hints['app_couple_challenges'] = $ch['todayDoneByPartner']
                ? $hint('defi_partenaire', '{prenom} a validé, à vous', 'action', $p)
                : $hint('defi', 'Jour {n} à vivre', 'action', ['n' => $ch['currentDay']]);
        } elseif (null !== $ch) {
            $hints['app_couple_challenges'] = $hint('defi_jour', 'Jour {n} sur {total}', 'calm', ['n' => $ch['currentDay'], 'total' => $ch['totalDays']]);
        } else {
            $hints['app_couple_challenges'] = $hint('defi_choisir', 'Choisir un défi', 'calm');
        }

        // L'Atelier : la vision commune pas encore écrite.
        if (null === $couple->getVision() || '' === trim($couple->getVision())) {
            $hints['app_couple_workshop'] = $hint('vision', 'Vision à écrire', 'calm');
        }

        // Le Salon : la revue du mois, à partir du 20.
        if (!$data['reviewDoneThisMonth'] && (int) $now->format('j') >= 20) {
            $hints['app_couple_salon'] = $hint('revue', 'Revue du mois à faire', 'action');
        }

        return $hints;
    }
}
