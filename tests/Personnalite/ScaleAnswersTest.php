<?php

namespace App\Tests\Personnalite;

use App\Compte\Entity\User;
use App\Personnalite\Entity\PersonalityAnswer;
use App\Personnalite\Entity\PersonalityQuestion;
use App\Personnalite\Entity\ProfileTest;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Auto-évaluations à échelle 1-10 (Équilibre de Vie, Hygiène de Vie) : la réponse choisie doit arriver
 * au serveur. Avant le 26/11/2026, un champ caché était répété à chaque bouton ; le dernier, vide,
 * écrasait la réponse et le rapport affichait 0/10 partout.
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
        $em = $this->em();
        if (0 === $em->getRepository(PersonalityQuestion::class)->count(['testType' => 'EQUILIBRE'])) {
            foreach (self::DOMAINS as $i => $domain) {
                $q = (new PersonalityQuestion())->setTestType('EQUILIBRE')->setCategory($domain)->setQuestion('Note pour '.$domain)->setSortOrder($i);
                for ($v = 1; $v <= 10; ++$v) {
                    $q->addAnswer((new PersonalityAnswer())->setText((string) $v)->setValue((string) $v)->setSortOrder($v));
                }
                $em->persist($q);
            }
            $em->flush();
        }
        $this->user = $this->createUser(pro: true);
        $this->client->loginUser($this->user);
    }

    protected function tearDown(): void
    {
        $em = $this->em();
        foreach ($em->getRepository(PersonalityQuestion::class)->findBy(['testType' => 'EQUILIBRE']) as $q) {
            $em->remove($q);
        }
        $em->flush();
        parent::tearDown();
    }

    private function tests(): array
    {
        return $this->em()->getRepository(ProfileTest::class)->findBy(['user' => $this->user->getId(), 'type' => 'EQUILIBRE']);
    }

    public function testEachScaleQuestionHasASingleHiddenField(): void
    {
        $crawler = $this->client->request('GET', '/mes-tests/equilibre/passer');
        $this->assertResponseIsSuccessful();
        foreach (self::DOMAINS as $domain) {
            $this->assertCount(1, $crawler->filter('input[type="hidden"][name="answers['.$domain.']"]'), $domain);
        }
    }

    public function testAnswersAreScoredAsGiven(): void
    {
        $answers = array_combine(self::DOMAINS, ['6', '8', '5', '7', '8', '4', '4']);
        $this->client->request('POST', '/mes-tests/equilibre/passer', ['answers' => $answers, '_csrf_token' => FixedCsrfTokenManager::VALUE]);
        $this->assertResponseRedirects('/mes-tests/equilibre/resultats');

        $scores = json_decode($this->tests()[0]->getResult(), true);
        $this->assertSame(6, $scores['dieu']);
        $this->assertSame(4, $scores['ministere']);
        $this->assertCount(7, $scores);
    }

    public function testEmptyAnswersAreRefusedInsteadOfCountingAsZero(): void
    {
        $answers = array_fill_keys(self::DOMAINS, '');
        $answers['dieu'] = '7';
        $this->client->request('POST', '/mes-tests/equilibre/passer', ['answers' => $answers, '_csrf_token' => FixedCsrfTokenManager::VALUE]);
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
