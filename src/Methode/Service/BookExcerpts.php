<?php

namespace App\Methode\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le livre KIINI, source unique (04/12/2026, décision du fondateur) : l'application prend certains textes de méthode
 * directement dans le livre au lieu de les recopier.
 *
 * Dans le manuscrit, un passage est entouré de deux balises invisibles à la lecture et à l'impression :
 *
 *     <!-- extrait: equation-du-but -->
 *     > **À ce jour, je discerne que Dieu m'a fait pour \[ACTION\] afin que \[CHANGEMENT\].**
 *     <!-- /extrait -->
 *
 * `app:livre:sync` relève ces extraits dans `content/livre/extraits.json` (texte sans mise en forme) et s'arrête si un
 * extrait de REQUIRED manque : un changement du livre ne casse jamais l'application en silence.
 * Les extraits gardent le tutoiement du livre ; le texte de l'application autour reste au vouvoiement.
 */
final class BookExcerpts
{
    /** Extraits utilisés par l'application => où (pour le message d'erreur de la synchronisation). */
    public const REQUIRED = [
        'equation-du-but' => 'vitrine, assistant du Plan de Vie, feedback nourricier, schéma « L\'Équation du But » (doit garder [ACTION] et [CHANGEMENT])',
    ];
    public const FILE = 'extraits.json';

    /** Directive d'une leçon de l'Académie : une ligne seule `[[livre:cle]]` affiche le passage du livre (étape 2, 04/12/2026). */
    public const DIRECTIVE = '/^[ \t]*\[\[livre:([a-z0-9-]+)\]\][ \t]*$/mu';

    /** @var array<string, array{text: string, markdown?: string, chapter: string}>|null */
    private ?array $all = null;

