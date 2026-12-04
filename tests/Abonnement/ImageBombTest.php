<?php

namespace App\Tests\Abonnement;

use App\Abonnement\Service\PaymentProofs;
use App\Academie\Service\AcademyImages;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Test d'intrusion du 04/12/2026 : une image légère mais immense en pixels (« bombe ») est refusée avant d'être
 * décodée, au lieu d'épuiser la mémoire du serveur. Vaut pour les preuves de paiement et les images du studio.
 */
class ImageBombTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/kiini-bombe-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
    }

    /** Un PNG de 20 000 × 20 000 pixels, qui ne pèse que quelques centaines d'octets (en-tête et données tronquées). */
    private function bomb(): UploadedFile
    {
        $chunk = fn (string $type, string $data): string => pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 20000, 20000, 8, 0, 0, 0, 0)).$chunk('IDAT', gzcompress(str_repeat("\0", 1000)));
        $path = $this->dir.'/bombe.png';
        file_put_contents($path, $png);

        return new UploadedFile($path, 'bombe.png', 'image/png', null, true);
    }

    private function smallPng(): UploadedFile
    {
        $path = $this->dir.'/petite.png';
        $img = imagecreatetruecolor(40, 30);
        imagepng($img, $path);

        return new UploadedFile($path, 'petite.png', 'image/png', null, true);
    }

    public function testPaymentProofRefusesAnImageBomb(): void
    {
        $proofs = new PaymentProofs($this->dir.'/preuves');
        $this->assertLessThan(2000, $this->bomb()->getSize());
        try {
            $proofs->store(1, $this->bomb());
            $this->fail('La bombe aurait dû être refusée.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('trop grande', $e->getMessage());
        }
        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}\.webp$/', $proofs->store(1, $this->smallPng()));
    }

    public function testStudioImageRefusesAnImageBomb(): void
    {
        $images = new AcademyImages($this->dir.'/academie');
        try {
            $images->store(1, $this->bomb());
            $this->fail('La bombe aurait dû être refusée.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('trop grande', $e->getMessage());
        }
        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $images->store(1, $this->smallPng()));
    }
}
