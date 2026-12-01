<?php

namespace App\Bible\Service;

/**
 * Les 66 livres de la Bible (canon protestant), dans l'ordre, avec leurs noms français (ceux de la Louis Segond) et les
 * abréviations courantes. Une seule liste pour la lecture, la recherche et la reconnaissance des références.
 *
 * Code = code des fichiers d'eBible.org (import : app:bible:import) ; slug = adresse /bible/{slug}/{chapitre}.
 */
final class BibleBooks
{
    /** code => [slug, nom, testament (AT|NT), abréviations et autres noms] */
    public const BOOKS = [
        'GEN' => ['genese', 'Genèse', 'AT', ['gn', 'gen']],
        'EXO' => ['exode', 'Exode', 'AT', ['ex', 'exo']],
        'LEV' => ['levitique', 'Lévitique', 'AT', ['lv', 'lev']],
        'NUM' => ['nombres', 'Nombres', 'AT', ['nb', 'nom']],
        'DEU' => ['deuteronome', 'Deutéronome', 'AT', ['dt', 'deut']],
        'JOS' => ['josue', 'Josué', 'AT', ['jos']],
        'JDG' => ['juges', 'Juges', 'AT', ['jg', 'jug']],
        'RUT' => ['ruth', 'Ruth', 'AT', ['rt', 'ru']],
        '1SA' => ['1-samuel', '1 Samuel', 'AT', ['1 s', '1 sa', '1 sam']],
        '2SA' => ['2-samuel', '2 Samuel', 'AT', ['2 s', '2 sa', '2 sam']],
        '1KI' => ['1-rois', '1 Rois', 'AT', ['1 r', '1 ro']],
        '2KI' => ['2-rois', '2 Rois', 'AT', ['2 r', '2 ro']],
        '1CH' => ['1-chroniques', '1 Chroniques', 'AT', ['1 ch', '1 chr']],
        '2CH' => ['2-chroniques', '2 Chroniques', 'AT', ['2 ch', '2 chr']],
        'EZR' => ['esdras', 'Esdras', 'AT', ['esd']],
        'NEH' => ['nehemie', 'Néhémie', 'AT', ['ne', 'neh']],
        'EST' => ['esther', 'Esther', 'AT', ['est']],
        'JOB' => ['job', 'Job', 'AT', ['jb']],
        'PSA' => ['psaumes', 'Psaumes', 'AT', ['ps', 'psaume', 'psa']],
        'PRO' => ['proverbes', 'Proverbes', 'AT', ['pr', 'pro', 'prov', 'proverbe']],
        'ECC' => ['ecclesiaste', 'Ecclésiaste', 'AT', ['ec', 'ecc', 'eccl', 'qo', 'qohelet']],
        'SOL' => ['cantique-des-cantiques', 'Cantique des cantiques', 'AT', ['ct', 'cant', 'cantique']],
        'ISA' => ['esaie', 'Ésaïe', 'AT', ['es', 'esa', 'is', 'isaie']],
        'JER' => ['jeremie', 'Jérémie', 'AT', ['jr', 'jer']],
        'LAM' => ['lamentations', 'Lamentations', 'AT', ['lm', 'lam']],
        'EZE' => ['ezechiel', 'Ézéchiel', 'AT', ['ez', 'eze', 'ezech']],
        'DAN' => ['daniel', 'Daniel', 'AT', ['dn', 'da', 'dan']],
        'HOS' => ['osee', 'Osée', 'AT', ['os']],
        'JOE' => ['joel', 'Joël', 'AT', ['jl', 'joe']],
        'AMO' => ['amos', 'Amos', 'AT', ['am']],
        'OBA' => ['abdias', 'Abdias', 'AT', ['ab', 'abd']],
        'JON' => ['jonas', 'Jonas', 'AT', ['jon']],
        'MIC' => ['michee', 'Michée', 'AT', ['mi', 'mic']],
        'NAH' => ['nahum', 'Nahum', 'AT', ['na', 'nah']],
        'HAB' => ['habacuc', 'Habacuc', 'AT', ['ha', 'hab']],
        'ZEP' => ['sophonie', 'Sophonie', 'AT', ['so', 'soph']],
        'HAG' => ['aggee', 'Aggée', 'AT', ['ag', 'agg']],
        'ZEC' => ['zacharie', 'Zacharie', 'AT', ['za', 'zac', 'zach']],
        'MAL' => ['malachie', 'Malachie', 'AT', ['ml', 'mal']],
        'MAT' => ['matthieu', 'Matthieu', 'NT', ['mt', 'mat', 'matt']],
        'MAR' => ['marc', 'Marc', 'NT', ['mc', 'mr']],
        'LUK' => ['luc', 'Luc', 'NT', ['lc', 'lu']],
        'JOH' => ['jean', 'Jean', 'NT', ['jn']],
        'ACT' => ['actes', 'Actes', 'NT', ['ac', 'act', 'actes des apotres']],
        'ROM' => ['romains', 'Romains', 'NT', ['rm', 'ro', 'rom']],
        '1CO' => ['1-corinthiens', '1 Corinthiens', 'NT', ['1 co', '1 cor']],
        '2CO' => ['2-corinthiens', '2 Corinthiens', 'NT', ['2 co', '2 cor']],
        'GAL' => ['galates', 'Galates', 'NT', ['ga', 'gal']],
        'EPH' => ['ephesiens', 'Éphésiens', 'NT', ['ep', 'eph']],
        'PHI' => ['philippiens', 'Philippiens', 'NT', ['ph', 'phil']],
        'COL' => ['colossiens', 'Colossiens', 'NT', ['col']],
        '1TH' => ['1-thessaloniciens', '1 Thessaloniciens', 'NT', ['1 th', '1 thess']],
        '2TH' => ['2-thessaloniciens', '2 Thessaloniciens', 'NT', ['2 th', '2 thess']],
        '1TI' => ['1-timothee', '1 Timothée', 'NT', ['1 tm', '1 ti', '1 tim']],
        '2TI' => ['2-timothee', '2 Timothée', 'NT', ['2 tm', '2 ti', '2 tim']],
        'TIT' => ['tite', 'Tite', 'NT', ['tt', 'tit']],
        'PHM' => ['philemon', 'Philémon', 'NT', ['phm']],
        'HEB' => ['hebreux', 'Hébreux', 'NT', ['he', 'heb']],
        'JAM' => ['jacques', 'Jacques', 'NT', ['jc', 'jq', 'ja']],
        '1PE' => ['1-pierre', '1 Pierre', 'NT', ['1 p', '1 pi', '1 pie']],
        '2PE' => ['2-pierre', '2 Pierre', 'NT', ['2 p', '2 pi', '2 pie']],
        '1JO' => ['1-jean', '1 Jean', 'NT', ['1 jn']],
        '2JO' => ['2-jean', '2 Jean', 'NT', ['2 jn']],
        '3JO' => ['3-jean', '3 Jean', 'NT', ['3 jn']],
        'JUD' => ['jude', 'Jude', 'NT', ['jd']],
        'REV' => ['apocalypse', 'Apocalypse', 'NT', ['ap', 'apo', 'apoc']],
    ];

