<?php

namespace App\Marketing\Service;

use App\Bible\Service\BibleLibrary;
use App\Bible\Service\BibleReference;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Admin › Marketing (09/12/2026, demande du fondateur) : la réserve d'idées à publier sur Facebook, Instagram,
 * WhatsApp, TikTok / Reels / Shorts et YouTube, tirées du livre KIINI, des parcours et de l'application.
 *
 * Les idées sont dans `content/marketing/publications.yaml` (versionné, relu comme du texte). Deux garde-fous :
 * - une citation du livre doit se trouver mot pour mot dans `content/livre/` (sinon elle est signalée, et le test
 *   `MarketingLibraryTest` échoue) : on ne fait jamais dire au livre ce qu'il ne dit pas ;
 * - un verset n'est jamais recopié : seule la référence est écrite, le texte vient de la Bible du site (Segond 1910).
 */
final class MarketingLibrary
{
    /** Réseau => [libellé, icône Lucide, format]. */
    public const NETWORKS = [
        'FACEBOOK' => ['Facebook', 'thumbs-up', 'Publication : texte et image'],
        'INSTAGRAM' => ['Instagram', 'camera', 'Image carrée ou carrousel, légende avec mots-clés'],
        'WHATSAPP' => ['WhatsApp', 'message-circle', 'Statut (image) et message court à transférer'],
        'VIDEO' => ['TikTok, Reels, Shorts', 'smartphone', 'Script de vidéo courte (30 à 60 s)'],
        'YOUTUBE' => ['YouTube', 'youtube', 'Plan de vidéo longue, titre et description'],
    ];
    /** Réseau => [utm_source, utm_medium]. */
    private const UTM = [
        'FACEBOOK' => ['facebook', 'post'], 'WHATSAPP' => ['whatsapp', 'message'], 'YOUTUBE' => ['youtube', 'video'],
        'INSTAGRAM' => ['instagram', 'bio'], 'VIDEO' => ['tiktok', 'bio'],
    ];
    /** Une idée par jour : les idées se lisent par mois de 30 (1 à 30 = mois 1, 31 à 60 = mois 2…). */
    public const IDEAS_PER_MONTH = 30;
    public const SOURCES = ['livre' => 'Le livre KIINI', 'academie' => 'Un parcours de l\'Académie', 'application' => 'L\'application'];

    /** @var array{themes: array<string, string>, ideas: array<string, array<string, mixed>>}|null */
    private ?array $data = null;
    /** @var array<string, array{title: string, text: string}>|null chapitre => texte normalisé */
    private ?array $book = null;

    public function __construct(
        private readonly BibleLibrary $bible,
        #[Autowire('%kernel.project_dir%/content/marketing/publications.yaml')] private readonly string $file,
        #[Autowire('%kernel.project_dir%/content/livre')] private readonly string $bookDir,
    ) {
    }

    /** @return array<string, string> clé => libellé */
    public function themes(): array
    {
        return $this->load()['themes'];
    }

    /** @return array<string, array<string, mixed>> idées dans l'ordre du fichier (jour suggéré) */
    public function ideas(): array
    {
        return $this->load()['ideas'];
    }

    /** @return array<string, mixed>|null */
    public function idea(string $id): ?array
    {
        return $this->load()['ideas'][$id] ?? null;
    }

    /**
     * Lien suivi d'une publication (convention de docs/media/brief-lancement-media.md § 10) : la page « D'où viennent
     * les inscrits » montre ensuite le réseau, le thème et l'idée. Instagram et TikTok n'ont de lien cliquable que dans
     * la bio : on donne alors le lien de la bio, propre au réseau.
     */
    public static function trackedLink(array $idea, string $network, string $base): string
    {
        [$source, $medium] = self::UTM[$network] ?? ['autre', 'post'];
        $query = 'bio' === $medium
            ? ['utm_source' => $source, 'utm_medium' => 'bio']
            : ['utm_source' => $source, 'utm_medium' => $medium, 'utm_campaign' => $idea['theme'], 'utm_content' => $idea['id']];
        $path = 'bio' === $medium ? '/' : $idea['link'];

        return rtrim($base, '/').$path.'?'.http_build_query($query);
    }

