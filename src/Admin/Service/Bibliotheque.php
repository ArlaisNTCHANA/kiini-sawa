<?php

namespace App\Admin\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Bibliothèque des documents KIINI (08/12/2026, demande du fondateur) : le livre, les présentations et les manuels,
 * rangés comme sur son Mac (`livre-et-ressources/bibliotheque/`) : un dossier par thème (Livre KIINI, puis un par
 * parcours), et dans chaque thème les mêmes sept supports. Chaque fichier porte sa date à la fin de son nom
 * (`Master_Class_2026-12-08.pptx`) : la plus récente est la version en cours, les autres forment l'historique.
 *
 * Chaque document peut avoir une description (08/12/2026) : un petit fichier `<nom de base>.description.txt` rangé à
 * côté de lui (`Master_Class.description.txt`), valable pour toutes ses versions et absent de la liste des fichiers.
 * Un fichier par document, pour que l'envoi depuis le Mac (qui n'ajoute que ce qui manque) apporte les descriptions
 * des nouveaux documents sans jamais écraser une description corrigée en ligne.
 *
 * Pas de base de données : le dossier est la seule source (hors de public/, et hors de l'envoi du site, qui exclut var/).
 * Les noms venus de l'URL ne servent jamais à construire un chemin : on les cherche dans ce qui existe vraiment.
 */
final class Bibliotheque
{
    public const SUPPORTS = ['1 Livre', '2 Lunch & Learn', '3 Master Class', '4 Formation', '5 Manuel de l\'apprenant', '6 Guide de l\'animateur', '7 Coaching'];

    public const DESCRIPTION_SUFFIX = '.description.txt';
    public const DESCRIPTION_MAX = 1000;

    /** Formats acceptés à l'envoi. */
    public const EXTENSIONS = ['pdf', 'docx', 'doc', 'pptx', 'ppt', 'key', 'xlsx', 'odt', 'odp', 'png', 'jpg', 'jpeg', 'mp4', 'mp3', 'm4a', 'zip', 'md', 'txt'];

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/bibliotheque')]
        private readonly string $root,
    ) {
    }

    public function root(): string
    {
        return $this->root;
    }

    public static function slug(string $name): string
    {
        return strtolower((string) (new AsciiSlugger('fr'))->slug($name));
    }

    /** @return list<array{name: string, slug: string, count: int, latest: ?\DateTimeImmutable}> */
    public function themes(): array
    {
        $out = [];
        foreach ($this->dirs($this->root) as $name) {
            $files = array_merge(...array_map(fn ($s) => $s['files'], $this->supports($name)) ?: [[]]);
            $dates = array_filter(array_column($files, 'date'));
            $out[] = ['name' => $name, 'slug' => self::slug($name), 'count' => \count($files), 'latest' => $dates ? max($dates) : null];
        }
        // Le livre KIINI d'abord, puis les parcours dans l'ordre alphabétique
        usort($out, fn ($a, $b) => [!str_starts_with($a['name'], 'Livre'), $a['name']] <=> [!str_starts_with($b['name'], 'Livre'), $b['name']]);

        return $out;
    }

    public function themeName(string $slug): ?string
    {
        foreach ($this->dirs($this->root) as $name) {
            if (self::slug($name) === $slug) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Les supports d'un thème, avec leurs fichiers du plus récent au plus ancien.
     *
     * @return list<array{name: string, slug: string, files: list<array>}>
     */
    public function supports(string $theme): array
    {
        $dir = $this->root.'/'.$theme;
        $names = array_values(array_unique(array_merge(self::SUPPORTS, $this->dirs($dir))));
        sort($names, \SORT_NATURAL);
        $out = [];
        foreach ($names as $support) {
            $files = [];
            foreach ($this->entries($dir.'/'.$support, false) as $file) {
                $path = $dir.'/'.$support.'/'.$file;
                $files[] = self::describe($file) + ['size' => filesize($path), 'support' => $support];
            }
            usort($files, fn ($a, $b) => [$b['date'], $b['name']] <=> [$a['date'], $a['name']]);
            // La version en cours : le fichier le plus récent de chaque document (même nom de base, même format)
            $seen = [];
            foreach ($files as &$f) {
                $key = $f['base'].'.'.$f['ext'];
                $f['current'] = !isset($seen[$key]);
                $seen[$key] = true;
            }
            unset($f);
            // La description s'affiche une fois par document, sous sa version en cours la plus récente (PDF et Word d'un même livre : une seule fois)
            $described = [];
            foreach ($files as &$f) {
                $f['description'] = null;
                $f['describable'] = $f['current'] && !isset($described[$f['base']]);
                if ($f['describable']) {
                    $described[$f['base']] = true;
                    $f['description'] = $this->readDescription($dir.'/'.$support, $f['base']);
                }
            }
            unset($f);
            $out[] = ['name' => $support, 'slug' => self::slug($support), 'files' => $files];
        }

        return $out;
    }

    /** Chemin d'un fichier existant, ou null : les trois noms doivent exister tels quels dans le dossier. */
    public function path(string $themeSlug, string $supportSlug, string $file): ?string
    {
        $theme = $this->themeName($themeSlug);
        if (null === $theme) {
            return null;
        }
        foreach ($this->dirs($this->root.'/'.$theme) as $support) {
            if (self::slug($support) === $supportSlug && \in_array($file, $this->entries($this->root.'/'.$theme.'/'.$support, false), true)) {
                return $this->root.'/'.$theme.'/'.$support.'/'.$file;
            }
        }

        return null;
    }

    /** Crée un thème (un nouveau parcours) avec ses sept supports. */
    public function createTheme(string $name): string
    {
        $name = trim(preg_replace('/[\/\\\\:*?"<>|\x00-\x1F]+/u', ' ', $name) ?? '');
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ('' === $name || '.' === $name[0] || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException('Nom de thème non valide.');
        }
        foreach (self::SUPPORTS as $support) {
            if (!is_dir($this->root.'/'.$name.'/'.$support)) {
                mkdir($this->root.'/'.$name.'/'.$support, 0775, true);
            }
        }

        return $name;
    }

    /**
     * Écrit (ou efface, si le texte est vide) la description d'un document. Le nom de base doit être celui d'un fichier
     * qui existe vraiment dans ce support : il ne sert jamais à lui seul à construire un chemin.
     */
    public function saveDescription(string $themeSlug, string $supportSlug, string $base, string $text): void
    {
        $dir = $this->supportDir($themeSlug, $supportSlug) ?? throw new \InvalidArgumentException('Dossier inconnu.');
        $bases = array_map(fn ($f) => self::describe($f)['base'], $this->entries($dir, false));
        if (!\in_array($base, $bases, true)) {
            throw new \InvalidArgumentException('Document inconnu.');
        }
        $this->writeDescription($dir, $base, $text);
    }

    /** Range un fichier envoyé dans un support : son nom est nettoyé et reçoit la date du jour s'il n'en a pas. */
    public function store(string $themeSlug, string $supportSlug, UploadedFile $upload, string $description = ''): string
    {
        $theme = $this->themeName($themeSlug) ?? throw new \InvalidArgumentException('Thème inconnu.');
        $support = null;
        foreach (array_unique(array_merge(self::SUPPORTS, $this->dirs($this->root.'/'.$theme))) as $s) {
            if (self::slug($s) === $supportSlug) {
                $support = $s;
            }
        }
        if (null === $support) {
            throw new \InvalidArgumentException('Support inconnu.');
        }
        $ext = strtolower(pathinfo($upload->getClientOriginalName(), \PATHINFO_EXTENSION));
        if (!\in_array($ext, self::EXTENSIONS, true)) {
            throw new \InvalidArgumentException('Format non accepté : '.($ext ?: 'sans extension').'.');
        }
        $base = pathinfo($upload->getClientOriginalName(), \PATHINFO_FILENAME);
        // La date déjà présente à la fin du nom est gardée telle quelle (le nettoyage changerait ses tirets en « _ »)
        $date = date('Y-m-d');
        if (preg_match('/^(.*?)[_ -](\d{4}-\d{2}-\d{2})$/', $base, $m) && \DateTimeImmutable::createFromFormat('!Y-m-d', $m[2])) {
            [$base, $date] = [$m[1], $m[2]];
        }
        $base = (string) (new AsciiSlugger('fr'))->slug($base, '_');
        $base = mb_substr($base ?: 'document', 0, 80).'_'.$date;
        $dir = $this->root.'/'.$theme.'/'.$support;
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = $base.'.'.$ext;
        for ($i = 2; file_exists($dir.'/'.$name); ++$i) {
            $name = $base.'-'.$i.'.'.$ext;
        }
        $upload->move($dir, $name);
        if ('' !== trim($description)) {
            $this->writeDescription($dir, self::describe($name)['base'], $description);
        }

        return $name;
    }

    /** Un ZIP du kit : la version en cours de chaque document du thème, rangée par support. */
    public function zip(string $themeSlug): ?string
    {
        $theme = $this->themeName($themeSlug);
        if (null === $theme) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'kit');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($this->supports($theme) as $support) {
            foreach ($support['files'] as $f) {
                if ($f['current']) {
                    $zip->addFile($this->root.'/'.$theme.'/'.$support['name'].'/'.$f['name'], $theme.'/'.$support['name'].'/'.$f['name']);
                }
            }
        }
        $zip->close();

        return $tmp;
    }

    /** Nom, nom de base sans date, date et format d'un fichier. */
    public static function describe(string $file): array
    {
        $ext = strtolower(pathinfo($file, \PATHINFO_EXTENSION));
        $stem = pathinfo($file, \PATHINFO_FILENAME);
        $date = null;
        if (preg_match('/^(.*?)[_ -](\d{4}-\d{2}-\d{2})(?:-\d+)?$/', $stem, $m)) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $m[2]) ?: null;
            $stem = $m[1];
        }

        return ['name' => $file, 'base' => $stem, 'label' => str_replace('_', ' ', $stem), 'date' => $date, 'ext' => $ext];
    }

    /** Dossier réel d'un support, retrouvé par son slug parmi ceux qui existent. */
    private function supportDir(string $themeSlug, string $supportSlug): ?string
    {
        $theme = $this->themeName($themeSlug);
        if (null === $theme) {
            return null;
        }
        foreach ($this->dirs($this->root.'/'.$theme) as $support) {
            if (self::slug($support) === $supportSlug) {
                return $this->root.'/'.$theme.'/'.$support;
            }
        }

        return null;
    }

    private function readDescription(string $dir, string $base): ?string
    {
        $path = $dir.'/'.$base.self::DESCRIPTION_SUFFIX;
        if (!is_file($path)) {
            return null;
        }
        $text = trim((string) file_get_contents($path));

        return '' === $text ? null : $text;
    }

    private function writeDescription(string $dir, string $base, string $text): void
    {
        $text = trim(str_replace("\r\n", "\n", $text));
        if (mb_strlen($text) > self::DESCRIPTION_MAX) {
            throw new \InvalidArgumentException(sprintf('La description dépasse %d caractères.', self::DESCRIPTION_MAX));
        }
        $path = $dir.'/'.$base.self::DESCRIPTION_SUFFIX;
        if ('' === $text) {
            if (is_file($path)) {
                unlink($path);
            }

            return;
        }
        file_put_contents($path, $text."\n");
    }

    /** @return list<string> */
    private function dirs(string $dir): array
    {
        return $this->entries($dir, true);
    }

    /** @return list<string> */
    private function entries(string $dir, bool $dirs): array
    {
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (scandir($dir) ?: [] as $e) {
            if ('.' === $e[0] || ($dirs !== is_dir($dir.'/'.$e))) {
                continue;
            }
            if (!$dirs && (\in_array($e, ['LISEZ-MOI.md', 'Thumbs.db'], true) || str_ends_with($e, self::DESCRIPTION_SUFFIX))) {
                continue;
            }
            $out[] = $e;
        }
        sort($out, \SORT_NATURAL);

        return $out;
    }
}
