<?php

namespace App\Media\Service;

use App\Methode\Service\BookLibrary;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin › Utilisation (04/12/2026, décision du fondateur) : ce qui est utilisé dans l'application, jamais par qui.
 *
 * Deux totaux par jour, sans aucun identifiant :
 * - les rubriques ouvertes par les membres (table usage_count), chapitres du livre KIINI compris ;
 * - le nombre de membres venus (table daily_active : +1 à la première visite du jour d'un membre).
 * Les administrateurs ne sont pas comptés. Les « Dernières visites » viennent de la date de dernière visite de chaque
 * compte (déjà affichée dans Admin › Utilisateurs) : aucune nouvelle donnée sur les personnes.
 */
final class UsageReport
{
    /** Rubrique => [libellé, noms de routes (préfixes)]. L'ordre compte : la première rubrique qui correspond l'emporte. */
    public const SECTIONS = [
        'accueil' => ['Accueil', ['app_dashboard']],
        'plan_de_vie' => ['Plan de Vie', ['app_plan_de_vie', 'app_plan_wizard', 'app_plan_history']],
        'plan_de_croissance' => ['Plan de Croissance', ['app_plan_de_croissance']],
        'plan_de_developpement' => ['Plan de Développement personnel', ['app_plan_de_developpement']],
        'plan_d_hygiene' => ['Plan d\'Hygiène de vie', ['app_plan_d_hygiene']],
        'plan_d_intendance' => ['Plan d\'Intendance', ['app_plan_d_intendance']],
        'plan_de_transmission' => ['Plan de Transmission', ['app_plan_de_transmission']],
        'rituels' => ['Rituels', ['app_user_habits']],
        'mes_plans' => ['Mes plans (vue d\'ensemble)', ['app_plans']],
        'journal' => ['Journal', ['app_journal']],
        'agenda' => ['Agenda', ['app_planner']],
        'bilan' => ['Bilan et revues', ['app_bilan', 'app_daily_review', 'app_weekly_review', 'app_monthly_review', 'app_rhythms', 'app_season']],
        'parcours' => ['Parcours de 90 jours', ['app_journey']],
        'partenaires' => ['Partenaires de Redevabilité', ['app_social', 'app_accountability', 'app_partner']],
        'tests' => ['Mes tests', ['app_personality', 'app_assessment', 'app_synthesis', 'app_test_evolution', 'app_feedback', 'app_boussole']],
        'couple' => ['Espace couple', ['app_couple']],
        'organisation' => ['Organisation', ['app_organisation']],
        'defis' => ['Défis', ['app_challenge']],
        'methode' => ['La méthode (sommaire)', ['app_methode_index']],
        'bible' => ['Bible', ['app_bible']],
        'academie' => ['Académie', ['app_academie']],
        'profil' => ['Profil', ['app_profile', 'app_notifications']],
        'abonnement' => ['Abonnement', ['app_subscription']],
    ];
    public const BOOK = 'livre:';

    public function __construct(private readonly Connection $db, private readonly BookLibrary $book)
    {
    }

    /** Rubrique d'une page, ou null si la page n'est pas suivie. */
    public static function sectionFor(?string $route, array $params = []): ?string
    {
        if (null === $route || '' === $route) {
            return null;
        }
        if ('app_methode_chapter' === $route) {
            $slug = (string) ($params['slug'] ?? '');

            return \in_array($slug, BookLibrary::CHAPTERS, true) ? self::BOOK.$slug : null;
        }
        foreach (self::SECTIONS as $key => [, $prefixes]) {
            foreach ($prefixes as $prefix) {
                if ($route === $prefix || str_starts_with($route, $prefix.'_')) {
                    return $key;
                }
            }
        }

        return null;
    }

    /** Compte l'ouverture d'une page par un membre (page affichée, hors pré-chargements et fichiers). */
    public function countPage(Request $request, Response $response): void
    {
        if (!$request->isMethod('GET') || 200 !== $response->getStatusCode() || $request->headers->has('Sec-Purpose')
            || \in_array($request->headers->get('Purpose'), ['prefetch', 'preview'], true) || $request->headers->has('Turbo-Frame')
            || !str_starts_with((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            return;
        }
        $section = self::sectionFor($request->attributes->get('_route'), (array) $request->attributes->get('_route_params', []));
        if (null !== $section) {
            $this->db->executeStatement('INSERT INTO usage_count (day, section, hits) VALUES (CURRENT_DATE, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$section]);
        }
    }

    /**
     * Un signal anonyme du jour pour les chiffres du lundi (10/12/2026) : « retour » (un membre revient après 7 jours
     * d'absence), « rappel » (« Aujourd'hui en un geste » ouvert depuis le rappel du matin). Jamais bloquant.
     */
    public function countSignal(string $key): void
    {
        try {
            $this->db->executeStatement('INSERT INTO usage_count (day, section, hits) VALUES (CURRENT_DATE, ?, 1) ON DUPLICATE KEY UPDATE hits = hits + 1', ['signal:'.$key]);
        } catch (\Throwable) {
            // un compteur ne doit jamais empêcher une page de s'afficher
        }
    }

    /** Première visite du jour d'un membre : +1 au total du jour. */
    public function countActiveMember(): void
    {
        $this->db->executeStatement('INSERT INTO daily_active (day, members) VALUES (CURRENT_DATE, 1) ON DUPLICATE KEY UPDATE members = members + 1');
    }

    /** @return array{today: int, week: int, month: int, loyalty: ?int} */
    public function headline(\DateTimeImmutable $now): array
    {
        $since = fn (string $from): int => (int) $this->db->fetchOne(
            "SELECT COUNT(*) FROM `user` WHERE last_active_at >= ? AND roles NOT LIKE '%ROLE_ADMIN%'", [$from]);
        $today = $since($now->setTime(0, 0)->format('Y-m-d H:i:s'));
        $week = $since($now->modify('-7 days')->format('Y-m-d H:i:s'));
        $month = $since($now->modify('-30 days')->format('Y-m-d H:i:s'));

        return ['today' => $today, 'week' => $week, 'month' => $month, 'loyalty' => $month > 0 ? (int) round($week / $month * 100) : null];
    }

    /** @return list<array{day: string, members: int}> les 90 derniers jours, jours vides compris */
    public function dailyActive(\DateTimeImmutable $today, int $days = 90): array
    {
        $start = $today->setTime(0, 0)->modify('-'.($days - 1).' days');
        $rows = $this->db->fetchAllKeyValue('SELECT day, members FROM daily_active WHERE day >= ?', [$start->format('Y-m-d')]);
        $out = [];
        for ($d = $start, $i = 0; $i < $days; $d = $d->modify('+1 day'), ++$i) {
            $out[] = ['day' => $d->format('Y-m-d'), 'members' => (int) ($rows[$d->format('Y-m-d')] ?? 0)];
        }

        return $out;
    }

    /** @return list<array{key: string, label: string, hits: int, previous: int, change: ?int}> rubriques, de la plus ouverte à la moins ouverte */
    public function sections(\DateTimeImmutable $today): array
    {
        [$current, $previous] = $this->periods($today, 'section NOT LIKE \'livre:%\'');
        $out = [];
        foreach (self::SECTIONS as $key => [$label]) {
            $out[] = $this->row($key, $label, $current[$key] ?? 0, $previous[$key] ?? 0);
        }
        usort($out, fn (array $a, array $b) => $b['hits'] <=> $a['hits'] ?: strcmp($a['label'], $b['label']));

        return $out;
    }

    /** @return list<array{key: string, label: string, hits: int, previous: int, change: ?int}> chapitres du livre, dans l'ordre du livre */
    public function chapters(\DateTimeImmutable $today): array
    {
        [$current, $previous] = $this->periods($today, 'section LIKE \'livre:%\'');
        $out = [];
        foreach ($this->book->all() as $chapter) {
            $key = self::BOOK.$chapter['slug'];
            $out[] = $this->row($key, $chapter['title'], $current[$key] ?? 0, $previous[$key] ?? 0);
        }

        return $out;
    }

    /** Premier jour compté (les chiffres commencent à la mise en ligne de la page). */
    public function since(): ?string
    {
        $day = $this->db->fetchOne('SELECT MIN(day) FROM usage_count');

        return false === $day || null === $day ? null : (string) $day;
    }

    /** @return list<array{firstName: ?string, email: string, id: int, lastActiveAt: string}> */
    public function lastVisits(int $limit = 20): array
    {
        return $this->db->fetchAllAssociative(
            "SELECT u.id, u.email, p.first_name AS firstName, u.last_active_at AS lastActiveAt FROM `user` u
             LEFT JOIN user_profile p ON p.user_id = u.id
             WHERE u.last_active_at IS NOT NULL AND u.roles NOT LIKE '%ROLE_ADMIN%'
             ORDER BY u.last_active_at DESC LIMIT ".max(1, $limit));
    }

    /** @return array{0: array<string, int>, 1: array<string, int>} totaux des 30 derniers jours et des 30 jours d'avant */
    private function periods(\DateTimeImmutable $today, string $where): array
    {
        $d = $today->setTime(0, 0);
        $sum = fn (string $from, string $to): array => array_map('intval', $this->db->fetchAllKeyValue(
            "SELECT section, SUM(hits) FROM usage_count WHERE day >= ? AND day < ? AND $where GROUP BY section", [$from, $to]));

        return [
            $sum($d->modify('-29 days')->format('Y-m-d'), $d->modify('+1 day')->format('Y-m-d')),
            $sum($d->modify('-59 days')->format('Y-m-d'), $d->modify('-29 days')->format('Y-m-d')),
        ];
    }

    private function row(string $key, string $label, int $hits, int $previous): array
    {
        return ['key' => $key, 'label' => $label, 'hits' => $hits, 'previous' => $previous,
            'change' => $previous > 0 ? (int) round(($hits - $previous) / $previous * 100) : null];
    }
}
