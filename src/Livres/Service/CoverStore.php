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
    /** Photo ou image envoyée par la personne (10/12/2026) : un téléphone donne 3 à 8 Mo, on la réduit ensuite. */
    public const MAX_UPLOAD_BYTES = 15_000_000;
    /** Côté le plus long gardé : la taille d'une couverture affichée en grand (fiche du livre, PDF). */
    private const UPLOAD_EDGE = 600;
    /** Au-delà, l'image demanderait trop de mémoire pour être réduite (≈ 4 octets par pixel). */
    private const MAX_PIXELS = 50_000_000;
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

    /**
     * Garde une photo prise avec le téléphone ou une image enregistrée sur l'appareil (10/12/2026). Elle est toujours
     * redessinée : remise à l'endroit (photo de téléphone), réduite à 600 px, enregistrée en JPEG. Redessiner enlève
     * aussi tout ce que la photo transporte d'autre (lieu de la prise de vue, appareil…). null si ce n'est pas une image
     * JPEG, PNG ou WebP utilisable.
     */
    public function saveUpload(string $bytes): ?string
    {
        if ('' === $bytes || \strlen($bytes) > self::MAX_UPLOAD_BYTES) {
            return null;
        }
        $info = @getimagesizefromstring($bytes);
        if (false === $info || !isset(self::TYPES[$info[2]]) || $info[0] < 20 || $info[1] < 20 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        $image = @imagecreatefromstring($bytes);
        if (false === $image) {
            return null;
        }
        if (\IMAGETYPE_JPEG === $info[2]) {
            $image = $this->upright($image, $bytes);
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, self::UPLOAD_EDGE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $canvas = imagecreatetruecolor($nw, $nh);
        // Fond blanc : une image PNG ou WebP transparente ne devient pas noire en JPEG
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        foreach ([85, 75, 65, 55] as $quality) {
            ob_start();
            imagejpeg($canvas, null, $quality);
            $jpeg = (string) ob_get_clean();
            if (\strlen($jpeg) <= self::MAX_BYTES) {
                return $this->save($jpeg);
            }
        }

        return null;
    }

    /** Une photo de téléphone est souvent enregistrée couchée, avec une indication de sens : on la redresse. */
    private function upright(\GdImage $image, string $bytes): \GdImage
    {
        if (!\function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if (0 === $angle) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);

        return false === $rotated ? $image : $rotated;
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
