<?php

namespace App\Couple\Service;

use App\Personnalite\Psychometrie\Content;
use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Entity\CoupleItem;
use App\Couple\Entity\CoupleReview;
use App\Couple\Repository\CoupleRepository;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\Notifier;
use App\Personnalite\Entity\ProfileTest;
use App\Personnalite\Psychometrie\AssessmentService;
use App\Personnalite\Psychometrie\DiscProfiles;
use App\Personnalite\Psychometrie\EnneagramBank;
use App\Personnalite\Psychometrie\Interpretations;
use App\Personnalite\Psychometrie\IpipItemBank;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Espace couple : invitation, accès, éléments communs, revue, rapport croisé.
 *
 * Accès (décision du 15/11/2026) : réservé aux couples où les deux conjoints sont PRO,
 * par exemple grâce à l'abonnement Duo (un paiement pour les deux).
 */
final class CoupleService
{
    /** Thèmes de croissance proposés au couple. */
    public const THEMES = [
        'COMMUNICATION' => ['Communication', 'message-circle', 'S\'écouter vraiment, exprimer ses besoins, gérer les désaccords.', 'Un temps d\'échange de 20 minutes par semaine, sans écran.'],
        'SPIRITUALITE' => ['Vie spirituelle', 'flame', 'Prier, lire la Bible et servir ensemble.', 'Un moment de prière à deux, chaque jour ou chaque semaine.'],
        'FINANCES' => ['Finances', 'wallet', 'Budget, épargne, générosité et projets : décider ensemble.', 'Un point budget mensuel, chiffres en main.'],
        'INTIMITE' => ['Intimité et tendresse', 'heart', 'Cultiver la tendresse, la complicité et la vie intime.', 'Un rendez-vous amoureux chaque mois.'],
        'PARENTALITE' => ['Parentalité', 'baby', 'Éduquer d\'un même cœur, transmettre des valeurs.', 'Un point régulier sur chaque enfant.'],
        'FAMILLE' => ['Familles et belles-familles', 'users', 'Honorer ses parents tout en protégeant le couple.', 'Décider ensemble des visites et des limites.'],
        'TEMPS' => ['Temps et rythme', 'clock', 'Équilibrer travail, repos et temps à deux.', 'Bloquer un soir par semaine pour le couple.'],
        'PROJETS' => ['Projets et vocation', 'compass', 'Porter ensemble une vision et soutenir la vocation de chacun.', 'Relire votre vision commune chaque trimestre.'],
        'SANTE' => ['Santé et énergie', 'activity', 'Prendre soin de son corps et de celui de l\'autre.', 'Une activité physique partagée.'],
        'SERVICE' => ['Service et hospitalité', 'gift', 'Ouvrir sa maison et servir ensemble.', 'Accueillir quelqu\'un à table une fois par mois.'],
    ];

    public const PROJECT_CATEGORIES = ['BE' => 'Être', 'DO' => 'Faire', 'HAVE' => 'Avoir', 'GIVE' => 'Donner'];
    public const RITUAL_FREQUENCIES = ['DAILY' => 'Chaque jour', 'WEEKLY' => 'Chaque semaine', 'MONTHLY' => 'Chaque mois'];

    /** Idées de valeurs communes cliquables en un clic quand la liste est vide (10/12/2026). */
    public const VALUE_IDEAS = ['Fidélité', 'Vérité', 'Pardon', 'Douceur', 'Hospitalité', 'Générosité'];

    /** Idées de rituels de couple cliquables en un clic quand la liste est vide (10/12/2026). */
    public const RITUAL_IDEAS = [
        ['Prier ensemble avant de dormir', 'DAILY'],
        ['Notre marche du dimanche', 'WEEKLY'],
        ['Rendez-vous amoureux à deux', 'MONTHLY'],
        ['Point budget dans la paix', 'MONTHLY'],
    ];

