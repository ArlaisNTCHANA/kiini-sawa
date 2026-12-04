<?php

namespace App\Abonnement\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Preuves de paiement (04/12/2026) : capture du SMS Orange Money, photo d'un reçu, ou PDF, jointes à la déclaration
 * d'un paiement manuel. 5 Mo au plus.
 *
 * Une image est **réenregistrée** en WebP (1600 pixels de large au plus) : métadonnées et contenu caché disparaissent.
 * Un PDF est gardé tel quel s'il commence bien par « %PDF », et ne s'ouvre qu'en téléchargement.
 * Rangées dans `var/preuves-paiement/<membre>/` (hors du dossier public, que le déploiement ne touche pas), lues
 * seulement par les administrateurs (Admin › Paiements), supprimées avec le compte.
 */
final class PaymentProofs
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_WIDTH = 1600;
    /** 30 mégapixels : au-delà, le décodage demanderait plus de 150 Mo de mémoire. */
    public const MAX_PIXELS = 30_000_000;
    private const NAME = '/^[a-f0-9]{16}\.(webp|pdf)$/';

    public function __construct(#[Autowire('%kernel.project_dir%/var/preuves-paiement')] private readonly string $dir)
    {
    }

    /**
     * @return string nom du fichier enregistré (16 caractères + extension)
     *
     * @throws \InvalidArgumentException message prêt à afficher
     */
    public function store(int $userId, UploadedFile $file): string
    {
        if (!$file->isValid() || $file->getSize() > self::MAX_BYTES) {
            throw new \InvalidArgumentException('La preuve est trop lourde ou l\'envoi a été interrompu : 5 Mo au plus.');
        }
        $folder = $this->folder($userId);
        if (!is_dir($folder) && !mkdir($folder, 0770, true) && !is_dir($folder)) {
            throw new \RuntimeException('Dossier des preuves impossible à créer.');
        }
        $name = bin2hex(random_bytes(8));

        $head = (string) file_get_contents($file->getPathname(), false, null, 0, 5);
        if (str_starts_with($head, '%PDF-')) {
            if (!copy($file->getPathname(), $folder.'/'.$name.'.pdf')) {
                throw new \InvalidArgumentException('Ce PDF n\'a pas pu être enregistré.');
            }

            return $name.'.pdf';
        }

        $info = @getimagesize($file->getPathname());
        // Une image légère peut être immense en pixels et épuiser la mémoire au décodage (« bombe ») : refusée avant (04/12/2026)
        if (\is_array($info) && $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new \InvalidArgumentException('La photo est trop grande : envoyez une capture d\'écran, ou réduisez la taille de la photo.');
        }
        $source = match ($info[2] ?? null) {
            \IMAGETYPE_JPEG => @imagecreatefromjpeg($file->getPathname()),
            \IMAGETYPE_PNG => @imagecreatefrompng($file->getPathname()),
            \IMAGETYPE_WEBP => @imagecreatefromwebp($file->getPathname()),
            default => false,
        };
        if (false === $source) {
            throw new \InvalidArgumentException('La preuve doit être une image (JPEG, PNG, WebP) ou un PDF.');
        }
        if (imagesx($source) > self::MAX_WIDTH) {
            $source = imagescale($source, self::MAX_WIDTH, (int) round(imagesy($source) * self::MAX_WIDTH / imagesx($source)));
        }
        if (false === $source) {
            throw new \InvalidArgumentException('Cette image n\'a pas pu être préparée.');
        }
        imagepalettetotruecolor($source);
        if (!imagewebp($source, $folder.'/'.$name.'.webp', 85)) {
            throw new \InvalidArgumentException('Cette image n\'a pas pu être enregistrée.');
        }

        return $name.'.webp';
    }

    /** Chemin du fichier, ou null s'il n'existe pas (nom invalide compris). */
    public function path(int $userId, ?string $name): ?string
    {
        if (null === $name || 1 !== preg_match(self::NAME, $name)) {
            return null;
        }
        $path = $this->folder($userId).'/'.$name;

        return is_file($path) ? $path : null;
    }

    public function delete(int $userId, ?string $name): void
    {
        if (null !== ($path = $this->path($userId, $name))) {
            @unlink($path);
        }
    }

    /** Suppression du compte : toutes ses preuves. */
    public function deleteAll(int $userId): void
    {
        foreach (glob($this->folder($userId).'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->folder($userId));
    }

    private function folder(int $userId): string
    {
        return $this->dir.'/'.$userId;
    }
}
