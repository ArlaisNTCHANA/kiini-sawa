<?php

namespace App\Feedback\Service;

use App\Compte\Entity\User;
use App\Feedback\Entity\CommunityFeedback;
use App\Feedback\Entity\FeedbackRequest;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\Notifier;
use App\Contenu\Service\SiteTexts;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Feedback nourricier » (livre, chapitres 12 et 23) : le regard des proches, troisième des « trois témoins ». Le membre partage un lien ; chacun choisit
 * les qualités qu'il voit chez cette personne, ce qu'elle fait de mieux et un point où elle gagnerait à grandir.
 * Anonyme par défaut ; le détail n'apparaît qu'à partir de 3 réponses pour protéger l'anonymat.
 */
final class FeedbackService
{
    public const MIN_FOR_DETAIL = 3;

    /** Ce que la personne apporte : champ du formulaire => [clé enregistrée, longueur maximale] */
    public const PURPOSE_QUESTIONS = ['spontaneous' => ['spontane', 600], 'difference' => ['difference', 1200], 'soughtFor' => ['cherche', 600]];

    /** Mots-outils ignorés dans les mots qui reviennent. */
    public const STOP_WORDS = ['avec', 'pour', 'dans', 'sans', 'mais', 'donc', 'alors', 'quand', 'comme', 'elle', 'elles', 'ils', 'lui', 'leur', 'leurs',
        'nous', 'vous', 'cette', 'ces', 'cet', 'tout', 'tous', 'toute', 'toutes', 'très', 'plus', 'moins', 'aussi', 'même', 'bien', 'fait', 'faire',
        'font', 'fais', 'être', 'avoir', 'sont', 'était', 'été', 'avait', 'peut', 'peuvent', 'chez', 'entre', 'vers', 'sur', 'sous', 'après',
        'avant', 'pendant', 'depuis', 'encore', 'toujours', 'jamais', 'souvent', 'parfois', 'quelque', 'quelques', 'chose', 'choses', 'autres',
        'autre', 'personne', 'personnes', 'gens', 'moment', 'quoi', 'dont', 'parce', 'ainsi', 'leurs', 'notre', 'votre', 'mon', 'ton', 'son',
        'mes', 'tes', 'ses', 'nos', 'vos', 'celle', 'celui', 'ceux', 'ceci', 'cela', 'était', 'avons', 'avez', 'ont', 'suis', 'sommes', 'êtes',
        'demande', 'demander', 'vient', 'viennent', 'venir', 'chercher', 'cherche', 'spontanément', 'vraiment', 'vraie', 'vrai', 'jour', 'fois',
        'beaucoup', 'trop', 'peu', 'rien', 'chaque', 'aucun', 'aucune', 'doit', 'faut', 'quand', 'puis', 'ensuite', 'enfin'];

    public const MAX_RESPONSES = 50;
    public const MAX_QUALITIES = 5;
    /** Qualités ajoutées par la personne qui répond (en plus de la liste), comptées dans MAX_QUALITIES. */
    public const MAX_OWN_QUALITIES = 3;
    /** Longueur d'une qualité ajoutée ou d'une réponse « en un mot ». */
    public const WORD_LENGTH = 40;
    /** Durée d'un lien, puis d'une prolongation (jours) ; un lien ne court jamais plus de 3 semaines devant lui. */
    public const DURATION_DAYS = 7;
    public const MAX_AHEAD_DAYS = 21;
    /** Rappel au membre si moins de MIN_FOR_DETAIL réponses après ce nombre de jours. */
    public const NUDGE_AFTER_DAYS = 3;

    /** Qualités en noms : justes pour tout le monde (l'application ne connaît pas le sexe des personnes). */
    public const QUALITIES = ['Fiabilité', 'Générosité', 'Écoute', 'Courage', 'Créativité', 'Sens de l\'organisation', 'Patience', 'Encouragement',
        'Honnêteté', 'Humilité', 'Joie', 'Persévérance', 'Sagesse', 'Bienveillance', 'Sens du rassemblement', 'Ardeur au travail', 'Fidélité', 'Calme',
        'Enthousiasme', 'Vision', 'Serviabilité', 'Humour', 'Discipline', 'Inspiration'];

