<?php

namespace App\Tests\Admin;

use App\Compte\Repository\UserRepository;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Bibliothèque des documents (08/12/2026) : réservée aux administrateurs, versions datées, kit ZIP, chemins sûrs. */
class BibliothequeTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;
    private string $root;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->root = static::getContainer()->getParameter('kernel.project_dir').'/var/bibliotheque-test';
        (new Filesystem())->remove($this->root);
        mkdir($this->root.'/Livre KIINI/1 Livre', 0775, true);
        file_put_contents($this->root.'/Livre KIINI/1 Livre/Livre_KIINI_2026-11-17.pdf', '%PDF ancien');
        file_put_contents($this->root.'/Livre KIINI/1 Livre/Livre_KIINI_2026-12-08.pdf', '%PDF récent');
        file_put_contents($this->root.'/secret.txt', 'hors bibliothèque');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
        parent::tearDown();
    }

    private function asAdmin(): void
    {
        $this->client->loginUser(static::getContainer()->get(UserRepository::class)->findOneByEmail('admin@kiinisawa.com'));
    }

    public function testMembersCannotSeeTheLibrary(): void
    {
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/admin/bibliotheque');
        $this->assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin/bibliotheque/livre-kiini/1-livre/Livre_KIINI_2026-12-08.pdf');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testThemeShowsTheCurrentVersionFirst(): void
    {
        $this->asAdmin();
        $this->client->request('GET', '/admin/bibliotheque');
        $this->assertSelectorTextContains('.lib-themes', 'Livre KIINI');
        $crawler = $this->client->request('GET', '/admin/bibliotheque/livre-kiini');
        $this->assertResponseIsSuccessful();
        $first = $crawler->filter('.lib-files li')->first();
        $this->assertStringContainsString('08/12/2026', $first->text());
        $this->assertStringContainsString('en cours', $first->text());
        $this->assertSelectorCount(1, '.lib-files .is-current');
    }

    public function testDownloadAndRefuseTamperedPaths(): void
    {
        $this->asAdmin();
        $this->client->request('GET', '/admin/bibliotheque/livre-kiini/1-livre/Livre_KIINI_2026-12-08.pdf');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        foreach (['/admin/bibliotheque/livre-kiini/1-livre/..%2F..%2Fsecret.txt', '/admin/bibliotheque/livre-kiini/1-livre/secret.txt', '/admin/bibliotheque/inconnu/1-livre/x.pdf'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseStatusCodeSame(404, $url);
        }
    }

    public function testUploadAddsADatedVersionAndRefusesOtherFormats(): void
    {
        $this->asAdmin();
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, 'diapos');
        $this->client->request('POST', '/admin/bibliotheque/livre-kiini/envoyer', ['support' => '3-master-class', '_csrf_token' => FixedCsrfTokenManager::VALUE],
            ['file' => new UploadedFile($tmp, 'Master Class.pptx', null, null, true)]);
        $this->assertResponseRedirects('/admin/bibliotheque/livre-kiini');
        $this->assertFileExists($this->root.'/Livre KIINI/3 Master Class/Master_Class_'.date('Y-m-d').'.pptx');

        $bad = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($bad, '<?php echo 1;');
        $this->client->request('POST', '/admin/bibliotheque/livre-kiini/envoyer', ['support' => '1-livre', '_csrf_token' => FixedCsrfTokenManager::VALUE],
            ['file' => new UploadedFile($bad, 'piege.php', null, null, true)]);
        $this->assertSame([], glob($this->root.'/Livre KIINI/1 Livre/*.php'));
    }

    public function testNewThemeAndKit(): void
    {
        $this->asAdmin();
        $this->client->request('POST', '/admin/bibliotheque/nouveau-theme', ['name' => 'Mon Plan de Vie', '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects('/admin/bibliotheque/mon-plan-de-vie');
        $this->assertDirectoryExists($this->root.'/Mon Plan de Vie/5 Manuel de l\'apprenant');

        $this->client->request('GET', '/admin/bibliotheque/livre-kiini/kit.zip');
        $this->assertResponseIsSuccessful();
        $copy = tempnam(sys_get_temp_dir(), 'kit');
        file_put_contents($copy, $this->client->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($copy));
        $this->assertSame(1, $zip->numFiles, 'Seule la version en cours part dans le kit');
        $this->assertSame('Livre KIINI/1 Livre/Livre_KIINI_2026-12-08.pdf', $zip->getNameIndex(0));
        $zip->close();
    }

    public function testDescriptionsFollowTheDocumentAcrossVersions(): void
    {
        $this->asAdmin();
        $this->client->request('POST', '/admin/bibliotheque/livre-kiini/description', ['support' => '1-livre', 'base' => 'Livre_KIINI', 'description' => "Le livre KIINI, 176 pages.", '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects('/admin/bibliotheque/livre-kiini');
        $this->assertFileExists($this->root.'/Livre KIINI/1 Livre/Livre_KIINI.description.txt');

        // Affichée sous la version en cours, absente de la liste des fichiers et du kit
        $crawler = $this->client->request('GET', '/admin/bibliotheque/livre-kiini');
        $this->assertSelectorTextContains('.is-current .lib-desc__text', 'Le livre KIINI, 176 pages.');
        $this->assertSelectorCount(1, '.lib-desc__text');
        $this->assertStringNotContainsString('description.txt', $crawler->filter('.lib-files')->text());
        $this->client->request('GET', '/admin/bibliotheque/livre-kiini/kit.zip');
        $copy = tempnam(sys_get_temp_dir(), 'kit');
        file_put_contents($copy, $this->client->getInternalResponse()->getContent());
        $zip = new \ZipArchive();
        $zip->open($copy);
        $this->assertSame(1, $zip->numFiles);
        $zip->close();
        $this->client->request('GET', '/admin/bibliotheque/livre-kiini/1-livre/Livre_KIINI.description.txt');
        $this->assertResponseStatusCodeSame(404);

        // Une nouvelle version garde la description ; un nouveau document reçoit celle du formulaire
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, '%PDF');
        $this->client->request('POST', '/admin/bibliotheque/livre-kiini/envoyer', ['support' => '1-livre', '_csrf_token' => FixedCsrfTokenManager::VALUE],
            ['file' => new UploadedFile($tmp, 'Livre_KIINI_2026-12-20.pdf', null, null, true)]);
        $this->client->request('GET', '/admin/bibliotheque/livre-kiini');
        $this->assertSelectorTextContains('.is-current', '20/12/2026');
        $this->assertSelectorTextContains('.is-current .lib-desc__text', 'Le livre KIINI, 176 pages.');
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, 'diapos');
        $this->client->request('POST', '/admin/bibliotheque/livre-kiini/envoyer', ['support' => '1-livre', 'description' => 'Une heure, sans atelier.', '_csrf_token' => FixedCsrfTokenManager::VALUE],
            ['file' => new UploadedFile($tmp, 'Conference.pptx', null, null, true)]);
        $this->assertStringEqualsFile($this->root.'/Livre KIINI/1 Livre/Conference.description.txt', "Une heure, sans atelier.\n");

        // Texte vide : la description est retirée ; document inconnu ou chemin piégé : refusé, rien n'est écrit
        $this->client->request('POST', '/admin/bibliotheque/livre-kiini/description', ['support' => '1-livre', 'base' => 'Livre_KIINI', 'description' => '  ', '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertFileDoesNotExist($this->root.'/Livre KIINI/1 Livre/Livre_KIINI.description.txt');
        foreach ([['1-livre', '../../secret'], ['1-livre', 'Inconnu'], ['inconnu', 'Livre_KIINI']] as [$support, $base]) {
            $this->client->request('POST', '/admin/bibliotheque/livre-kiini/description', ['support' => $support, 'base' => $base, 'description' => 'x', '_csrf_token' => FixedCsrfTokenManager::VALUE]);
            $this->assertResponseRedirects('/admin/bibliotheque/livre-kiini');
        }
        $this->assertSame([$this->root.'/Livre KIINI/1 Livre/Conference.description.txt'], glob($this->root.'/{,*/,*/*/}*.description.txt', \GLOB_BRACE));
        $this->assertStringEqualsFile($this->root.'/secret.txt', 'hors bibliothèque');
    }

    public function testMembersCannotWriteDescriptions(): void
    {
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('POST', '/admin/bibliotheque/livre-kiini/description', ['support' => '1-livre', 'base' => 'Livre_KIINI', 'description' => 'x', '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseStatusCodeSame(403);
        $this->assertFileDoesNotExist($this->root.'/Livre KIINI/1 Livre/Livre_KIINI.description.txt');
    }
}