    /** Questions pour « Une question pour ce soir » dans le Salon (écriture neutre, 10/12/2026). */
    public const SALON_QUESTIONS = [
        ['Gratitude', 'Quel petit geste de ma part t\'a fait du bien cette semaine ?'],
        ['Souvenir', 'Quel souvenir à deux te fait encore sourire aujourd\'hui ?'],
        ['Écoute', 'Qu\'est-ce qui occupe le plus ton esprit en ce moment ?'],
        ['Soutien', 'Comment puis-je alléger ta charge dans les prochains jours ?'],
        ['Foi', 'Pour quel sujet aimerais-tu que nous priions ensemble ce soir ?'],
        ['Complicité', 'Qu\'est-ce qui te manque de nos moments simples à deux ?'],
        ['Rêve', 'Si nous avions un week-end libre sans contrainte, où aimerais-tu aller ?'],
        ['Gratitude', 'Quelle qualité chez moi t\'a fait du bien ces derniers temps ?'],
        ['Paix', 'Y a-t-il un petit non-dit que nous pourrions déposer dans la douceur ce soir ?'],
        ['Avenir', 'À quoi aimerais-tu que ressemble notre maison dans trois ans ?'],
        ['Souvenir', 'Quel défi traversé ensemble a le plus fortifié notre couple ?'],
        ['Joie', 'Quelle petite habitude rendrait nos soirées de semaine plus douces ?'],
        ['Foi', 'Quel passage biblique ou quelle pensée t\'encourage en cette saison ?'],
        ['Transmission', 'Quelle valeur essentielle souhaites-tu que notre foyer rayonne autour de lui ?'],
        ['Écoute', 'Dans quel domaine as-tu le plus besoin d\'encouragement en ce moment ?'],
        ['Complicité', 'Qu\'est-ce qui te fait rire à coup sûr quand nous sommes tous les deux ?'],
        ['Repos', 'De quelle forme de repos as-tu le plus besoin cette semaine ?'],
        ['Gratitude', 'Quelle grâce inattendue avons-nous reçue ce mois-ci ?'],
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CoupleRepository $couples,
        private readonly Entitlements $entitlements,
        private readonly Notifier $notifier,
        private readonly AssessmentService $assessments,
        private readonly CouplePhotos $photos,
    ) {
    }

    public function coupleOf(User $user): ?Couple
    {
        return $this->couples->findFor($user);
    }

    /** Invitation en attente adressée à ce membre (s'il n'a pas déjà son propre espace couple). */
    public function pendingInvitationFor(User $user): ?Couple
    {
        return null === $this->coupleOf($user) ? $this->couples->findPendingInvitationFor($user) : null;
    }

    /**
     * L'espace couple est ouvert si les deux conjoints sont PRO. Quand l'un ne l'est plus, il reste ouvert pendant
     * les jours de grâce (Entitlements::GRACE_DAYS), puis se ferme sans rien effacer (10/12/2026).
     */
    public function canUse(Couple $couple): bool
    {
        return $couple->isActive() && $this->entitlements->isProOrGrace($couple->getPartnerA()) && $this->entitlements->isProOrGrace($couple->getPartnerB());
    }

    /** Dernier jour d'ouverture quand l'un des conjoints est en période de grâce ; null sinon. */
    public function closesOn(Couple $couple): ?\DateTimeImmutable
    {
        $ends = array_filter([
            $couple->getPartnerA() ? $this->entitlements->graceUntil($couple->getPartnerA()) : null,
            $couple->getPartnerB() ? $this->entitlements->graceUntil($couple->getPartnerB()) : null,
        ]);

        return [] === $ends ? null : min($ends);
    }

