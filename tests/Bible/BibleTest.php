<?php

namespace App\Tests\Bible;

use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use App\Bible\Service\BibleReference;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * La Bible (01/12/2026, docs/ETUDE-bible.md) : textes complets, références reconnues, pages publiques, comparaison,
 * recherche.
 */
class BibleTest extends WebTestCase
{
    use AccountTestTrait;

    /** Nombre de versets attendus dans chaque fichier importé d'eBible.org (versets vides ou absents de l'édition exclus). */
    private const VERSES = ['lsg' => 31170, 'darby' => 31167, 'bsb' => 31086, 'web' => 31098];

    public function testEveryTranslationIsComplete(): void
    {
        $bible = static::getContainer()->get(BibleLibrary::class);
        $this->assertSame(array_keys(self::VERSES), array_keys(BibleLibrary::TRANSLATIONS));
        foreach (array_keys(BibleLibrary::TRANSLATIONS) as $t) {
            $chapters = $verses = 0;
            foreach (array_keys(BibleBooks::BOOKS) as $code) {
                $book = $bible->book($t, $code);
                $this->assertNotEmpty($book, "$t $code");
                $chapters += \count($book);
                $verses += array_sum(array_map('count', $book));
            }
            $this->assertSame(1189, $chapters, $t);
            $this->assertSame(self::VERSES[$t], $verses, $t);
        }
        $this->assertSame(66, \count(BibleBooks::BOOKS));
    }

    public function testKnownVersesAndCleaning(): void
    {
        $bible = static::getContainer()->get(BibleLibrary::class);
        $this->assertStringStartsWith('Car Dieu a tant aimé le monde qu’il a donné son Fils unique', $bible->chapter('lsg', 'JOH', 3)[16]);
        $this->assertStringContainsString('Va-t’en de ton pays', $bible->chapter('lsg', 'GEN', 12)[1]);
        $this->assertStringStartsWith('In the beginning', $bible->chapter('web', 'GEN', 1)[1]);
        // Darby : numérotation hébraïque (Malachie 3:19-24), sans signes de notes
        $this->assertCount(3, $bible->book('darby', 'MAL'));
        $this->assertCount(4, $bible->book('lsg', 'MAL'));
        foreach (array_keys(BibleBooks::BOOKS) as $code) {
            foreach ($bible->book('darby', $code) as $verses) {
                foreach ($verses as $text) {
                    $this->assertDoesNotMatchRegularExpression('/[*✶✝]/u', $text);
                }
            }
        }
    }

    public function testReferencesAreRecognised(): void
    {
        $cases = [
            'Jean 3:16' => ['JOH', 3, 16, null], 'Jn 3.16' => ['JOH', 3, 16, null], '1 Co 13:4-7' => ['1CO', 13, 4, 7],
            '1re Pierre 5,7' => ['1PE', 5, 7, null], '1Co 13' => ['1CO', 13, null, null], 'Psaume 23' => ['PSA', 23, null, null],
            'Ps 119:105' => ['PSA', 119, 105, null], 'ésaïe 40:31' => ['ISA', 40, 31, null], 'Esaie 40' => ['ISA', 40, null, null],
            '1 Jean 4:8' => ['1JO', 4, 8, null], 'Cantique des cantiques 2' => ['SOL', 2, null, null], 'Apocalypse 21:1-4' => ['REV', 21, 1, 4],
        ];
        foreach ($cases as $text => [$book, $chapter, $start, $end]) {
            $ref = BibleReference::parse($text);
            $this->assertNotNull($ref, $text);
            $this->assertSame([$book, $chapter, $start, $end], [$ref->book, $ref->chapter, $ref->verseStart, $ref->verseEnd], $text);
        }
        foreach (['pardon', 'Jean', 'Livre 3:16', 'Jean 3:16-10', ''] as $text) {
            $this->assertNull(BibleReference::parse($text), $text);
        }
        $this->assertSame('Psaume 23:1-3', BibleReference::parse('ps 23:1-3')->label());
    }

    public function testPagesArePublicAndReadable(): void
    {
        $client = static::createClient();
        $client->request('GET', '/bible');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'La Bible');
        $this->assertSelectorExists('a[href="/bible/genese/1"]');

