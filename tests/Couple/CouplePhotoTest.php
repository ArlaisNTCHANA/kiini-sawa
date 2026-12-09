<?php

namespace App\Tests\Couple;

use App\Compte\Service\AccountDeleter;
use App\Couple\Service\CouplePhotos;
use App\Couple\Service\CoupleService;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Espace couple, 2e étape (08/12/2026) : cadre propre (menu du couple à la place du menu du site) et photo du couple,
 * visible par les deux seulement, effacée à la fermeture de l'espace et avec le compte d'un conjoint.
 */
class CouplePhotoTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function couples(): CoupleService
    {
        return static::getContainer()->get(CoupleService::class);
    }

    private function photos(): CouplePhotos
    {
        return static::getContainer()->get(CouplePhotos::class);
    }

    private function activeCouple(): array
    {
        $a = $this->createUser(pro: true);
        $b = $this->createUser(pro: true);
        $couple = $this->couples()->create($a, null);
        $this->couples()->join($b, $couple, true);

        return [$couple, $a, $b];
    }

    /** Une petite image JPEG avec un commentaire caché, pour vérifier qu'il disparaît. */
    private function jpeg(): UploadedFile
    {
        $img = imagecreatetruecolor(2400, 1200);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 120, 80));
        $path = tempnam(sys_get_temp_dir(), 'cp').'.jpg';
        imagejpeg($img, $path);
        $data = file_get_contents($path);
        // Segment COM (commentaire) juste après l'en-tête SOI.
        $comment = 'SECRET-LIEU';
        $data = substr($data, 0, 2)."\xFF\xFE".pack('n', \strlen($comment) + 2).$comment.substr($data, 2);
        file_put_contents($path, $data);

        return new UploadedFile($path, 'nous.jpg', 'image/jpeg', null, true);
    }

    private function upload(): void
    {
        $this->client->request('POST', '/couple/photo', ['_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE], ['photo' => $this->jpeg()]);
    }

    public function testCoupleSpaceHasItsOwnFrame(): void
    {
        [, $a] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#ks-top-nav.cn-side');
        $this->assertSelectorExists('#ks-bottom-nav.cn-bottom');
        $this->assertSelectorTextContains('#ks-top-nav', 'Quitter l\'espace couple');
        $this->assertSelectorExists('#cn-welcome');

        // Les autres pièces gardent le même cadre ; le reste du site garde le menu habituel.
        foreach (['/couple/atelier', '/couple/salon'] as $url) {
            $this->client->request('GET', $url);
            $this->assertSelectorExists('#ks-top-nav.cn-side', $url);
        }
        $this->client->request('GET', '/abonnement');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.cn-side');
    }

    public function testMenuShowsWhatWaitsInEachRoom(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $sanctuary = static::getContainer()->get(\App\Couple\Service\CoupleSanctuaryService::class);
        $code = array_key_first(\App\Couple\Service\CoupleSanctuaryCatalog::CHALLENGES);
        $sanctuary->startChallenge($couple, $a, $code);
        $sanctuary->checkChallengeDay($couple, $b);
        $sanctuary->sendPing($couple, $b, array_key_first(\App\Couple\Service\CoupleSanctuaryCatalog::PING_PRESETS));

        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/atelier');
        $menu = $this->client->getCrawler()->filter('#ks-top-nav .cn-rooms')->text();
        $this->assertStringContainsString('Un mot de '.$b->getDisplayName(), $menu);
        $this->assertStringContainsString($b->getDisplayName().' a validé, à vous', $menu);
        $this->assertStringContainsString('Vision à écrire', $menu);
        $this->assertSelectorExists('#ks-bottom-nav .cn-dot');

        // Pour le conjoint qui a déjà validé, rien ne presse dans le Jardin.
        $this->client->loginUser($b);
        $this->client->request('GET', '/couple/atelier');
        $menu = $this->client->getCrawler()->filter('#ks-top-nav .cn-rooms')->text();
        $this->assertStringContainsString('Jour 1 sur', $menu);
        $this->assertStringNotContainsString('à vous', $menu);
    }

    public function testPhotoIsSharedByTheTwoOnlyAndCanBeRemoved(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->upload();
        $this->assertResponseRedirects('/couple#accueil');

        $couple = $this->couples()->coupleOf($this->findUser($a->getEmail()));
        $path = $this->photos()->path($couple);
        $this->assertNotNull($path);
        [$w, $h] = getimagesize($path);
        $this->assertSame(CouplePhotos::MAX_SIDE, max($w, $h));
        $this->assertStringNotContainsString('SECRET-LIEU', file_get_contents($path));

        $this->client->request('GET', '/couple');
        $this->assertSelectorExists('img.ch-photo');

        // Le conjoint la voit ; un autre membre, non.
        $this->client->loginUser($b);
        $this->client->request('GET', '/couple/photo');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'image/webp');

        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/couple/photo');
        $this->assertResponseStatusCodeSame(404);

        // Le conjoint peut la retirer.
        $this->client->loginUser($b);
        $this->client->request('POST', '/couple/photo', ['action' => 'remove', '_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE]);
        $this->assertFileDoesNotExist($path);
        $this->client->request('GET', '/couple/photo');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testNotAnImageIsRefused(): void
    {
        [, $a] = $this->activeCouple();
        $this->client->loginUser($a);
        $path = tempnam(sys_get_temp_dir(), 'cp');
        file_put_contents($path, '<?php echo 1;');
        $this->client->request('POST', '/couple/photo', ['_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE], ['photo' => new UploadedFile($path, 'x.jpg', 'image/jpeg', null, true)]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'JPEG, PNG ou WebP');
        $this->assertNull($this->couples()->coupleOf($this->findUser($a->getEmail()))->getPhoto());
    }

    public function testPhotoIsDeletedWhenTheSpaceClosesOrAnAccountIsDeleted(): void
    {
        [, $a] = $this->activeCouple();
        $this->client->loginUser($a);
        $this->upload();
        $couple = $this->couples()->coupleOf($this->findUser($a->getEmail()));
        $path = $this->photos()->path($couple);
        $this->assertFileExists($path);
        $this->couples()->dissolve($couple);
        $this->assertFileDoesNotExist($path);

        [, $c, $d] = $this->activeCouple();
        $this->client->loginUser($c);
        $this->upload();
        $couple = $this->couples()->coupleOf($this->findUser($c->getEmail()));
        $path = $this->photos()->path($couple);
        $this->assertFileExists($path);
        static::getContainer()->get(AccountDeleter::class)->delete($this->findUser($d->getEmail()));
        $this->assertFileDoesNotExist($path);
    }
}