    public function create(User $user, ?string $invitedEmail): Couple
    {
        if ($this->coupleOf($user)) {
            throw new \DomainException('Vous avez déjà un espace couple.');
        }
        if (!$this->entitlements->isPro($user)) {
            throw new \DomainException('L\'espace couple fait partie de l\'offre PRO : passez à PRO (ou à l\'offre Duo) pour le créer.');
        }
        $couple = new Couple($user, $invitedEmail ? mb_strtolower(trim($invitedEmail)) : null);
        $this->em->persist($couple);
        $this->em->flush();

        // Le conjoint a déjà un compte : il voit l'invitation dans l'application (cloche, téléphone), sans second
        // e-mail (l'invitation part déjà par e-mail). 08/12/2026.
        $invitee = null !== $couple->getInvitedEmail()
            ? $this->em->getRepository(User::class)->findOneBy(['email' => $couple->getInvitedEmail()]) : null;
        if (null !== $invitee && $invitee !== $user && $invitee->isVerified()) {
            $this->notifier->notify($invitee, NotificationType::CONNECTION_REQUEST, $user->getDisplayName().' vous invite à bâtir votre couple',
                'Ouvrez votre espace couple pour accepter l\'invitation.', '/couple', 'couple-invitation '.$couple->getId(), ['send' => false]);
        }

        return $couple;
    }

    public function join(User $user, Couple $couple, bool $shareTests): void
    {
        if ($couple->isActive()) {
            throw new \DomainException('Cet espace couple est déjà complet.');
        }
        if ($couple->getPartnerA() === $user) {
            throw new \DomainException('Vous ne pouvez pas accepter votre propre invitation : envoyez le lien à votre conjoint.');
        }
        $existing = $this->coupleOf($user);
        if ($existing) {
            throw new \DomainException('Vous faites déjà partie d\'un espace couple.');
        }
        if (!$this->entitlements->isPro($user)) {
            throw new \DomainException('L\'espace couple fait partie de l\'offre PRO : passez à PRO, ou demandez à '.$couple->getPartnerA()->getDisplayName().' de régler l\'offre Duo pour vous deux.');
        }
        $couple->join($user, $shareTests);
        $this->em->flush();
        $this->notifier->notify($couple->getPartnerA(), NotificationType::CONNECTION_ACCEPTED, $user->getDisplayName().' a rejoint votre espace couple',
            'Votre espace couple est prêt : posez ensemble votre vision, vos valeurs et vos projets communs.', '/couple', 'couple '.$couple->getId());
    }

    /** Quitter : l'espace commun est supprimé (les espaces personnels ne sont pas touchés). */
    public function dissolve(Couple $couple): void
    {
        $this->photos->deleteAll($couple); // la photo du couple (fichier, hors base)
        $this->em->remove($couple);
        $this->em->flush();
    }

    public function addItem(Couple $couple, User $by, string $kind, array $data): CoupleItem
    {
        if (!isset(CoupleItem::KINDS[$kind])) {
            throw new \InvalidArgumentException('Type d\'élément inconnu.');
        }
        $title = trim((string) ($data['title'] ?? ''));
        if ('THEME' === $kind && isset(self::THEMES[$data['category'] ?? ''])) {
            $title = $title ?: self::THEMES[$data['category']][0];
        }
        if ('' === $title) {
            throw new \InvalidArgumentException('Donnez un titre.');
        }
        $item = new CoupleItem($couple, $kind, mb_substr($title, 0, 255), $by);
        if ($item->isDream()) {
            $item->setCategory('DREAM');
        }
        $this->apply($item, $data);
        $this->em->persist($item);
        $this->em->flush();
        if ($item->isDream()) {
            $this->notifyDream($item, $by, 'TRIP' === $kind ? 'Un nouveau voyage à deux' : 'Un nouveau rêve à deux',
                $by->getDisplayName().' a ajouté « '.$item->getTitle().' » à vos rêves à deux.', 'reve '.$item->getId());
        }

        return $item;
    }

    public function updateItem(CoupleItem $item, array $data, ?User $by = null): void
    {
        if (isset($data['title']) && '' !== trim((string) $data['title'])) {
            $item->setTitle(mb_substr(trim($data['title']), 0, 255));
        }
        $wasLived = $item->isLived();
        $this->apply($item, $data);
        $this->em->flush();
        if (null !== $by && !$wasLived && $item->isLived()) {
            $this->notifyDream($item, $by, 'Un rêve vécu ensemble',
                $by->getDisplayName().' a marqué « '.$item->getTitle().' » comme vécu. Écrivez-y votre souvenir.', 'reve-vecu '.$item->getId());
        }
    }

