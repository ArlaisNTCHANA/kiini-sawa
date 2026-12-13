<?php

namespace App\Tests\Personnalite;

use App\Compte\Entity\User;
use App\Personnalite\Entity\ProfileTest;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Auto-évaluations à échelle (Équilibre de Vie) : la réponse choisie doit arriver au serveur. Avant le 26/11/2026,
 * un champ caché était répété à chaque bouton ; le dernier, vide, écrasait la réponse et le rapport affichait 0/10
 * partout. Depuis la version 2 (13/12/2026), le site envoie des boutons radio ; l'appli mobile garde l'ancien envoi.
 */
class ScaleAnswersTest extends WebTestCase
{
    use AccountTestTrait;

    private const DOMAINS = ['dieu', 'moi', 'famille', 'amis', 'societe', 'travail', 'ministere'];

    private KernelBrowser $client;
    private User $user;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->user = $this->createUser(pro: true);
        $this->client->loginUser($this->user);
    }

    private function tests(): array
    {
        return $this->em()->getRepository(ProfileTest::class)->findBy(['user' => $this->user->getId(), 'type' => 'EQUILIBRE']);
    }

    /** Version 2 (13/12/2026) : chaque cercle a sa satisfaction (0 à 10), son fait (5 choix) et sa place voulue (5 choix). */
    public function testEachCircleHasItsThreeQuestions(): void
    {
        $crawler = $this->client->request('GET', '/mes-tests/equilibre/passer');
        $this->assertResponseIsSuccessful();
        foreach (self::DOMAINS as $domain) {
            $this->assertCount(11, $crawler->filter('input[type="radio"][name="s['.$domain.']"]'), $domain);
            $this->assertCount(5, $crawler->filter('input[type="radio"][name="b['.$domain.']"]'), $domain);
            $this->assertCount(5, $crawler->filter('input[type="radio"][name="a['.$domain.']"]'), $domain);
        }
    }

    public function testAnswersAreScoredAsGiven(): void
    {
        $s = array_combine(self::DOMAINS, ['6', '8', '5', '7', '8', '4', '0']);
        $this->client->request('POST', '/mes-tests/equilibre/passer', ['s' => $s, 'b' => array_fill_keys(self::DOMAINS, '2'),
            'a' => array_fill_keys(self::DOMAINS, '2'), '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects();

        $result = json_decode($this->tests()[0]->getResult(), true);
        $this->assertSame(2, $result['version']);
        $this->assertSame(6, $result['s']['dieu']);
        $this->assertSame(0, $result['s']['ministere'], '0 est une réponse, pas une réponse vide');
        $this->assertCount(7, $result['s']);
    }

    public function testEmptyAnswersAreRefusedInsteadOfCountingAsZero(): void
    {
        $s = array_fill_keys(self::DOMAINS, '');
        $s['dieu'] = '7';
        $this->client->request('POST', '/mes-tests/equilibre/passer', ['s' => $s, 'b' => array_fill_keys(self::DOMAINS, '2'),
            'a' => array_fill_keys(self::DOMAINS, '2'), '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects('/mes-tests/equilibre/passer');
        $this->assertCount(0, $this->tests(), 'Rien n\'est enregistré avec des réponses manquantes');
    }

    public function testAppAnswersWithPrefixAreScored(): void
    {
        $scores = json_decode(static::getContainer()->get(\App\Personnalite\Service\PersonalityScoreService::class)
            ->calculate('EQUILIBRE', ['equilibre:dieu' => 9, 'equilibre:ministere' => 3])['result'], true);
        $this->assertSame(9, $scores['dieu']);
        $this->assertSame(3, $scores['ministere']);
    }

    public function testAnOldEightDomainResultStillReads(): void
    {
        $old = ['sante' => 6, 'famille' => 8, 'finances' => 5, 'carriere' => 7, 'spiritualite' => 8, 'social' => 4, 'personnel' => 6, 'loisirs' => 4];
        $test = (new ProfileTest())->setUser($this->user)->setType('EQUILIBRE')->setResult(json_encode($old))->setInsights('')->setDate(new \DateTime());
        $this->em()->persist($test);
        $this->em()->flush();
        $report = static::getContainer()->get(\App\Personnalite\Service\SelfAssessmentReport::class)->build($test);
        $this->assertCount(8, $report['areas']);
        $this->assertSame('Vie spirituelle', $report['areas']['spiritualite']['label']);
    }
}
