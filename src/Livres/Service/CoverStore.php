<?php

namespace App\Livres\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Vignettes de couverture copiées sur notre serveur (le site refuse les images venues d'ailleurs, CSP).
 * Rangées dans `var/couvertures/` (hors du dossier public, que le déploiement ne touche pas) et servies par
 * LivresController::cover aux seuls membres connectés. Ce sont des couvertures publiques (bases ouvertes), partagées
 * entre les membres qui ont le même livre : le nom de fichier est l'empreinte du contenu.
 */
final class CoverStore
{
    public const MAX_BYTES = 400_000;
    private const TYPES = [\IMAGETYPE_JPEG => 'jpg', \IMAGETYPE_PNG => 'png', \IMAGETYPE_WEBP => 'webp'];

    public function __construct(#[Autowire('%kernel.project_dir%/var/couvertures')] private readonly string $dir)
    {
    }

    /** Garde une image (JPEG, PNG ou WebP, petite) ; renvoie son nom de fichier, ou null si ce n'en est pas une. */
    public function save(string $bytes): ?string
    {
        if ('' === $bytes || \strlen($bytes) > self::MAX_BYTES) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        // Une image de 1 × 1 pixel (« pas de couverture » chez certaines bases) n'est pas une couverture
        if (false === $info || !isset(self::TYPES[$info[2]]) || $info[0] < 20 || $info[1] < 20) {
            return null;
        }
        $name = substr(hash('sha256', $bytes), 0, 32).'.'.self::TYPES[$info[2]];
        if (!is_dir($this->dir) && !mkdir($this->dir, 0770, true) && !is_dir($this->dir)) {
            return null;
        }
        $path = $this->dir.'/'.$name;
        if (!is_file($path) && false === file_put_contents($path, $bytes)) {
            return null;
        }

        return $name;
    }

    /** Chemin du fichier, seulement pour un nom produit par save() (pas de « ../ »). */
    public function path(?string $name): ?string
    {
        if (null === $name || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name)) {
            return null;
        }
        $path = $this->dir.'/'.$name;

        return is_file($path) ? $path : null;
    }

    public static function mimeType(string $name): string
    {
        return match (pathinfo($name, \PATHINFO_EXTENSION)) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }
}
