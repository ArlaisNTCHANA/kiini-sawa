<?php

namespace App\Bible\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le texte de la Bible, lu dans des fichiers versionnés (content/bible/{traduction}/{CODE}.json), sans base de données.
 * Les fichiers viennent d'eBible.org (domaine public) par la commande app:bible:import.
 *
 * Chaque traduction garde sa propre numérotation : la Darby (révision 2024) suit la Bible hébraïque à quelques endroits
 * (Malachie 3:19-24 = Malachie 4 dans la Segond, 1 Chroniques 5-6, etc.).
 *
 * La recherche de mots lit un index replié (minuscules, sans accents) construit au premier usage dans le cache.
 */
final class BibleLibrary
{
    public const DEFAULT = 'lsg';

    /** code => [nom, nom court, description, licence, langue] */
    public const TRANSLATIONS = [
        'lsg' => ['Louis Segond 1910', 'Segond', 'La traduction la plus lue dans les Églises protestantes francophones.', 'Domaine public', 'fr'],
        'darby' => ['Darby', 'Darby', 'Traduction de John Nelson Darby (1885), révision 2024 de Bibles et Publications Chrétiennes. Très proche du texte original.', 'Domaine public', 'fr'],
        'bsb' => ['Berean Standard Bible', 'BSB', 'Traduction anglaise moderne (2016-2022), mise dans le domaine public en 2023.', 'Domaine public', 'en'],
        'web' => ['World English Bible', 'WEB', 'Traduction anglaise moderne. « World English Bible » est une marque d\'eBible.org : le texte est repris sans aucune modification.', 'Domaine public', 'en'],
    ];

    public const SEARCH_LIMIT = 200;

