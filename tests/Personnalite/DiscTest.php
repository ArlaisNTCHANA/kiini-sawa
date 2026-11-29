<?php

namespace App\Tests\Personnalite;

use App\Personnalite\Entity\Assessment;
use App\Personnalite\Entity\ProfileTest;
use App\Personnalite\Psychometrie\DiscBank;
use App\Personnalite\Psychometrie\DiscCombos;
use App\Personnalite\Psychometrie\DiscProfiles;
use App\Personnalite\Psychometrie\Instruments;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Test DISC à choix forcé : profil naturel (« le moins » inversé), profil adapté (« le plus »), écart, rapport complet.
 */
class DiscTest extends WebTestCase
{
    use AccountTestTrait;

    public function testBankIsBalanced(): void
    {
        $this->assertCount(24, DiscBank::BLOCKS);
        $words = [];
        foreach (DiscBank::BLOCKS as $block => $list) {
            $this->assertCount(4, $list);
            $shuffled = DiscBank::shuffled($block);
            $this->assertEqualsCanonicalizing(DiscBank::LETTERS, array_column($shuffled, 'letter'), "Bloc $block : une lettre de chaque");
            $words = array_merge($words, $list);
        }
        $this->assertCount(96, array_unique($words), 'Aucun mot répété');
        // L'ordre d'affichage varie : la première position n'est pas toujours la même lettre
        $firsts = array_map(fn ($b) => DiscBank::shuffled($b)[0]['letter'], array_keys(DiscBank::BLOCKS));
        $this->assertCount(4, array_unique($firsts));
        // 16 profils : 4 marqués + 12 combinaisons, tous complets
        $this->assertCount(16, DiscCombos::PROFILES);
        $fields = array_keys(DiscCombos::PROFILES['D']);
        foreach (DiscCombos::PROFILES as $code => $p) {
            $this->assertSame($fields, array_keys($p), "Profil $code complet");
            $this->assertCount(2, $p['figures'], "Deux figures bibliques pour $code");
            $this->assertCount(3, $p['actions']);
            if (2 === \strlen($code)) {
                $this->assertNotSame($code[0], $code[1]);
            }
        }
    }

    public function testNaturalAndAdaptedProfiles(): void
    {
        // Le plus : toujours D (adapté D) ; le moins : toujours C (naturel sans C) ; le S n'est jamais choisi
        $answers = array_fill_keys(array_map(fn ($b) => 'disc:'.$b, array_keys(DiscBank::BLOCKS)), 'DC');
        $s = DiscBank::score($answers);
        $this->assertSame(100, $s['adapted']['D']);
        $this->assertSame(0, $s['natural']['C']);
        $this->assertSame(100, array_sum($s['natural']));
        $this->assertSame(100, array_sum($s['adapted']));
        $this->assertSame('D', $s['adaptedPrimary']);
        // 29/11/2026 : réponses parfaitement cohérentes (D devant, C derrière, dans les deux colonnes) = aucune adaptation.
        // L'ancien calcul comparait des échelles différentes (0-100 % et 0-33 %) et donnait 66 points, « écart marqué ».
        $this->assertSame(0, $s['gap']);
        $this->assertTrue($s['clear']);
        $this->assertSame('Écart faible', \App\Personnalite\Psychometrie\DiscProfiles::gapReading($s['gap'], $s['clear'])[0]);

        // Mêmes choix pour le plus et pour le moins inversé : écart faible
        $mixed = [];
        foreach (array_keys(DiscBank::BLOCKS) as $b) {
            $mixed['disc:'.$b] = 0 === $b % 2 ? 'IC' : 'SC';
        }
        $m = DiscBank::score($mixed);
        $this->assertContains($m['primary'], ['I', 'S']);
        $this->assertNotNull($m['secondary']);
    }

