<?php

namespace App\Bible\Command;

use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Convertit un fichier « un verset par ligne » d'eBible.org (archive {id}_vpl.zip, fichier {id}_vpl.txt) en fichiers
 * content/bible/{traduction}/{CODE}.json, versionnés et déployés avec le site.
 *
 *   php bin/console app:bible:import lsg chemin/fraLSG_vpl.txt
 *   php bin/console app:bible:import darby chemin/frajnd_vpl.txt
 *
 * Nettoyage : espaces en trop ; Darby : retire « * » (début de paragraphe) et les signes ✶ ✝ (nom hébreu de Dieu,
 * expliqués en note dans l'édition imprimée) ; versets vides ignorés ; coquilles connues corrigées (CORRECTIONS).
 */
#[AsCommand(name: 'app:bible:import', description: 'Importe une traduction de la Bible (fichier VPL d\'eBible.org)')]
final class ImportBibleCommand extends Command
{
    /** traduction => [référence => [texte fautif, texte corrigé]] (vérifié sur une édition imprimée) */
    public const CORRECTIONS = [
        'lsg' => ['GEN 12:1' => ['Vat’en', 'Va-t’en']],
    ];

    public function __construct(#[Autowire('%kernel.project_dir%/content/bible')] private readonly string $dir)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('traduction', InputArgument::REQUIRED, 'Code : '.implode(', ', array_keys(BibleLibrary::TRANSLATIONS)))
            ->addArgument('fichier', InputArgument::REQUIRED, 'Fichier {id}_vpl.txt');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $translation = (string) $input->getArgument('traduction');
        $file = (string) $input->getArgument('fichier');
        if (!BibleLibrary::isTranslation($translation)) {
            $io->error('Traduction inconnue. Ajoutez-la d\'abord dans BibleLibrary::TRANSLATIONS.');

            return Command::FAILURE;
        }
        if (!is_file($file)) {
            $io->error('Fichier introuvable.');

            return Command::FAILURE;
        }

        $books = [];
        $count = 0;
        $fixed = 0;
        foreach (file($file, \FILE_IGNORE_NEW_LINES) ?: [] as $n => $line) {
            if (!preg_match('/^([1-3A-Z]{3}) (\d+):(\d+) ?(.*)$/u', $line, $m)) {
                $io->error('Ligne '.($n + 1).' illisible.');

                return Command::FAILURE;
            }
            if (!isset(BibleBooks::BOOKS[$m[1]])) {
                $io->error('Livre inconnu : '.$m[1]);

                return Command::FAILURE;
            }
            $text = $this->clean($translation, $m[4]);
            if ($fix = self::CORRECTIONS[$translation][$m[1].' '.$m[2].':'.$m[3]] ?? null) {
                $text = str_replace($fix[0], $fix[1], $text, $done);
                $fixed += $done;
            }
            if ('' === $text) {
                continue;
            }
            $books[$m[1]][(int) $m[2]][(int) $m[3]] = $text;
            ++$count;
        }
        if (\count($books) !== \count(BibleBooks::BOOKS)) {
            $io->error('Il manque des livres : '.implode(', ', array_diff(array_keys(BibleBooks::BOOKS), array_keys($books))));

            return Command::FAILURE;
        }

        $target = $this->dir.'/'.$translation;
        if (!is_dir($target)) {
            mkdir($target, 0775, true);
        }
        foreach ($books as $code => $chapters) {
            file_put_contents($target.'/'.$code.'.json', json_encode(['book' => $code, 'chapters' => $chapters], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)."\n");
        }
        $io->success(\sprintf('%s : %d livres, %d chapitres, %d versets ; %d correction(s).', BibleLibrary::TRANSLATIONS[$translation][0],
            \count($books), array_sum(array_map('count', $books)), $count, $fixed));

        return Command::SUCCESS;
    }

    private function clean(string $translation, string $text): string
    {
        if ('darby' === $translation) {
            $text = str_replace(['✶', '✝'], '', $text);
            $text = preg_replace('/(^|\s)\*+(?=\S)/u', '$1', ltrim($text, '* ')) ?? $text;
        }

        return trim(preg_replace('/[ \t]+/u', ' ', $text) ?? $text);
    }
}