    /** @var array<string, array<int, array<int, string>>> */
    private array $books = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%/content/bible')] private readonly string $dir,
        #[Autowire('%kernel.cache_dir%/bible')] private readonly string $cacheDir,
    ) {
    }

    public static function isTranslation(string $code): bool
    {
        return isset(self::TRANSLATIONS[$code]);
    }

    /** @return array<int, array<int, string>> chapitre => verset => texte */
    public function book(string $translation, string $code): array
    {
        $key = $translation.'/'.$code;
        if (!isset($this->books[$key])) {
            $file = $this->dir.'/'.$translation.'/'.$code.'.json';
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            $this->books[$key] = [];
            foreach ((array) ($data['chapters'] ?? []) as $chapter => $verses) {
                foreach ((array) $verses as $verse => $text) {
                    $this->books[$key][(int) $chapter][(int) $verse] = (string) $text;
                }
            }
        }

        return $this->books[$key];
    }

    public function chapterCount(string $code, string $translation = self::DEFAULT): int
    {
        return \count($this->book($translation, $code));
    }

    /** @return array<int, string> verset => texte (vide si le chapitre n'existe pas) */
    public function chapter(string $translation, string $code, int $chapter): array
    {
        return $this->book($translation, $code)[$chapter] ?? [];
    }

    /** @return array<int, string> les versets du passage, dans la traduction demandée */
    public function passage(BibleReference $ref, string $translation = self::DEFAULT): array
    {
        $verses = $this->chapter($translation, $ref->book, $ref->chapter);
        if (null === $ref->verseStart) {
            return $verses;
        }

        return array_filter($verses, fn (int $v) => $ref->contains($v), \ARRAY_FILTER_USE_KEY);
    }

    /**
     * Versets contenant tous les mots cherchés (début de mot, sans tenir compte des accents ni des majuscules).
     *
     * @return array{total: int, results: list<array{book: string, chapter: int, verse: int, text: string}>}
     */
    public function search(string $query, string $translation = self::DEFAULT, int $limit = self::SEARCH_LIMIT): array
    {
        $words = array_values(array_filter(explode(' ', BibleBooks::fold($query)), fn ($w) => mb_strlen($w) >= 2));
        if (!$words) {
            return ['total' => 0, 'results' => []];
        }
        $total = 0;
        $results = [];
        foreach ($this->index($translation) as $line) {
            [$code, $chapter, $verse, $plain] = explode('|', $line, 4);
            foreach ($words as $w) {
                if (!str_contains($plain, ' '.$w)) {
                    continue 2;
                }
            }
            ++$total;
            if (\count($results) < $limit) {
                $results[] = ['book' => $code, 'chapter' => (int) $chapter, 'verse' => (int) $verse,
                    'text' => $this->chapter($translation, $code, (int) $chapter)[(int) $verse] ?? ''];
            }
        }

        return ['total' => $total, 'results' => $results];
    }

    /**
     * Plan de la Bible pour le sélecteur livre → chapitre → verset : pour chaque livre, le dernier numéro de verset de
     * chaque chapitre. Gardé dans le cache (sinon il faudrait lire les 66 fichiers à chaque page).
     *
     * @return array<string, list<int>> code => [dernier verset du chapitre 1, du chapitre 2…]
     */
    public function outline(string $translation = self::DEFAULT): array
    {
        $file = $this->cacheDir.'/'.$translation.'.outline.json';
        if (is_file($file) && \is_array($data = json_decode((string) file_get_contents($file), true))) {
            return $data;
        }
        $outline = [];
        foreach (array_keys(BibleBooks::BOOKS) as $code) {
            $outline[$code] = array_values(array_map(fn (array $verses) => $verses ? max(array_keys($verses)) : 0, $this->book($translation, $code)));
        }
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
        @file_put_contents($file.'.tmp', json_encode($outline));
        @rename($file.'.tmp', $file);

        return $outline;
    }

    /**
     * La traduction entière en un fichier, pour la garder sur l'appareil (lecture hors ligne) :
     * {t, name, lang, version, books: {CODE: [{verset: texte}, …chapitres]}}. Construit une fois dans le cache.
     *
     * @return array{path: string, version: string}
     */
    public function offlineFile(string $translation): array
    {
        $file = $this->cacheDir.'/'.$translation.'.offline.json';
        $versionFile = $file.'.version';
        if (!is_file($file) || !is_file($versionFile)) {
            $books = [];
            foreach (array_keys(BibleBooks::BOOKS) as $code) {
                $books[$code] = array_values(array_map(fn (array $verses) => (object) $verses, $this->book($translation, $code)));
            }
            $body = json_encode(['books' => $books], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
            $version = substr(md5((string) $body), 0, 10);
            $t = self::TRANSLATIONS[$translation];
            $json = json_encode(['t' => $translation, 'name' => $t[0], 'lang' => $t[4], 'version' => $version], \JSON_UNESCAPED_UNICODE);
            if (!is_dir($this->cacheDir)) {
                @mkdir($this->cacheDir, 0775, true);
            }
            file_put_contents($file.'.tmp', substr((string) $json, 0, -1).','.substr((string) $body, 1));
            rename($file.'.tmp', $file);
            file_put_contents($versionFile, $version);
        }

        return ['path' => $file, 'version' => trim((string) file_get_contents($versionFile))];
    }

    /** @return list<string> « CODE|chapitre|verset| texte replié » */
    private function index(string $translation): array
    {
        $file = $this->cacheDir.'/'.$translation.'.idx';
        if (!is_file($file)) {
            $lines = [];
            foreach (array_keys(BibleBooks::BOOKS) as $code) {
                foreach ($this->book($translation, $code) as $chapter => $verses) {
                    foreach ($verses as $verse => $text) {
                        $lines[] = $code.'|'.$chapter.'|'.$verse.'| '.BibleBooks::fold($text);
                    }
                }
            }
            if (!is_dir($this->cacheDir)) {
                @mkdir($this->cacheDir, 0775, true);
            }
            @file_put_contents($file.'.tmp', implode("\n", $lines));
            @rename($file.'.tmp', $file);

            return $lines;
        }

        return explode("\n", (string) file_get_contents($file));
    }
}
