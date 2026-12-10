<?php

namespace App\Tests\Shared\Security;

use PHPUnit\Framework\TestCase;

/**
 * Garde-fou (10/12/2026, audit) : `|raw` affiche du HTML sans l'échapper. Chaque usage est relu et justifié ici ;
 * un nouvel usage fait échouer ce test tant qu'il n'a pas été vérifié et ajouté à la liste (jamais pour un texte saisi
 * par un membre sans nettoyage).
 */
final class RawOutputGuardTest extends TestCase
{
    /** Gabarit => nombre d'usages autorisés, avec la raison. */
    private const ALLOWED = [
        // Icônes écrites dans le gabarit lui-même
        'journal/index.html.twig' => 1,
        'organisation/start.html.twig' => 1,
        'plan_de_vie/visualize.html.twig' => 5,
        // Attributs Alpine fixes écrits dans le gabarit
        'livres/_shelves_picker.html.twig' => 4,
        // Livre et documents : Markdown converti côté serveur à partir de fichiers du dépôt
        'methode/chapter.html.twig' => 2,
        'methode/_panel.html.twig' => 1,
        'admin/doc.html.twig' => 1,
        'academie/admin/export/course.pdf.twig' => 1,
        // E-mails : Parsedown en mode sûr, valeurs échappées (EmailText::html) ; verset rendu par Twig
        'notification/email/custom.html.twig' => 1,
        'notification/email/onboarding/_base.html.twig' => 1,
    ];

    public function testEveryRawOutputIsReviewed(): void
    {
        $root = \dirname(__DIR__, 3).'/templates/';
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            $count = preg_match_all('/\|\s*raw\b/', $source) + preg_match_all('/\{%-?\s*autoescape\s+false/', $source);
            if ($count > 0) {
                $found[substr($file->getPathname(), \strlen($root))] = $count;
            }
        }
        ksort($found);
        $allowed = self::ALLOWED;
        ksort($allowed);

        $this->assertSame($allowed, $found, 'Un affichage sans échappement (|raw) a été ajouté ou retiré : vérifiez d\'où vient le texte, puis mettez à jour RawOutputGuardTest::ALLOWED.');
    }
}
