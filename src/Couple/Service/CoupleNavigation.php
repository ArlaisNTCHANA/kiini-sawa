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
        private readonly ?CoupleGameService $games = null,
        private readonly ?CoupleTopicService $topics = null,
        private readonly ?PartnerViewService $partnerViews = null,
        private readonly ?CoupleProposals $proposals = null,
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

        // Accueil : proposition en attente de réponse, sinon mot du conjoint depuis moins d'un jour.
        $pendingForMe = 0;
        if (null !== $this->proposals) {
            foreach ($this->proposals->pending($couple) as $prop) {
                if ($prop->getProposedBy()->getId() !== $user->getId()) {
                    ++$pendingForMe;
                }
            }
        }
        if ($pendingForMe > 0) {
            $hints['app_couple'] = 1 === $pendingForMe
                ? $hint('proposition', '1 proposition à voir', 'action')
                : $hint('propositions', '{n} propositions à voir', 'action', ['n' => $pendingForMe]);
        } elseif (null !== $partner) {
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

        // Le Salon : revue du mois à partir du 20 (elle a une échéance), puis partie de jeu en cours, sinon sujets « À aborder ».
        $activeGames = $this->games ? $this->games->activeGames($couple) : [];
        if (!$data['reviewDoneThisMonth'] && (int) $now->format('j') >= 20) {
            $hints['app_couple_salon'] = $hint('revue', 'Revue du mois à faire', 'action');
        } elseif ([] !== $activeGames) {
            $g = $activeGames[0];
            $hints['app_couple_salon'] = \App\Couple\Entity\CoupleGame::STATUS_REVEALING === $g->getStatus()
                ? $hint('jeu_reveler', 'Jeu prêt à révéler', 'action')
                : $hint('jeu_en_cours', 'Partie de cartes en cours', 'action');
        } elseif (null !== $this->topics) {
            $openTopics = \count($this->topics->list($couple)['open']);
            if ($openTopics > 0) {
                $hints['app_couple_salon'] = 1 === $openTopics
                    ? $hint('sujet', '1 sujet à aborder', 'calm')
                    : $hint('sujets', '{n} sujets à aborder', 'calm', ['n' => $openTopics]);
            }
        }

        // Notre rapport : regard du conjoint prêt ou en attente de votre tour.
        if (null !== $this->partnerViews) {
            $regard = $this->partnerViews->state($couple, $user);
            if ($regard['theirsDone'] && !$regard['mineDone']) {
                $hints['app_couple_report'] = $hint('regard_a_vous', '{prenom} attend votre regard', 'action', $p);
            } elseif ($regard['ofMe'] && $regard['mineDone']
                && max($regard['ofMe']->getCompletedAt(), $regard['mineDone']->getCompletedAt()) > $now->modify('-7 days')) {
                // Signalé 7 jours après que le second regard est rempli, puis le menu se tait (rien n'attend plus)
                $hints['app_couple_report'] = $hint('regard_pret', 'Vos regards sont prêts', 'calm');
            }
        }

        return $hints;
    }
}