    /**
     * Nos rêves à deux, rangés : ce qui est prévu d'abord (par période saisie), puis les rêves, puis ce qui est vécu
     * (le plus récent en premier).
     *
     * @return array{toLive: CoupleItem[], lived: CoupleItem[]}
     */
    public function dreams(Couple $couple): array
    {
        $all = array_values(array_filter($couple->getItems()->toArray(), fn (CoupleItem $i) => $i->isDream()));
        $lived = array_values(array_filter($all, fn (CoupleItem $i) => $i->isLived()));
        $toLive = array_values(array_filter($all, fn (CoupleItem $i) => !$i->isLived()));
        usort($toLive, fn (CoupleItem $a, CoupleItem $b) => [('PLANNED' === $a->getCategory() ? 0 : 1), $a->getCreatedAt()] <=> [('PLANNED' === $b->getCategory() ? 0 : 1), $b->getCreatedAt()]);
        usort($lived, fn (CoupleItem $a, CoupleItem $b) => ($b->getLivedAt() ?? $b->getCreatedAt()) <=> ($a->getLivedAt() ?? $a->getCreatedAt()));

        return ['toLive' => $toLive, 'lived' => $lived];
    }

    private function notifyDream(CoupleItem $item, User $by, string $title, string $message, string $dedupeKey): void
    {
        if ($partner = $item->getCouple()->partnerOf($by)) {
            $this->notifier->notify($partner, NotificationType::COUPLE_SANCTUARY, $title, $message, '/couple/atelier#reves', $dedupeKey);
        }
    }

    private function apply(CoupleItem $item, array $data): void
    {
        if (\array_key_exists('details', $data)) {
            $item->setDetails(trim((string) $data['details']) ?: null);
        }
        $category = $data['category'] ?? null;
        $allowed = match ($item->getKind()) {
            'PROJECT' => self::PROJECT_CATEGORIES,
            'THEME' => self::THEMES,
            'RITUAL' => self::RITUAL_FREQUENCIES,
            'TRIP', 'EXPERIENCE' => CoupleItem::DREAM_STATUSES,
            default => [],
        };
        if (null !== $category && isset($allowed[$category])) {
            $item->setCategory($category);
        }
        if ($item->isDream()) {
            foreach (['place' => 255, 'period' => 80, 'budget' => 80] as $field => $max) {
                if (\array_key_exists($field, $data)) {
                    $item->{'set'.ucfirst($field)}(mb_substr(trim((string) $data[$field]), 0, $max) ?: null);
                }
            }
            if (\array_key_exists('memory', $data)) {
                $item->setMemory(mb_substr(trim((string) $data['memory']), 0, 5000) ?: null);
            }
            if (\array_key_exists('livedAt', $data)) {
                $item->setLivedAt(\DateTimeImmutable::createFromFormat('!Y-m-d', (string) $data['livedAt']) ?: null);
            }
            if ($item->isLived() && null === $item->getLivedAt()) {
                $item->setLivedAt(new \DateTimeImmutable('today'));
            }
        }
        if ('RITUAL' === $item->getKind() && 'lived' === ($data['action'] ?? null)) {
            $item->setLivedAt(new \DateTimeImmutable('today'));
        }
        if (\array_key_exists('deadline', $data)) {
            $item->setDeadline(\DateTimeImmutable::createFromFormat('!Y-m-d', (string) $data['deadline']) ?: null);
        }
        if (isset($data['progress']) && is_numeric($data['progress'])) {
            $item->setProgress((int) $data['progress']);
        }
    }

    public function reviewFor(Couple $couple, \DateTimeImmutable $month): ?CoupleReview
    {
        return $this->em->getRepository(CoupleReview::class)->findOneBy(['couple' => $couple, 'month' => $month]);
    }