    /** Anciennes qualités (adjectifs au masculin, avant le 24/11/2026) → nom correspondant, pour les réponses déjà reçues. */
    public const LEGACY_QUALITIES = ['Fiable' => 'Fiabilité', 'Généreux' => 'Générosité', 'À l\'écoute' => 'Écoute', 'Courageux' => 'Courage',
        'Créatif' => 'Créativité', 'Organisé' => 'Sens de l\'organisation', 'Patient' => 'Patience', 'Encourageant' => 'Encouragement',
        'Honnête' => 'Honnêteté', 'Humble' => 'Humilité', 'Joyeux' => 'Joie', 'Persévérant' => 'Persévérance', 'Sage' => 'Sagesse',
        'Bienveillant' => 'Bienveillance', 'Rassembleur' => 'Sens du rassemblement', 'Travailleur' => 'Ardeur au travail', 'Fidèle' => 'Fidélité',
        'Enthousiaste' => 'Enthousiasme', 'Visionnaire' => 'Vision', 'Serviable' => 'Serviabilité', 'Drôle' => 'Humour', 'Discipliné' => 'Discipline',
        'Inspirant' => 'Inspiration'];

    /** « Vous connaissez … par » : tournures neutres (ni « Conjoint(e) » ni « Ami(e) »). Les clés ne changent pas. */
    public const RELATIONSHIPS = ['famille' => 'La famille', 'conjoint' => 'Le couple', 'ami' => 'L\'amitié', 'collegue' => 'Le travail',
        'eglise' => 'L\'Église, la communauté', 'mentor' => 'Un accompagnement (mentorat, responsabilité)', 'autre' => 'Autre'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
        private readonly SiteTexts $texts,
    ) {
    }

    /** La demande en cours : ni fermée, ni expirée. */
    public function activeRequest(User $user): ?FeedbackRequest
    {
        $latest = $this->latestRequest($user);

        return $latest && $latest->isOpen() ? $latest : null;
    }

    /** La dernière demande, quel que soit son état (ses résultats restent visibles après la fin du lien). */
    public function latestRequest(User $user): ?FeedbackRequest
    {
        return $this->em->getRepository(FeedbackRequest::class)->findOneBy(['user' => $user], ['id' => 'DESC']);
    }

    /** @return list<FeedbackRequest> toutes les demandes du membre, de la plus récente à la plus ancienne */
    public function requestsOf(User $user): array
    {
        return $this->em->getRepository(FeedbackRequest::class)->findBy(['user' => $user], ['id' => 'DESC']);
    }

    public function findByToken(string $token): ?FeedbackRequest
    {
        return $this->em->getRepository(FeedbackRequest::class)->findOneBy(['token' => $token]);
    }

    public function findOpen(string $token): ?FeedbackRequest
    {
        $request = $this->findByToken($token);

        return $request && $request->isOpen() ? $request : null;
    }

    public function open(User $user, bool $forceRealName): FeedbackRequest
    {
        if ($existing = $this->activeRequest($user)) {
            $existing->setForceRealName($forceRealName);
            $this->em->flush();

            return $existing;
        }
        $request = (new FeedbackRequest())->setUser($user)->setToken(bin2hex(random_bytes(12)))->setForceRealName($forceRealName)->setIsActive(true)
            ->setExpiresAt(new \DateTimeImmutable('+'.self::DURATION_DAYS.' days'));
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }

    /** Une semaine de plus (à partir d'aujourd'hui si le lien a déjà expiré). Impossible pour une demande fermée. */
    public function extend(FeedbackRequest $request): bool
    {
        if (!$request->isActive() || !$this->canExtend($request)) {
            return false;
        }
        $now = new \DateTimeImmutable();
        $from = $request->getExpiresAt() && $request->getExpiresAt() > $now ? $request->getExpiresAt() : $now;
        $request->setExpiresAt($from->modify('+'.self::DURATION_DAYS.' days'));
        $this->em->flush();

        return true;
    }

    public function canExtend(FeedbackRequest $request): bool
    {
        $now = new \DateTimeImmutable();
        $from = $request->getExpiresAt() && $request->getExpiresAt() > $now ? $request->getExpiresAt() : $now;

        return $request->isActive() && $from->modify('+'.self::DURATION_DAYS.' days') <= $now->modify('+'.self::MAX_AHEAD_DAYS.' days');
    }

    public function close(FeedbackRequest $request): void
    {
        $request->setIsActive(false);
        $this->em->flush();
    }