    public function __construct(#[Autowire('%kernel.project_dir%/content/livre')] private readonly string $dir)
    {
    }

    /** Texte de l'extrait, sans mise en forme. */
    public function get(string $key): string
    {
        $this->all ??= self::read($this->dir.'/'.self::FILE);
        if (!isset($this->all[$key])) {
            throw new \OutOfBoundsException("Extrait du livre introuvable : $key (lancer app:livre:sync)");
        }

        return $this->all[$key]['text'];
    }

    /** Passage tel qu'il est écrit dans le livre (Markdown), ou null s'il n'existe pas (ou plus). */
    public function markdown(string $key): ?string
    {
        $this->all ??= self::read($this->dir.'/'.self::FILE);

        return $this->all[$key]['markdown'] ?? null;
    }

    /** Chapitre d'où vient le passage (« Chapitre 4 : … »), ou null. */
    public function chapter(string $key): ?string
    {
        $this->all ??= self::read($this->dir.'/'.self::FILE);

        return $this->all[$key]['chapter'] ?? null;
    }

    /**
     * Remplace chaque ligne `[[livre:cle]]` d'un texte de leçon par le passage du livre. Un passage introuvable
     * (livre modifié sans synchronisation) laisse la ligne vide plutôt que d'afficher un code.
     */
    public function expand(string $markdown): string
    {
        if (!str_contains($markdown, '[[livre:')) {
            return $markdown;
        }

        return (string) preg_replace_callback(self::DIRECTIVE, fn (array $m): string => $this->markdown($m[1]) ?? '', $markdown);
    }

    /** @return list<string> clés citées par des textes (leçons) */
    public static function keysIn(string $text): array
    {
        preg_match_all(self::DIRECTIVE, $text, $m);

        return array_values(array_unique($m[1]));
    }

    /**
     * L'Équation du But découpée autour de ses deux blancs, pour que l'application les remplisse :
     * « À ce jour, je discerne que Dieu m'a fait pour » [action] « afin que » [changement] « . ».
     *
     * @return array{avant: string, milieu: string, fin: string}
     */
    public function equation(): array
    {
        $parts = self::splitEquation($this->get('equation-du-but'));
        if (null === $parts) {
            throw new \UnexpectedValueException('L\'Équation du But du livre doit garder [ACTION] et [CHANGEMENT].');
        }

        return $parts;
    }

    /** L'Équation du But en une ligne, blancs écrits « [action] » et « [changement] » comme dans l'application. */
    public function equationLine(): string
    {
        $e = $this->equation();

        return $e['avant'].' [action] '.$e['milieu'].' [changement]'.$e['fin'];
    }

    /** @return array{avant: string, milieu: string, fin: string}|null */
    public static function splitEquation(string $text): ?array
    {
        if (!preg_match('/^(.+?)\s*\[ACTION\]\s*(.+?)\s*\[CHANGEMENT\]\s*(.*)$/u', $text, $m)) {
            return null;
        }

        return ['avant' => trim($m[1]), 'milieu' => trim($m[2]), 'fin' => trim($m[3])];
    }

    /**
     * Relève les extraits d'un manuscrit.
     *
     * @return array<string, array{text: string, chapter: string}>
     *
     * @throws \UnexpectedValueException balise mal fermée ou extrait en double (message prêt à afficher)
     */
    public static function extract(string $manuscript): array
    {
        $out = [];
        $chapter = '';
        $open = null;
        $buffer = [];
        foreach (preg_split('/\R/', $manuscript) as $n => $line) {
            if (preg_match('/^##\s+(.+)$/u', $line, $m)) {
                $chapter = trim($m[1]);
            }
            if (preg_match('/^\s*<!--\s*extrait:\s*([a-z0-9-]+)\s*-->\s*$/u', $line, $m)) {
                if (null !== $open) {
                    throw new \UnexpectedValueException(sprintf('Extrait « %s » ouvert ligne %d avant la fin de « %s ».', $m[1], $n + 1, $open));
                }
                if (isset($out[$m[1]])) {
                    throw new \UnexpectedValueException(sprintf('Extrait « %s » en double (ligne %d).', $m[1], $n + 1));
                }
                $open = $m[1];
                $buffer = [];
                continue;
            }
            if (preg_match('/^\s*<!--\s*\/extrait\s*-->\s*$/u', $line)) {
                if (null === $open) {
                    throw new \UnexpectedValueException(sprintf('Fin d\'extrait sans début (ligne %d).', $n + 1));
                }
                $out[$open] = ['text' => self::plain(implode("\n", $buffer)), 'markdown' => trim(implode("\n", array_map('rtrim', $buffer))), 'chapter' => $chapter];
                $open = null;
                continue;
            }
            if (null !== $open) {
                $buffer[] = $line;
            }
        }
        if (null !== $open) {
            throw new \UnexpectedValueException(sprintf('Extrait « %s » jamais fermé (<!-- /extrait -->).', $open));
        }

        return $out;
    }

    /**
     * @param array<string, string> $usedBy autres extraits utilisés : clé => où (leçons de l'Académie)
     *
     * @return list<string> problèmes des extraits utilisés par l'application (vide si tout va bien)
     */
    public static function problems(array $excerpts, array $usedBy = []): array
    {
        $problems = [];
        foreach (self::REQUIRED + $usedBy as $key => $where) {
            if (!isset($excerpts[$key]) || '' === $excerpts[$key]['text']) {
                $problems[] = "Extrait « $key » absent du livre ; l'application s'en sert : $where.";
            }
        }
        if (isset($excerpts['equation-du-but']) && null === self::splitEquation($excerpts['equation-du-but']['text'])) {
            $problems[] = 'L\'extrait « equation-du-but » doit garder [ACTION] et [CHANGEMENT] : l\'application remplit ces deux blancs.';
        }

        return $problems;
    }

    /** Retire les balises des extraits d'un chapitre affiché (elles ne sont pas destinées aux lecteurs). */
    public static function stripMarkers(string $markdown): string
    {
        return (string) preg_replace('/^[ \t]*<!--\s*\/?extrait(:[^>]*)?\s*-->[ \t]*\R?/mu', '', $markdown);
    }

    /** Texte sans mise en forme Markdown : citation, gras, italique, échappements. */
    private static function plain(string $markdown): string
    {
        $text = preg_replace('/^\s*>\s?/mu', '', $markdown);
        $text = str_replace(['**', '\\[', '\\]', '\\'], ['', '[', ']', ''], (string) $text);
        $text = preg_replace('/(?<![\p{L}\d])_(.+?)_(?![\p{L}\d])|(?<!\*)\*(?!\*)(.+?)\*/u', '$1$2', $text);

        return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
    }

    /** @return array<string, array{text: string, chapter: string}> */
    private static function read(string $file): array
    {
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return \is_array($data) ? $data : [];
    }
}