    public function saveReview(Couple $couple, User $by, array $answers, ?string $nextDate = null, bool $addToAltar = false): CoupleReview
    {
        $month = new \DateTimeImmutable('first day of this month midnight');
        $review = $this->reviewFor($couple, $month) ?? new CoupleReview($couple, $month);
        $clean = [];
        foreach (array_keys(CoupleReview::QUESTIONS) as $k) {
            $clean[$k] = mb_substr(trim((string) ($answers[$k] ?? '')), 0, 3000);
        }
        $review->setAnswers($clean)->setUpdatedBy($by);
        if (null !== $nextDate) {
            $parsedNext = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($nextDate));
            $review->setNextDate(false !== $parsedNext && $parsedNext->format('Y-m-d') === trim($nextDate) ? $parsedNext : null);
        }
        $this->em->persist($review);

        if ($addToAltar && '' !== $clean['prayer']) {
            $title = mb_substr($clean['prayer'], 0, 255);
            $exists = false;
            foreach ($couple->itemsOfKind('INTENTION') as $existing) {
                if (mb_strtolower($existing->getTitle()) === mb_strtolower($title)) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $intention = new CoupleItem($couple, 'INTENTION', $title, $by);
                $this->em->persist($intention);
            }
        }

        $this->em->flush();
        if ($partner = $couple->partnerOf($by)) {
            $this->notifier->notify($partner, NotificationType::MONTHLY_REVIEW_REMINDER, 'Revue de couple mise à jour',
                $by->getDisplayName().' a complété votre revue de couple du mois. Prenez un moment pour la relire ensemble.', '/couple/salon#revue', 'revue-couple '.$review->getId().' '.date('Y-m-d'));
        }