    /**
     * Le message prêt à envoyer (WhatsApp, SMS, e-mail), en « tu » ou en « vous ».
     */
    public function shareMessage(FeedbackRequest $request, string $url, string $tone = 'tu'): string
    {
        $tone = 'vous' === $tone ? 'vous' : 'tu';
        $defaults = FeedbackTexts::defaults();
        $anonymous = $request->isForceRealName() ? '' : $this->text('feedback.message.'.$tone.'.anonyme');

        return strtr($this->texts->get('feedback.message.'.$tone, $defaults['feedback.message.'.$tone]), [
            '{anonymat}' => $anonymous,
            '{date}' => self::frenchDate($request->getExpiresAt()),
            '{lien}' => $url,
        ]);
    }

    public function text(string $code, array $vars = []): string
    {
        $value = $this->texts->get($code, FeedbackTexts::defaults()[$code] ?? '');
        foreach ($vars as $k => $v) {
            $value = str_replace('{'.$k.'}', (string) $v, $value);
        }

        return $value;
    }

    /** « mardi 1er décembre » ; « dans une semaine » pour une ancienne demande sans date. */
    public static function frenchDate(?\DateTimeInterface $date): string
    {
        if (null === $date) {
            return 'dans une semaine';
        }
        $day = (int) $date->format('j');
        $weekday = (new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, 'EEEE'))->format($date);
        $month = (new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, 'MMMM'))->format($date);

        return sprintf('%s %s %s', $weekday, 1 === $day ? '1er' : (string) $day, $month);
    }

    /**
     * Tâche quotidienne : prévenir le membre quand son lien arrive à son terme, et l'encourager à relancer ses proches
     * si peu de réponses sont arrivées après quelques jours. Sans doublon (clé de notification).
     *
     * @return array{fin: int, relance: int}
     */
    public function runDailyChecks(\DateTimeImmutable $today): array
    {
        $sent = ['fin' => 0, 'relance' => 0];
        $now = $today->setTime((int) date('H'), (int) date('i'));
        $repo = $this->em->getRepository(FeedbackRequest::class);

        $ended = $repo->createQueryBuilder('r')->where('r.isActive = true')->andWhere('r.expiresAt <= :now')->andWhere('r.expiresAt > :since')
            ->setParameter('now', $now)->setParameter('since', $now->modify('-3 days'))->getQuery()->getResult();
        foreach ($ended as $request) {
            $count = $this->responseCount($request);
            if ($this->notifier->notify($request->getUser(), NotificationType::FEEDBACK_RECEIVED, $this->text('feedback.notif.fin.titre'),
                $this->text('feedback.notif.fin.texte', ['nombre' => $count]), '/mes-tests/feedback', 'feedback-fin-'.$request->getId().'-'.$request->getExpiresAt()->format('Ymd'))) {
                ++$sent['fin'];
            }
        }

        $waiting = $repo->createQueryBuilder('r')->where('r.isActive = true')->andWhere('r.expiresAt > :now')->andWhere('r.createdAt <= :before')
            ->setParameter('now', $now)->setParameter('before', $now->modify('-'.self::NUDGE_AFTER_DAYS.' days'))->getQuery()->getResult();
        foreach ($waiting as $request) {
            $count = $this->summary($request)['shown'];
            if ($count >= self::MIN_FOR_DETAIL) {
                continue;
            }
            if ($this->notifier->notify($request->getUser(), NotificationType::FEEDBACK_RECEIVED, $this->text('feedback.notif.relance.titre'),
                $this->text('feedback.notif.relance.texte', ['nombre' => $count, 'seuil' => self::MIN_FOR_DETAIL]), '/mes-tests/feedback', 'feedback-relance-'.$request->getId())) {
                ++$sent['relance'];
            }
        }

        return $sent;
    }

    public function responseCount(FeedbackRequest $request): int
    {
        return $this->em->getRepository(CommunityFeedback::class)->count(['feedbackRequest' => $request]);
    }

    /**
     * @param array{relationship?: string, qualities?: list<string>, otherQualities?: list<string>|string, word?: string, notWord?: string, strengths?: string, improvements?: string, name?: string, spontaneous?: string, difference?: string, soughtFor?: string} $data
     *
     * @return list<string> erreurs (vide = enregistré)
     */
    public function submit(FeedbackRequest $request, array $data): array
    {
        $qualities = array_values(array_intersect(self::QUALITIES, (array) ($data['qualities'] ?? [])));
        // Qualités ajoutées avec ses propres mots : une qualité de la liste écrite autrement reprend son nom de la liste
        $own = [];
        foreach ((array) ($data['otherQualities'] ?? []) as $raw) {
            $q = self::cleanWord((string) $raw);
            if ('' === $q) {
                continue;
            }
            foreach ([...self::QUALITIES, ...$qualities, ...$own] as $known) {
                if (self::fold($known) === self::fold($q)) {
                    $q = \in_array($known, self::QUALITIES, true) && !\in_array($known, $qualities, true) ? $known : null;
                    break;
                }
            }
            if (null === $q) {
                continue;
            }
            \in_array($q, self::QUALITIES, true) ? $qualities[] = $q : $own[] = $q;
        }
        $word = self::cleanWord((string) ($data['word'] ?? ''));
        $notWord = self::cleanWord((string) ($data['notWord'] ?? ''));
        $strengths = mb_substr(trim((string) ($data['strengths'] ?? '')), 0, 2000);
        $improvements = mb_substr(trim((string) ($data['improvements'] ?? '')), 0, 2000);
        $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 100);
        // Ce que la personne apporte (30/11/2026), pour l'aider à discerner le But de Dieu pour sa vie : au moins une des
        // trois questions (décision du fondateur, 30/11/2026), chacun répond à celle qui lui parle
        $purpose = [];
        foreach (self::PURPOSE_QUESTIONS as $field => [$key, $max]) {
            $v = mb_substr(trim(strip_tags((string) ($data[$field] ?? ''))), 0, $max);
            if ('' !== $v) {
                $purpose[$key] = $v;
            }
        }
        $relationship = isset(self::RELATIONSHIPS[$data['relationship'] ?? '']) ? $data['relationship'] : 'autre';

        $errors = [];
        if ([] === $qualities && [] === $own) { $errors[] = 'Choisissez au moins une qualité.'; }
        if (\count($qualities) + \count($own) > self::MAX_QUALITIES) { $errors[] = 'Choisissez au plus '.self::MAX_QUALITIES.' qualités.'; }
        if (\count($own) > self::MAX_OWN_QUALITIES) { $errors[] = 'Ajoutez au plus '.self::MAX_OWN_QUALITIES.' qualités avec vos propres mots.'; }
        if ('' === $word) { $errors[] = 'Décrivez cette personne en un mot.'; }
        if ('' === $strengths) { $errors[] = 'Dites ce que cette personne fait de mieux.'; }
        if ([] === $purpose) { $errors[] = 'Répondez à au moins une des trois questions sur ce que cette personne apporte.'; }
        if (!$request->isOpen()) { $errors[] = 'Ce lien n\'accepte plus de réponses.'; }
        if ($request->isForceRealName() && '' === $name) { $errors[] = 'Indiquez votre prénom.'; }
        if ($this->responseCount($request) >= self::MAX_RESPONSES) { $errors[] = 'Cette demande a reçu le nombre maximal de réponses.'; }
        if ([] !== $errors) {
            return $errors;
        }

        $feedback = (new CommunityFeedback())->setUser($request->getUser())->setFeedbackRequest($request)
            ->setRelationship($relationship)->setQualities(json_encode([...$qualities, ...$own], \JSON_UNESCAPED_UNICODE))
            ->setAnswers('' !== $word || '' !== $notWord || [] !== $purpose ? json_encode(['mot' => $word, 'pas' => $notWord] + $purpose, \JSON_UNESCAPED_UNICODE) : null)
            ->setStrengths($strengths)->setImprovements('' !== $improvements ? $improvements : null)
            ->setIsAnonymous('' === $name)->setRespondentName('' !== $name ? $name : null);
        $this->em->persist($feedback);
        $this->em->flush();

        $summary = $this->summary($request);
        $this->notifier->notify($request->getUser(), NotificationType::FEEDBACK_RECEIVED, $this->text('feedback.notif.reponse.titre'),
            match (true) {
                $feedback->isAnonymous() && !$summary['anonymousShown'] => $this->text('feedback.notif.reponse.anonyme', ['nombre' => $summary['anonymous'], 'seuil' => self::MIN_FOR_DETAIL]),
                $summary['detail'] => $this->text('feedback.notif.reponse.detail'),
                default => $this->text('feedback.notif.reponse.attente', ['nombre' => $summary['shown'], 'seuil' => self::MIN_FOR_DETAIL]),
            },
            '/mes-tests/feedback#synthese');

        return [];
    }

    /**
     * Synthèse : qualités les plus citées, forces, pistes de croissance, répartition des liens.
     *
     * Les réponses « en un mot » (comment décrire la personne, ce qu'elle n'est pas) sont comptées comme les qualités.
     *
     * @return array{count: int, detail: bool, qualities: array<string, int>, words: array<string, int>, notWords: array<string, int>, strengths: list<array{text: string, from: ?string}>, improvements: list<array{text: string, from: ?string}>, relationships: array<string, int>}
     */
    public function summary(FeedbackRequest $request): array
    {
        $rows = $this->em->getRepository(CommunityFeedback::class)->findBy(['feedbackRequest' => $request], ['createdAt' => 'ASC']);
        $qualities = $relationships = $words = $notWords = [];
        $strengths = $improvements = [];
        $purpose = ['spontane' => [], 'difference' => [], 'cherche' => []];
        $purposeTexts = [];
        $respondents = [];
        // Anonymat (30/11/2026) : les réponses anonymes ne comptent dans la synthèse qu'à partir de MIN_FOR_DETAIL réponses
        // anonymes. Sinon, en retirant les réponses signées (visibles en entier), on retrouverait celle de la personne anonyme.
        $anonymousCount = \count(array_filter($rows, fn (CommunityFeedback $f) => $f->isAnonymous()));
        $anonymousShown = $anonymousCount >= self::MIN_FOR_DETAIL || $request->isForceRealName();
        $shown = 0;
        foreach ($rows as $f) {
            if ($f->isAnonymous() && !$anonymousShown) {
                continue;
            }
            ++$shown;
            foreach ((array) json_decode((string) $f->getQualities(), true) as $q) {
                // Qualités ajoutées par les proches : même qualité écrite autrement regroupée
                $qualities = self::countWord($qualities, self::LEGACY_QUALITIES[$q] ?? $q);
            }
            $oneWord = json_decode((string) $f->getAnswers(), true);
            if (\is_array($oneWord)) {
                $words = self::countWord($words, $oneWord['mot'] ?? null);
                $notWords = self::countWord($notWords, $oneWord['pas'] ?? null);
            }
            $from = $f->isAnonymous() ? null : $f->getRespondentName();
            $texts = [];
            foreach (array_keys($purpose) as $key) {
                if (\is_array($oneWord) && \is_string($oneWord[$key] ?? null) && '' !== $oneWord[$key]) {
                    $purpose[$key][] = ['text' => $oneWord[$key], 'from' => $from];
                    $texts[] = $oneWord[$key];
                }
            }
            if ([] !== $texts) {
                $purposeTexts[] = implode(' ', $texts);
            }
            // Qui a répondu (30/11/2026) : le prénom et les réponses complètes de ceux qui ont signé (ils ont accepté d'être
            // reconnus) ; une réponse anonyme n'est comptée que comme « anonyme » (ni contenu ni lien avant la synthèse)
            $respondents[] = null === $from ? ['name' => null] : ['name' => $from, 'date' => $f->getCreatedAt(),
                'relationship' => self::RELATIONSHIPS[$f->getRelationship()] ?? 'Autre',
                'qualities' => array_map(fn ($q) => self::LEGACY_QUALITIES[$q] ?? $q, (array) json_decode((string) $f->getQualities(), true)),
                'word' => \is_array($oneWord) ? ($oneWord['mot'] ?? '') : '', 'notWord' => \is_array($oneWord) ? ($oneWord['pas'] ?? '') : '',
                'strengths' => (string) $f->getStrengths(), 'improvements' => (string) $f->getImprovements(),
                'spontane' => \is_array($oneWord) ? ($oneWord['spontane'] ?? '') : '', 'difference' => \is_array($oneWord) ? ($oneWord['difference'] ?? '') : '',
                'cherche' => \is_array($oneWord) ? ($oneWord['cherche'] ?? '') : ''];
            $rel = self::RELATIONSHIPS[$f->getRelationship()] ?? 'Autre';
            $relationships[$rel] = ($relationships[$rel] ?? 0) + 1;
            $from = $f->isAnonymous() ? null : $f->getRespondentName();
            if ($f->getStrengths()) { $strengths[] = ['text' => $f->getStrengths(), 'from' => $from]; }
            if ($f->getImprovements()) { $improvements[] = ['text' => $f->getImprovements(), 'from' => $from]; }
        }
        arsort($qualities);
        arsort($words);
        arsort($notWords);
        // Ordre mélangé pour ne pas pouvoir relier une réponse à son auteur par l'heure d'arrivée
        shuffle($strengths);
        shuffle($improvements);
        foreach ($purpose as &$list) {
            shuffle($list);
        }
        unset($list);
        $detail = $shown >= self::MIN_FOR_DETAIL || $request->isForceRealName();

        return ['count' => \count($rows), 'detail' => $detail, 'qualities' => $detail ? $qualities : [],
            'words' => $detail ? $words : [], 'notWords' => $detail ? $notWords : [],
            'strengths' => $detail ? $strengths : [], 'improvements' => $detail ? $improvements : [], 'relationships' => $relationships,
            'purpose' => $detail ? $purpose : ['spontane' => [], 'difference' => [], 'cherche' => []],
            'purposeCount' => \count($purposeTexts),
            'purposeWords' => $detail ? self::recurringWords($purposeTexts, $request->getUser()?->getDisplayName()) : [],
            'named' => array_values(array_filter($respondents, fn ($r) => null !== $r['name'])),
            'anonymous' => $anonymousCount, 'anonymousShown' => $anonymousShown, 'shown' => $shown];
    }

    /**
     * Mots qui reviennent dans les réponses « Ce que la personne apporte » d'au moins deux proches : une simple liste, sans
     * interprétation (c'est à la personne de discerner). Mots courts et mots-outils ignorés, ainsi que son prénom.
     *
     * @param list<string> $texts une entrée par proche
     *
     * @return array<string, int> mot => nombre de proches qui l'emploient
     */
    public static function recurringWords(array $texts, ?string $firstName = null, int $limit = 12): array
    {
        $ignore = array_flip(array_map(self::fold(...), [...self::STOP_WORDS, ...preg_split('/\s+/u', (string) $firstName)]));
        $counts = $forms = [];
        foreach ($texts as $text) {
            $seen = [];
            foreach (preg_split('/[^\p{L}\'’-]+/u', mb_strtolower($text)) ?: [] as $raw) {
                $w = trim(preg_replace("/^[a-z]['’]/u", '', $raw) ?? '', "-'’");
                $key = self::fold($w);
                if (mb_strlen($w) < 4 || isset($ignore[$key]) || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $forms[$key] ??= $w;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }
        $counts = array_filter($counts, fn ($n) => $n >= 2);
        arsort($counts);
        $out = [];
        foreach (\array_slice($counts, 0, $limit, true) as $key => $n) {
            $out[$forms[$key]] = $n;
        }

        return $out;
    }

    /** Un mot ou une courte expression : sans balise ni retour à la ligne, majuscule initiale, WORD_LENGTH caractères au plus. */
    public static function cleanWord(string $raw): string
    {
        $w = trim(preg_replace('/\s+/u', ' ', strip_tags($raw)) ?? '', " \t\n\r\0\x0B.,;:!?«»\"'");
        $w = mb_substr($w, 0, self::WORD_LENGTH);
        if (mb_strlen($w) > 3 && $w === mb_strtoupper($w)) { // ÉCRIT EN CAPITALES : remis en minuscules
            $w = mb_strtolower($w);
        }

        return '' === $w ? '' : mb_strtoupper(mb_substr($w, 0, 1)).mb_substr($w, 1);
    }

    /**
     * Ajoute un mot au décompte ; le même mot écrit autrement (majuscules, accents) est regroupé sous la première forme reçue.
     *
     * @param array<string, int> $counts
     *
     * @return array<string, int>
     */
    private static function countWord(array $counts, mixed $raw): array
    {
        $w = \is_string($raw) ? self::cleanWord($raw) : '';
        if ('' === $w) {
            return $counts;
        }
        foreach (array_keys($counts) as $k) {
            if (self::fold((string) $k) === self::fold($w)) {
                $w = (string) $k;
                break;
            }
        }
        $counts[$w] = ($counts[$w] ?? 0) + 1;

        return $counts;
    }

    /** Pour comparer deux mots sans tenir compte des majuscules ni des accents. */
    private static function fold(string $s): string
    {
        $t = \Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC; Lower()');

        return $t ? (string) $t->transliterate($s) : mb_strtolower($s);
    }
}