        $client->request('GET', '/bible/jean/3?versets=16');
        $this->assertResponseIsSuccessful();
        // En-tête (design du 02/12/2026) : le livre en petit, le chapitre en grand ; le titre de la page garde « Jean 3 »
        $this->assertSelectorTextContains('.bb-eyebrow', 'Jean');
        $this->assertSelectorTextContains('h1', 'Chapitre 3');
        $this->assertSelectorTextContains('title', 'Jean 3');
        $this->assertSelectorTextContains('#v16.is-selected', 'Car Dieu a tant aimé le monde');
        $this->assertSelectorExists('a[rel="next"][href="/bible/jean/4"]');

        $client->request('GET', '/bible/jean');
        $this->assertResponseRedirects('/bible/jean/1');
        $client->request('GET', '/bible/jean/22');
        $this->assertResponseStatusCodeSame(404);
        $client->request('GET', '/bible/inconnu/1');
        $this->assertResponseStatusCodeSame(404);

        $client->request('GET', '/bible/a-propos');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('[data-translation="web"]', 'World English Bible');
        $this->assertSelectorTextContains('main, body', 'eBible.org');
    }

    public function testComparingTwoTranslations(): void
    {
        $client = static::createClient();
        $client->request('GET', '/bible/jean/3?comparer=darby');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('[data-bible-compare]');
        $this->assertSelectorTextContains('[data-bible-compare]', 'quiconque croit en lui ne périsse pas');
        $this->assertSelectorNotExists('[data-numbering-differs]');

        // Malachie 4 n'existe pas dans la Darby : la page reste en Segond seule
        $client->request('GET', '/bible/malachie/3?comparer=darby');
        $this->assertSelectorExists('[data-numbering-differs]');

        $client->request('GET', '/bible/genese/1?traduction=bsb&comparer=lsg');
        $this->assertSelectorTextContains('[data-bible-compare]', 'Au commencement');
        $this->assertSelectorExists('[data-bible-compare] [lang="en"]');
    }

    public function testSearch(): void
    {
        $client = static::createClient();
        $client->request('GET', '/bible/recherche?q='.urlencode('jn 3:16'));
        $this->assertResponseRedirects('/bible/jean/3?versets=16#v16');

        $client->request('GET', '/bible/recherche?q='.urlencode('ETERNEL mon berger'));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a[href="/bible/psaumes/23?versets=1#v1"]');

        $client->request('GET', '/bible/recherche?q=zzzzzz');
        $this->assertSelectorTextContains('[data-search-total]', 'Aucun verset');

        $client->request('GET', '/bible/recherche?q=shepherd&traduction=web');
        $this->assertSelectorExists('a[href^="/bible/psaumes/23?versets=1&traduction=web"], a[href^="/bible/psaumes/23?traduction=web&versets=1"]');
    }

    public function testTheMenuAndTheSitemapLeadToTheBible(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());
        $client->request('GET', '/bible');
        $this->assertSelectorExists('a[href="/bible"]');

        $client->request('GET', '/sitemap.xml');
        $xml = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('/bible/apocalypse/22</loc>', $xml);
        $this->assertSame(1189, substr_count($xml, '/bible/') - 1); // + /bible/a-propos
    }

    /** Chantier 2 : les références du site deviennent cliquables (script /bible/liens.js) et ouvrent le passage. */
    public function testReferencesInTheSiteBecomeLinks(): void
    {
        $client = static::createClient();
        $client->request('GET', '/methode');
        $this->assertSelectorExists('script[src^="/bible/liens.js?v="]');

        $client->request('GET', '/bible/liens.js');
        $this->assertResponseIsSuccessful();
        $this->assertStringStartsWith('application/javascript', (string) $client->getResponse()->headers->get('Content-Type'));
        $js = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('"1 Corinthiens"', $js);
        $this->assertStringContainsString('"psaumes"', $js);
        $this->assertStringContainsString("closest(SKIP)", $js);

        $client->request('GET', '/bible/passage?ref='.urlencode('Jean 3:16-17'));
        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertSame('Jean 3:16-17', $data['label']);
        $this->assertSame('/bible/jean/3?versets=16-17#v16', $data['url']);
        $this->assertSame([16, 17], array_column($data['verses'], 0));
        $this->assertFalse($data['more']);

        $client->request('GET', '/bible/passage?ref='.urlencode('Psaume 119').'&traduction=darby');
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertCount(20, $data['verses']);
        $this->assertTrue($data['more']);
        $this->assertSame('Darby', $data['translation']);

        $client->request('GET', '/bible/passage?ref=pardon');
        $this->assertResponseStatusCodeSame(404);
    }

    /** Demande du fondateur : choisir jusqu'au verset, et lire un chapitre sans numéros, comme un livre. */
    public function testThePickerGoesDownToTheVerseAndTheChapterReadsLikeABook(): void
    {
        $client = static::createClient();
        $bible = static::getContainer()->get(BibleLibrary::class);
        $outline = $bible->outline();
        $this->assertCount(66, $outline);
        $this->assertSame(36, $outline['JOH'][2]);
        $this->assertCount(150, $outline['PSA']);
        $this->assertSame(176, $bible->outline('lsg')['PSA'][118]);

        $client->request('GET', '/bible/jean/3?traduction=darby');
        $this->assertSelectorExists('[data-bible-goto] [data-bible-picker]');
        $picker = $client->getCrawler()->filter('[data-bible-picker]')->attr('x-data');
        $this->assertStringContainsString('"JOH","jean","Jean",[51,25,36,', $picker);
        $this->assertStringContainsString('qs: "traduction=darby"', $picker);
        $this->assertStringContainsString('code: "JOH"', $picker);
        $this->assertSelectorExists('[data-bible-plain-toggle]');
        $this->assertSelectorExists('[data-bible-text] sup');

        $client->request('GET', '/bible');
        $this->assertStringContainsString('code: null', (string) $client->getCrawler()->filter('[data-bible-picker]')->attr('x-data'));
    }

    /** Chantier 3 : la Bible gardée sur l'appareil, lisible sans réseau. */
    public function testTheBibleCanBeKeptForOfflineReading(): void
    {
        $client = static::createClient();
        $client->request('GET', '/bible');
        $this->assertSelectorExists('[data-bible-offline] input[data-offline-translation="lsg"]');
        $this->assertSelectorExists('[data-bible-offline] input[data-offline-translation="web"]');
        $state = (string) $client->getCrawler()->filter('[data-bible-offline]')->attr('x-data');
        $this->assertMatchesRegularExpression('/versions: \{"lsg":"[0-9a-f]{10}","darby":"[0-9a-f]{10}","bsb":"[0-9a-f]{10}","web":"[0-9a-f]{10}"\}/', $state);
        preg_match('/"lsg":"([0-9a-f]{10})"/', $state, $m);

        // Le fichier d'une traduction : complet, versionné, gardé longtemps quand l'adresse porte la version
        $client->request('GET', '/bible/hors-ligne/lsg.json?v='.$m[1]);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('max-age=31536000', (string) $client->getResponse()->headers->get('Cache-Control'));
        ob_start();
        $client->getResponse()->sendContent();
        $data = json_decode((string) ob_get_clean(), true);
        $this->assertSame(['lsg', 'Louis Segond 1910', 'fr', $m[1]], [$data['t'], $data['name'], $data['lang'], $data['version']]);
        $this->assertCount(66, $data['books']);
        $this->assertStringStartsWith('Car Dieu a tant aimé', $data['books']['JOH'][2]['16']);
        $client->request('GET', '/bible/hors-ligne/xyz.json');
        $this->assertResponseStatusCodeSame(404);

        // La page de lecture sans réseau : la même pour tous, sans compte ni donnée personnelle
        $client->request('GET', '/bible/hors-ligne');
        $this->assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        $this->assertStringContainsString('data-bible-offline-shell', $html);
        $this->assertStringContainsString("caches.open('ks-bible')", $html);
        $this->assertStringContainsString('"JOH":["jean","Jean","NT"]', $html);

        // Le service worker la montre pour toute adresse /bible sans réseau, et ne l'efface pas en changeant de version
        $sw = (string) file_get_contents(__DIR__.'/../../public/sw.js');
        $this->assertStringContainsString("const BIBLE_URL = '/bible/hors-ligne'", $sw);
        $this->assertMatchesRegularExpression('/PRECACHE = \[[^\]]*BIBLE_URL/', $sw);
        $this->assertStringContainsString('k !== BIBLE_CACHE', $sw);
    }

    public function testSingleChapterBooks(): void
    {
        $ref = BibleReference::parse('3 Jean 2');
        $this->assertSame(['3JO', 1, 2], [$ref->book, $ref->chapter, $ref->verseStart]);
        $this->assertSame('Jude 1:3', BibleReference::parse('Jude 3')->label());
    }
}