    public function testTakeTestAndReadFullReport(): void
    {
        $client = static::createClient();
        $user = $this->createUser(pro: true);
        $client->loginUser($user);

        $crawler = $client->request('GET', '/mes-tests/questionnaire/disc');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Le plus');
        $this->assertSelectorTextContains('body', 'Le moins');

        $answers = [];
        foreach (Instruments::items('disc') as $i => $item) {
            $answers[$item['key']] = $i < 20 ? 'IC' : 'DC';
        }
        $token = $crawler->filter('input[name=_csrf_token]')->attr('value');

        // Réponse invalide (même mot pour le plus et le moins) : refusée
        $bad = $answers;
        $bad['disc:3'] = 'II';
        $client->request('POST', '/mes-tests/questionnaire/disc', ['answers' => $bad, '_csrf_token' => $token, 'startedAt' => time() - 600]);
        $this->assertResponseRedirects('/mes-tests/questionnaire/disc');
        $this->assertSame(0, $this->em()->getRepository(Assessment::class)->count(['user' => $user->getId()]));

        // Sans l'accord sur les conditions d'utilisation : refusé
        $client->request('POST', '/mes-tests/questionnaire/disc', ['answers' => $answers, '_csrf_token' => $token, 'startedAt' => time() - 600]);
        $this->assertResponseRedirects('/mes-tests/questionnaire/disc');

        $client->request('POST', '/mes-tests/questionnaire/disc', ['answers' => $answers, 'consent' => '1', '_csrf_token' => $token, 'startedAt' => time() - 600]);
        $this->assertResponseRedirects();
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
        $html = $client->getResponse()->getContent();
        foreach (['Les 16 profils DISC', 'Comment votre profil est choisi', 'Profil naturel et profil adapté', 'Sous pression', 'Comment vous percevez les autres', 'Des figures bibliques', 'Pour grandir', 'En résumé', 'Bon usage de ce rapport', 'Pas de décision importante', 'Influent'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('DiSC', $html, 'Pas de marque déposée');

        $pt = $this->em()->getRepository(ProfileTest::class)->findOneBy(['user' => $user->getId(), 'type' => 'DISC']);
        $this->assertNotNull($pt);
        $this->assertStringStartsWith('Influent', $pt->getInsights());

        // L'ancienne adresse du test et le rapport « DISC » mènent au nouveau test
        $client->request('GET', '/mes-tests/DISC/passer');
        $this->assertResponseRedirects('/mes-tests/questionnaire/disc', 301);

        $a = $this->em()->getRepository(Assessment::class)->findOneBy(['user' => $user->getId(), 'instrument' => 'disc']);
        $client->request('GET', '/mes-tests/rapport/'.$a->getId().'/pdf');
        $this->assertResponseIsSuccessful();
        $this->assertSame('application/pdf', $client->getResponse()->headers->get('Content-Type'));
    }

    public function testEveryProfileRendersAFullReport(): void
    {
        static::bootKernel();
        $builder = static::getContainer()->get(\App\Personnalite\Psychometrie\ReportBuilder::class);
        $twig = static::getContainer()->get('twig');
        foreach (array_keys(DiscCombos::PROFILES) as $code) {
            $natural = ['D' => 15, 'I' => 15, 'S' => 15, 'C' => 15];
            $natural[$code[0]] = isset($code[1]) ? 35 : 55;
            if (isset($code[1])) {
                $natural[$code[1]] = 20;
            }
            $natural[array_key_first(array_diff_key($natural, array_flip(str_split($code))))] += 100 - array_sum($natural);
            $scores = ['natural' => $natural, 'adapted' => $natural, 'most' => [], 'least' => [], 'primary' => $code[0], 'secondary' => $code[1] ?? null,
                'adaptedPrimary' => $code[0], 'gap' => 0, 'shifts' => array_fill_keys(DiscBank::LETTERS, 0)];
            $html = $twig->render('personnalite/assessment/report/pdf.html.twig', ['body' => 'personnalite/assessment/disc/_report.html.twig', 'instrument' => Instruments::CATALOG['disc'], 'slug' => 'disc',
                'assessment' => ['takenAt' => new \DateTime()], 'quality' => [], 'name' => 'Test'] + $builder->disc($scores));
            $this->assertStringContainsString(htmlspecialchars(DiscCombos::PROFILES[$code]['name'], \ENT_QUOTES), $html, $code);
            // Les mentions courtes de la « même famille » cèdent la place aux fiches complètes quand il y en a
            $hasSheet = [] !== array_filter(array_map(fn ($f) => \App\Personnalite\Psychometrie\BiblicalFigures::find($f['name']), DiscCombos::PROFILES[$code]['figures']));
            $hasSheet
                ? $this->assertStringContainsString('Ce que le texte ne montre pas', $html, "Fiche de personnage pour $code")
                : $this->assertStringContainsString('Dans la même famille', $html, "Figures de la même famille pour $code");
            $this->assertStringContainsString('Bon usage de ce rapport', $html);
        }
    }

    public function testCatalogShowsDiscInsteadOfOldStyle(): void
    {
        $this->assertContains('disc', Instruments::GROUPS['Personnalité']);
        $this->assertNotContains('style', array_merge(...array_values(Instruments::GROUPS)));
        $this->assertTrue(Instruments::exists('style'), 'Les anciens rapports restent lisibles');
    }

    /** Écart d'adaptation (29/11/2026) : seules les dimensions classées en sens inverse dans les deux profils comptent. */
    public function testAdaptationCountsOnlyInvertedPairs(): void
    {
        $blocks = array_keys(DiscBank::BLOCKS);
        // Le plus : D ; le moins : D aussi n'est pas possible, on choisit le moins I (I écarté) et le plus S une fois sur deux
        // Nature S (S jamais écarté, D souvent écarté), contexte D (D souvent choisi) : D et S s'inversent
        $answers = [];
        foreach ($blocks as $i => $b) {
            $answers['disc:'.$b] = 0 === $i % 3 ? 'SD' : (1 === $i % 3 ? 'DC' : 'DI');
        }
        $s = DiscBank::score($answers);
        // Adapté : D (16) devant S (8) ; naturel : D écarté 8 fois, S jamais : S devant D -> paire inversée
        $this->assertGreaterThan(0, $s['gap']);
        $this->assertSame(1, $s['shifts']['D'] >= 1 ? 1 : 0);
        $this->assertLessThan(0, $s['shifts']['S']);

        // Réponses dispersées (chaque dimension autant choisie et écartée) : écart non lisible
        $letters = DiscBank::LETTERS;
        $flat = [];
        foreach ($blocks as $i => $b) {
            $flat['disc:'.$b] = $letters[$i % 4].$letters[($i + 1 + intdiv($i, 4)) % 4 === $i % 4 ? ($i + 2) % 4 : ($i + 1 + intdiv($i, 4)) % 4];
        }
        $f = DiscBank::score($flat);
        $this->assertFalse($f['clear']);
        $this->assertSame('Écart non lisible', \App\Personnalite\Psychometrie\DiscProfiles::gapReading($f['gap'], $f['clear'])[0]);

        // Une passation enregistrée avec l'ancien calcul est recalculée à partir de ses réponses, sans rien réécrire
        $old = ['gap' => 66, 'primary' => 'D'] + DiscBank::score(array_fill_keys(array_map(fn ($b) => 'disc:'.$b, $blocks), 'DC'));
        unset($old['v']);
        $old['gap'] = 66;
        $this->assertSame(0, DiscBank::current($old, array_fill_keys(array_map(fn ($b) => 'disc:'.$b, $blocks), 'DC'))['gap']);
        $this->assertSame(66, DiscBank::current(['v' => 1, 'gap' => 66], [])['gap']);
    }

    /** Encadré des 16 profils (29/11/2026) : la grille complète, le profil marqué et le profil voisin près du seuil. */
    public function testSixteenProfilesMap(): void
    {
        $map = \App\Personnalite\Psychometrie\ReportBuilder::discMap('DI', ['primary' => 'D', 'secondary' => 'I', 'natural' => ['D' => 33, 'I' => 26, 'S' => 24, 'C' => 17]]);
        $this->assertCount(4, $map['rows']);
        $this->assertSame(16, array_sum(array_map('count', $map['rows'])));
        $mine = array_values(array_filter(array_merge(...$map['rows']), fn ($c) => $c['mine']));
        $this->assertSame([['code' => 'DI', 'name' => 'L\'entraîneur', 'mine' => true]], $mine);
        // Secondaire juste au-dessus du seuil : le profil seul est voisin
        $this->assertSame('D', $map['neighbor']['code']);
        // Profil seul avec une deuxième dimension juste sous le seuil
        $pure = \App\Personnalite\Psychometrie\ReportBuilder::discMap('S', ['primary' => 'S', 'secondary' => null, 'natural' => ['D' => 20, 'I' => 23, 'S' => 33, 'C' => 24]]);
        $this->assertSame('SC', $pure['neighbor']['code']);
        $this->assertFalse($pure['neighbor']['above']);
        $this->assertNull(\App\Personnalite\Psychometrie\ReportBuilder::discMap('C', ['primary' => 'C', 'secondary' => null, 'natural' => ['D' => 20, 'I' => 17, 'S' => 21, 'C' => 33]])['neighbor'] ?? null);
    }
}