        return $review;
    }

    /** @return CoupleReview[] */
    public function reviews(Couple $couple): array
    {
        return $this->em->getRepository(CoupleReview::class)->findBy(['couple' => $couple], ['month' => 'DESC'], 12);
    }

    // ── Rapport croisé ────────────────────────────────────────────────

    /**
     * Comparaison des profils des deux conjoints (Big Five, type, style, ennéagramme), avec des pistes pour le couple.
     * Uniquement si chacun a accepté de partager ses résultats de tests.
     */
    public function crossReport(Couple $couple): array
    {
        $a = $couple->getPartnerA();
        $b = $couple->getPartnerB();
        $people = [];
        foreach ([$a, $b] as $u) {
            $profile = $couple->sharesTests($u) ? $this->assessments->currentProfile($u) : null;
            $enn = $couple->sharesTests($u) ? $this->latest($u, 'ENNEAGRAM') : null;
            $people[] = ['user' => $u, 'shares' => $couple->sharesTests($u), 'profile' => $profile, 'enneagram' => $enn ? (json_decode($enn->getResult(), true)['type'] ?? null) : null];
        }

        $analyzer = new CoupleDynamicsAnalyzer();
        $nameA = $a->getDisplayName();
        $nameB = $b->getDisplayName();

        $domains = [];
        if ($people[0]['profile'] && $people[1]['profile']) {
            foreach (IpipItemBank::DOMAINS as $d => $label) {
                $sa = $people[0]['profile']['domains'][$d]['score'] ?? null;
                $sb = $people[1]['profile']['domains'][$d]['score'] ?? null;
                if (null === $sa || null === $sb) {
                    continue;
                }
                $domains[$d] = $analyzer->analyzeDomain($d, $label, (int) $sa, (int) $sb, $nameA, $nameB, $people[0]['profile'], $people[1]['profile']);
            }
        }

        // Style : le test DISC s'il a été passé, sinon le style déduit du Big Five (anciens profils)
        $styles = null;
        $sa = $this->styleOf($people[0]);
        $sb = $this->styleOf($people[1]);
        if ($sa && $sb) {
            $styles = [
                'a' => $this->styleCard($sa, $sb),
                'b' => $this->styleCard($sb, $sa),
                'same' => $sa['code'] === $sb['code'],
                'tensionGuide' => $analyzer->tensionGuide($sa['code'], $sb['code'], $nameA, $nameB),
            ];
        }
        $types = null;
        $ta = $people[0]['profile']['type'] ?? null;
        $tb = $people[1]['profile']['type'] ?? null;
        if ($ta && $tb) {
            $shared = 0;
            foreach (str_split($ta['code']) as $i => $l) {
                $shared += $l === $tb['code'][$i] ? 1 : 0;
            }
            $types = [
                'a' => $ta['code'],
                'b' => $tb['code'],
                'aName' => Content::get('type.types')[$ta['code']][0],
                'bName' => Content::get('type.types')[$tb['code']][0],
                'shared' => $shared,
                'axes' => $analyzer->analyzeAxes($ta['axes'], $tb['axes'], $nameA, $nameB),
            ];
        }
        $enneagram = null;
        if ($people[0]['enneagram'] && $people[1]['enneagram']) {
            $enneagram = ['a' => Content::get('enn.types')[$people[0]['enneagram']] + ['n' => $people[0]['enneagram']], 'b' => Content::get('enn.types')[$people[1]['enneagram']] + ['n' => $people[1]['enneagram']]];
        }

        $summary = $analyzer->synthesize($domains, $styles, $types, $nameA, $nameB);

        return ['people' => $people, 'domains' => $domains, 'styles' => $styles, 'types' => $types, 'enneagram' => $enneagram, 'summary' => $summary];
    }

    /** @return array{code: string, disc: bool}|null */
    private function styleOf(array $person): ?array
    {
        if (!$person['shares']) {
            return null;
        }
        $disc = $this->em->getRepository(\App\Personnalite\Entity\Assessment::class)->latest($person['user'], 'disc');
        if ($disc) {
            return ['code' => $disc->getScores()['primary'], 'disc' => true];
        }
        $style = $person['profile']['style'] ?? null;

        return $style ? ['code' => $style['primary'], 'disc' => false] : null;
    }

    /** Fiche « pour parler à » de la personne $who, vue par son conjoint $other. */
    private function styleCard(array $who, array $other): array
    {
        if ($who['disc']) {
            $p = Content::get('disc.dimensions')[$who['code']];

            return ['code' => $who['code'], 'name' => $p['name'],
                'communicate' => Content::get('disc.interaction')[$other['code']][$who['code']][0].'. Ses besoins : '.mb_strtolower(implode(', ', $p['needs'])).'.',
                'watch' => implode(', ', $p['watch'])];
        }

        return Interpretations::STYLES[$who['code']] + ['code' => $who['code']];
    }

    private function latest(User $u, string $type): ?ProfileTest
    {
        return $this->em->getRepository(ProfileTest::class)->findOneBy(['user' => $u, 'type' => $type], ['date' => 'DESC', 'id' => 'DESC']);
    }

    /** Pistes quand les deux conjoints diffèrent nettement sur une dimension. */
    public const DOMAIN_TIPS = [
        'N' => 'L\'un vit les tensions plus intensément que l\'autre. Le plus serein peut offrir du calme sans minimiser ; le plus sensible peut nommer ce qu\'il ressent avant que cela déborde.',
        'E' => 'L\'un se ressource avec les autres, l\'autre dans le calme. Planifiez à la fois des sorties et des soirées à deux, et respectez le besoin de recharge de chacun.',
        'O' => 'L\'un aime la nouveauté, l\'autre les repères. Alternez découvertes et traditions, et présentez les changements en expliquant leur sens.',
        'A' => 'L\'un cherche l\'harmonie, l\'autre la franchise. Convenez d\'une manière de dire les désaccords : franche sur le fond, douce dans la forme.',
        'C' => 'L\'un aime planifier, l\'autre improviser. Répartissez les responsabilités selon les forces de chacun et gardez des espaces de spontanéité.',
    ];

    public const AXIS_TIPS = [
        'EI' => 'Vos énergies diffèrent : prévoyez du temps social et du temps calme.',
        'SN' => 'L\'un part des faits, l\'autre des idées : les deux regards sont utiles pour décider.',
        'TF' => 'L\'un décide par la logique, l\'autre par les valeurs : écoutez les deux avant de trancher.',
        'JP' => 'L\'un aime conclure, l\'autre garder des options : fixez ensemble ce qui doit être décidé, et quand.',
    ];
}
