<?php

namespace App\Tests\Journal;

use App\Compte\Entity\User;
use App\Journal\Entity\JournalCollection;
use App\Journal\Entity\ReflectionNote;
use App\Journal\Enum\ReflectionType;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Exporter son journal (01/12/2026) : période, carnet, PDF ou texte ; seulement ses propres notes. */
class JournalExportTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function note(User $user, string $content, string $date, ?JournalCollection $collection = null, ?string $bibleRef = null, ReflectionType $type = ReflectionType::REFLECTION): void
    {
        $this->em()->persist((new ReflectionNote())->setUser($user)->setContent($content)->setDate(new \DateTime($date))
            ->setType($type)->setCollection($collection)->setBibleRef($bibleRef));
        $this->em()->flush();
    }

    private function download(array $query): string
    {
        $this->client->request('GET', '/journal/export/fichier?'.http_build_query($query));
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        return (string) $this->client->getResponse()->getContent();
    }

    public function testTheTextExportFollowsThePeriodAndTheNotebook(): void
    {
        $user = $this->createUser();
        $carnet = (new JournalCollection())->setUser($user)->setName('Prières')->setIcon('heart')->setColor('#2E6B53');
        $this->em()->persist($carnet);
        $this->note($user, "Merci pour cette journée.\nDeuxième ligne.", 'first day of this month 08:00', $carnet, 'JAM 1:22', ReflectionType::PRAYER);
        $this->note($user, 'Une idée de projet', 'first day of this month 09:00');
        $this->note($user, 'Il y a très longtemps', '2020-03-05 10:00');
        $this->note($this->createUser(), 'Note d\'un autre compte', 'today');

        $this->client->loginUser($user);
        $this->client->request('GET', '/journal');
        $this->assertSelectorExists('a[data-journal-export-link][href="/journal/export"]');
        $this->client->request('GET', '/journal/export');
        $this->assertSelectorExists('form[data-journal-export] option[value="'.$carnet->getId().'"]');

        $text = $this->download(['periode' => 'mois', 'format' => 'texte']);
        $this->assertStringStartsWith("\u{FEFF}MON JOURNAL — KIINI SAWA", $text);
        $this->assertStringContainsString('2 notes', $text);
        $this->assertStringContainsString('Prière · Prières · Jacques 1:22', $text);
        $this->assertStringContainsString("Merci pour cette journée.\r\nDeuxième ligne.", $text);
        $this->assertStringContainsString('Pensée', $text);
        $this->assertStringNotContainsString('très longtemps', $text);
        $this->assertStringNotContainsString('autre compte', $text);
        $this->assertLessThan(strpos($text, 'Une idée'), strpos($text, 'Merci pour')); // de la plus ancienne à la plus récente

        // Un carnet seulement ; puis tout le journal ; puis entre deux dates
        $text = $this->download(['periode' => 'tout', 'carnet' => $carnet->getId(), 'format' => 'texte']);
        $this->assertStringContainsString('Carnet : Prières', $text);
        $this->assertStringNotContainsString('Une idée', $text);
        $this->assertStringContainsString('MARS 2020', $this->download(['periode' => 'tout', 'format' => 'texte']));
        $text = $this->download(['periode' => 'dates', 'du' => '2020-03-01', 'au' => '2020-03-05', 'format' => 'texte']);
        $this->assertStringContainsString('Du 1er mars 2020 au 5 mars 2020', $text);
        $this->assertStringContainsString('1 note', $text);

        // Le carnet d'un autre compte n'est pas pris en compte (tout le journal de la personne, rien de l'autre)
        $foreign = (new JournalCollection())->setUser($this->createUser())->setName('Secret')->setIcon('lock')->setColor('#000000');
        $this->em()->persist($foreign);
        $this->em()->flush();
        $this->assertStringNotContainsString('Secret', $this->download(['periode' => 'tout', 'carnet' => $foreign->getId(), 'format' => 'texte']));
    }

    public function testThePdfExport(): void
    {
        $user = $this->createUser(pro: true);
        $this->note($user, 'Une victoire à garder', 'today 07:30', null, null, ReflectionType::MILESTONE);
        $this->client->loginUser($user);
        $pdf = $this->download(['periode' => 'annee', 'format' => 'pdf']);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
    }

    public function testVisitorsAreSentToTheLoginPage(): void
    {
        $this->client->request('GET', '/journal/export/fichier?format=texte');
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }
}