    /** Livres d'un seul chapitre : « Jude 3 » désigne le verset 3. */
    public const SINGLE_CHAPTER = ['OBA', 'PHM', '2JO', '3JO', 'JUD'];

    /**
     * Livres dont le nom est aussi un prénom ou un mot courant : dans un texte, « Marc 2 » sans verset n'est pas
     * transformé en lien (« Marc 2:17 » l'est).
     */
    public const AMBIGUOUS = ['JOH', 'MAR', 'LUK', 'MAT', 'JAM', 'JUD', 'RUT', 'JOB', 'DAN', 'EST', 'JON', 'TIT', 'AMO',
        'JOE', 'MIC', 'HOS', 'OBA', 'NAH', 'ZEC', 'MAL', 'PHM'];

    /** @var array<string, string>|null nom ou abréviation repliés => code */
    private static ?array $lookup = null;

    public static function bySlug(string $slug): ?string
    {
        foreach (self::BOOKS as $code => $b) {
            if ($b[0] === $slug) {
                return $code;
            }
        }

        return null;
    }

    public static function slug(string $code): string
    {
        return self::BOOKS[$code][0];
    }

    public static function name(string $code): string
    {
        return self::BOOKS[$code][1];
    }

    /** « Psaume 23 » plutôt que « Psaumes 23 ». */
    public static function chapterLabel(string $code, int $chapter): string
    {
        return ('PSA' === $code ? 'Psaume' : self::name($code)).' '.$chapter;
    }

    /** Code du livre pour un nom ou une abréviation française (« Jean », « 1 Co », « 1re Corinthiens », « Ésaïe »…). */
    public static function find(string $name): ?string
    {
        if (null === self::$lookup) {
            self::$lookup = [];
            foreach (self::BOOKS as $code => $b) {
                foreach ([$b[1], $b[0], ...$b[3]] as $alias) {
                    self::$lookup[self::fold($alias)] = $code;
                }
            }
        }

        return self::$lookup[self::fold($name)] ?? null;
    }

    /** Minuscules, sans accents ni ponctuation ; « 1re », « 1er », « 2e » deviennent « 1 », « 2 ». */
    public static function fold(string $s): string
    {
        $s = self::plain($s);
        $s = preg_replace('/^([123])\s*(?:(?:re|ere|er|eme|e)\b\.?)?\s*/', '$1 ', trim($s)) ?? $s;

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s) ?? $s);
    }

    /** Texte en minuscules sans accents (pour comparer et chercher). */
    public static function plain(string $s): string
    {
        $s = mb_strtolower(str_replace(['œ', 'Œ', 'æ', 'Æ'], ['oe', 'oe', 'ae', 'ae'], $s));

        return strtr(\Normalizer::normalize($s, \Normalizer::FORM_D) ?: $s, self::stripMarks());
    }

    /** @return array<string, string> */
    private static function stripMarks(): array
    {
        static $map = null;
        if (null === $map) {
            $map = [];
            foreach (range(0x0300, 0x036F) as $cp) {
                $map[mb_chr($cp)] = '';
            }
        }

        return $map;
    }
}
