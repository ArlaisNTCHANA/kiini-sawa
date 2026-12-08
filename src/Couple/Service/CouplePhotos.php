<?php

namespace App\Couple\Service;

use App\Compte\Entity\User;
use App\Couple\Entity\Couple;
use App\Couple\Repository\CoupleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Photo du couple (08/12/2026, décision du fondateur) : facultative, mise, changée ou retirée par l'un ou l'autre.
 *
 * L'image est **réenregistrée** en WebP (1600 pixels de côté au plus, tournée selon l'appareil photo) : les métadonnées
 * (lieu, appareil…) disparaissent. Rangée dans `var/photos-couple/<couple>/` (hors du dossier public, que le déploiement
 * ne touche pas), servie seulement aux deux conjoints, effacée à la fermeture de l'espace et avec le compte d'un conjoint.
 * Même principe que les preuves de paiement (`PaymentProofs`).
 */
final class CouplePhotos
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const MAX_SIDE = 1600;
    /** 40 mégapixels : au-delà, le décodage demanderait trop de mémoire (« bombe » d'image). */
    public const MAX_PIXELS = 40_000_000;
    private const NAME = '/^[a-f0-9]{16}\.webp$/';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CoupleRepository $couples,
        #[Autowire('%kernel.project_dir%/var/photos-couple')] private readonly string $dir,
    ) {
    }

    /** @throws \InvalidArgumentException message prêt à afficher */
    public function replace(Couple $couple, UploadedFile $file): void
    {
        if (!$file->isValid() || $file->getSize() > self::MAX_BYTES) {
            throw new \InvalidArgumentException('La photo est trop lourde ou l\'envoi a été interrompu : 8 Mo au plus.');
        }
        $info = @getimagesize($file->getPathname());
        if (\is_array($info) && $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new \InvalidArgumentException('La photo est trop grande : réduisez-la avant de l\'envoyer.');
        }
        $source = match ($info[2] ?? null) {
            \IMAGETYPE_JPEG => @imagecreatefromjpeg($file->getPathname()),
            \IMAGETYPE_PNG => @imagecreatefrompng($file->getPathname()),
            \IMAGETYPE_WEBP => @imagecreatefromwebp($file->getPathname()),
            default => false,
        };
        if (false === $source) {
            throw new \InvalidArgumentException('La photo doit être une image JPEG, PNG ou WebP.');
        }
        // Les téléphones enregistrent souvent la photo couchée, avec une consigne de rotation : on l'applique.
        if (\IMAGETYPE_JPEG === $info[2] && \function_exists('exif_read_data')) {
            $orientation = (int) (@exif_read_data($file->getPathname())['Orientation'] ?? 1);
            $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
            if (0 !== $angle) {
                $source = imagerotate($source, $angle, 0) ?: $source;
            }
        }
        $w = imagesx($source);
        $h = imagesy($source);
        if (max($w, $h) > self::MAX_SIDE) {
            $ratio = self::MAX_SIDE / max($w, $h);
            $source = imagescale($source, (int) round($w * $ratio), (int) round($h * $ratio));
            if (false === $source) {
                throw new \InvalidArgumentException('Cette photo n\'a pas pu être préparée.');
            }
        }
        imagepalettetotruecolor($source);

        $folder = $this->folder($couple);
        if (!is_dir($folder) && !mkdir($folder, 0770, true) && !is_dir($folder)) {
            throw new \RuntimeException('Dossier des photos impossible à créer.');
        }
        $name = bin2hex(random_bytes(8)).'.webp';
        if (!imagewebp($source, $folder.'/'.$name, 82)) {
            throw new \InvalidArgumentException('Cette photo n\'a pas pu être enregistrée.');
        }
        $old = $couple->getPhoto();
        $couple->setPhoto($name);
        $this->em->flush();
        $this->deleteFile($couple, $old);
    }

    public function remove(Couple $couple): void
    {
        $old = $couple->getPhoto();
        $couple->setPhoto(null);
        $this->em->flush();
        $this->deleteFile($couple, $old);
    }

    /** Chemin du fichier à servir, ou null. */
    public function path(Couple $couple): ?string
    {
        $name = $couple->getPhoto();
        if (null === $name || 1 !== preg_match(self::NAME, $name)) {
            return null;
        }
        $path = $this->folder($couple).'/'.$name;

        return is_file($path) ? $path : null;
    }

    /** Efface tout le dossier du couple (fermeture de l'espace). */
    public function deleteAll(Couple $couple): void
    {
        $folder = $this->folder($couple);
        foreach (glob($folder.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($folder);
    }

    /** Suppression du compte d'un conjoint : l'espace disparaît avec lui, sa photo aussi. */
    public function deleteForUser(User $user): void
    {
        if ($couple = $this->couples->findFor($user)) {
            $this->deleteAll($couple);
        }
    }

    private function deleteFile(Couple $couple, ?string $name): void
    {
        if (null !== $name && 1 === preg_match(self::NAME, $name)) {
            @unlink($this->folder($couple).'/'.$name);
        }
    }

    private function folder(Couple $couple): string
    {
        return $this->dir.'/'.(int) $couple->getId();
    }
}