    /** Texte prêt à publier : « {lien} » remplacé par le lien suivi. */
    public function publishable(array $idea, string $network, string $text, string $base): string
    {
        return str_replace('{lien}', self::trackedLink($idea, $network, $base), $text);
    }

    /** Texte d'origine d'une idée pour un réseau (null si l'idée n'a rien pour ce réseau). */
    public function text(array $idea, string $network): ?string
    {
        $text = $idea['texts'][$network] ?? null;

        return \is_string($text) && '' !== trim($text) ? rtrim($text) : null;
    }

    /**
     * Problèmes d'une idée : citation introuvable dans le livre, verset inconnu, réseau ou thème inconnus.
     *
     * @return list<string>
     */
    public function problems(array $idea): array
    {
        $out = [];
        if (null !== $idea['quote'] && null === $idea['chapter']) {
            $out[] = 'La citation ne se trouve plus mot pour mot dans le livre.';
        }
        if (null !== $idea['verse'] && null === $idea['verseText']) {
            $out[] = 'Verset introuvable : '.$idea['verse'].'.';
        }
        if (!isset($this->themes()[$idea['theme']])) {
            $out[] = 'Thème inconnu : '.$idea['theme'].'.';
        }
        foreach (array_keys($idea['texts']) as $n) {
            if (!isset(self::NETWORKS[$n])) {
                $out[] = 'Réseau inconnu : '.$n.'.';
            }
        }
        foreach ($this->misquotedVerses($idea) as $ref) {
            $out[] = 'Verset cité autrement que mot pour mot (Segond 1910) : '.$ref.'.';
        }

        return $out;
    }

    /**
     * Versets cités dans les textes (« … » suivi de la référence) qui ne reprennent pas la Bible du site mot pour mot.
     * Une coupe se marque par « … » ; la ponctuation finale et l'espace avant « : ; ! ? » ne comptent pas.
     *
     * @return list<string>
     */
    public function misquotedVerses(array $idea): array
    {
        $flat = static fn (string $s): string => preg_replace(['/\s+([:;!?])/u', '/\s+/u'], ['$1', ' '], str_replace(["\u{2019}", "\u{a0}", "\u{202f}"], ["'", ' ', ' '], $s));
        $out = [];
        foreach ($idea['texts'] as $text) {
            preg_match_all('/«\s*([^«»]+?)\s*»[ \t]*\(?((?:[1-3] )?\p{Lu}[\p{L}]+ \d+:\d+(?:-\d+)?)/u', (string) $text, $m, \PREG_SET_ORDER);
            preg_match_all('/((?:[1-3] )?\p{Lu}[\p{L}]+ \d+:\d+(?:-\d+)?)[ \t]*:[ \t]*«\s*([^«»]+?)\s*»/u', (string) $text, $before, \PREG_SET_ORDER);
            foreach ($before as [$all, $ref, $quote]) {
                $m[] = [$all, $quote, $ref];
            }
            foreach ($m as [, $quote, $ref]) {
                $verse = $this->verseText($ref);
                if (null === $verse) {
                    $out[] = $ref;
                    continue;
                }
                $verse = $flat($verse);
                foreach (preg_split('/\s*…\s*/u', $quote) as $piece) {
                    $piece = rtrim($flat(trim($piece)), ' .,;:!?');
                    if ('' !== $piece && !str_contains($verse, $piece)) {
                        $out[] = $ref.' (« '.$piece.' »)';
                    }
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** @return array{themes: array<string, string>, ideas: array<string, array<string, mixed>>} */
    private function load(): array
    {
        if (null !== $this->data) {
            return $this->data;
        }
        $raw = is_file($this->file) ? Yaml::parseFile($this->file) : [];
        $themes = [];
        foreach ($raw['themes'] ?? [] as $key => $label) {
            $themes[(string) $key] = (string) $label;
        }
        $ideas = [];
        $day = 0;
        foreach ($raw['ideas'] ?? [] as $row) {
            $id = (string) ($row['id'] ?? '');
            if ('' === $id || isset($ideas[$id])) {
                throw new \LogicException('Idée sans identifiant ou en double dans publications.yaml : '.$id);
            }
            ++$day;
            $quote = isset($row['quote']) ? trim((string) $row['quote']) : null;
            $verse = isset($row['verse']) ? trim((string) $row['verse']) : null;
            $texts = [];
            foreach (['facebook' => 'FACEBOOK', 'instagram' => 'INSTAGRAM', 'whatsapp' => 'WHATSAPP', 'video' => 'VIDEO', 'youtube' => 'YOUTUBE'] as $k => $n) {
                if (isset($row[$k])) {
                    $texts[$n] = (string) $row[$k];
                }
            }
            foreach (array_keys($row) as $k) {
                if (!\in_array($k, ['id', 'theme', 'source', 'title', 'link', 'quote', 'verse', 'slides', 'facebook', 'instagram', 'whatsapp', 'video', 'youtube'], true)) {
                    $texts[strtoupper((string) $k)] = (string) $row[$k]; // signalé par problems()
                }
            }
            $ideas[$id] = [
                'id' => $id, 'day' => $day, 'month' => intdiv($day - 1, self::IDEAS_PER_MONTH) + 1,
                'theme' => (string) ($row['theme'] ?? ''),
                'source' => (string) ($row['source'] ?? 'livre'),
                'title' => (string) ($row['title'] ?? $id),
                'link' => '/'.ltrim((string) ($row['link'] ?? '/'), '/'),
                'quote' => '' === $quote ? null : $quote,
                'chapter' => null !== $quote && '' !== $quote ? $this->chapterOf($quote) : null,
                'verse' => '' === $verse ? null : $verse,
                'verseText' => null !== $verse && '' !== $verse ? $this->verseText($verse) : null,
                'slides' => array_values(array_map('strval', $row['slides'] ?? [])),
                'texts' => $texts,
            ];
        }

        return $this->data = ['themes' => $themes, 'ideas' => $ideas];
    }

    /** Chapitre du livre qui contient la phrase mot pour mot (mise en forme et espaces ignorées), ou null. */
    public function chapterOf(string $quote): ?string
    {
        if (null === $this->book) {
            $this->book = [];
            foreach (glob($this->bookDir.'/*.md') ?: [] as $path) {
                if ('README.md' === basename($path)) {
                    continue;
                }
                $md = (string) file_get_contents($path);
                $title = preg_match('/^#\s+(.+)$/m', $md, $m) ? trim($m[1]) : basename($path, '.md');
                $this->book[basename($path)] = ['title' => $title, 'text' => self::normalize($md)];
            }
        }
        $needle = self::normalize($quote);
        if ('' === $needle) {
            return null;
        }
        foreach ($this->book as $chapter) {
            if (str_contains($chapter['text'], $needle)) {
                return $chapter['title'];
            }
        }

        return null;
    }

    /** Texte du verset dans la Bible du site, ou null si la référence est inconnue. */
    public function verseText(string $reference): ?string
    {
        $ref = BibleReference::parse($reference);
        if (null === $ref || null === $ref->verseStart) {
            return null;
        }
        try {
            $verses = $this->bible->passage($ref);
        } catch (\Throwable) {
            return null;
        }

        return [] === $verses ? null : trim(implode(' ', array_map('strval', $verses)));
    }

    /** Sans mise en forme Markdown, apostrophes et guillemets unifiés, espaces réduites. */
    public static function normalize(string $text): string
    {
        $text = preg_replace('/<!--.*?-->/s', ' ', $text) ?? $text;
        $text = str_replace(['’', '‘', "\u{00A0}", "\u{202F}", '\\[', '\\]', '“', '”'], ["'", "'", ' ', ' ', '[', ']', '"', '"'], $text);
        $text = preg_replace('/[*_#>`|]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }
}
