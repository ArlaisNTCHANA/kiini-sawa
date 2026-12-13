<?php

namespace App\Tests\Personnalite;

use App\Mobile\Service\MobileTestSerializer;
use App\Personnalite\Entity\ProfileTest;
use App\Personnalite\Psychometrie\Content;
use App\Personnalite\Service\EquilibreV2;
use App\Personnalite\Service\PersonalityScoreService;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Équilibre de Vie, version 2 (spécification du 13/12/2026) : calcul (taille, forme, cercle prioritaire, creux choisi,
 * alerte, observations), parcours en trois parties, rapport, et lecture des anciens résultats.
 */
class EquilibreV2Test extends WebTestCase
{
    use AccountTestTrait;

    private const KEYS = ['dieu', 'moi', 'famille', 'amis', 'societe', 'travail', 'ministere'];

    /** Satisfactions, faits et places dans l'ordre des cercles. Place : 0 Très petite … 2 Moyenne … 4 Très grande. */
    private static function data(array $s, ?array $a = null, ?array $b = null, array $extra = []): array
    {
        return ['version' => 2, 's' => array_combine(self::KEYS, $s), 'b' => array_combine(self::KEYS, $b ?? array_fill(0, 7, 2)),
            'a' => array_combine(self::KEYS, $a ?? array_fill(0, 7, 2))] + $extra;
    }

    // ── Calcul ──────────────────────────────────────────────────────────────

    public function testTheFourWheelProfiles(): void
    {
        $this->assertSame('pleine_ronde', EquilibreV2::analyse(self::data([8, 8, 8, 8, 8, 8, 8]))['profile']);
        $this->assertSame('pleine_cahote', EquilibreV2::analyse(self::data([9, 9, 9, 9, 9, 9, 2]))['profile']);
        $this->assertSame('ronde_petite', EquilibreV2::analyse(self::data([4, 4, 4, 4, 4, 4, 4]))['profile']);
        $this->assertSame('a_reprendre', EquilibreV2::analyse(self::data([1, 8, 2, 7, 3, 5, 4]))['profile']);
        // Forme régulière jusqu'à 3 inclus ; taille = moyenne à une décimale
        $r = EquilibreV2::analyse(self::data([5, 8, 5, 8, 5, 8, 8]));
        $this->assertSame(3, $r['shape']);
        $this->assertSame(6.7, $r['size']);
        $this->assertSame('pleine_ronde', $r['profile']);
    }

    public function testThePriorityIsTheLargestPositiveGap(): void
    {
        // Dieu : 3 pour une place très grande (10), écart 7 ; Famille : 4 pour une grande place (8), écart 4
        $r = EquilibreV2::analyse(self::data([3, 7, 4, 7, 7, 7, 7], [4, 2, 3, 2, 2, 2, 2]));
        $this->assertSame('dieu', $r['priority']);
        $this->assertSame(['dieu', 'famille'], $r['candidates']);
        $this->assertSame(7, $r['gap']['dieu']);
        $this->assertSame(0, $r['gap']['moi'], 'Seul un écart positif compte');

        // Même écart : la satisfaction la plus basse l'emporte
        $r = EquilibreV2::analyse(self::data([4, 2, 7, 7, 7, 7, 7], [4, 3, 2, 2, 2, 2, 2]));
        $this->assertSame('moi', $r['priority']);

        // Même écart et même satisfaction : la personne choisit
        $tie = self::data([3, 7, 7, 3, 7, 7, 7], [4, 2, 2, 4, 2, 2, 2]);
        $r = EquilibreV2::analyse($tie);
        $this->assertTrue($r['needsChoice']);
        $this->assertSame(['dieu', 'amis'], $r['tie']);
        $this->assertNull($r['priority']);
        $this->assertSame('amis', EquilibreV2::analyse(['choice' => 'amis'] + $tie)['priority']);

        // Aucun écart au-dessus de 1 : pas de priorité (« entretenir »)
        $r = EquilibreV2::analyse(self::data([5, 8, 8, 8, 8, 8, 8]));
        $this->assertSame(1, $r['gap']['dieu']);
        $this->assertNull($r['priority']);
        $this->assertNull(EquilibreV2::nextStep(self::data([5, 8, 8, 8, 8, 8, 8])));
    }

    public function testAChosenDipProposesTheNextCircle(): void
    {
        $base = self::data([3, 7, 4, 7, 7, 7, 7], [4, 2, 3, 2, 2, 2, 2]);
        $dip = fn (int $since, int $chosen) => EquilibreV2::analyse(['followUp' => ['circle' => 'dieu', 'since' => $since, 'chosen' => $chosen]] + $base);

        $this->assertTrue($dip(0, 0)['chosenDip']);
        $this->assertSame('famille', $dip(1, 0)['focus']);
        $this->assertFalse($dip(2, 0)['chosenDip'], 'Environ un an : ce n\'est plus un creux de saison');
        $this->assertFalse($dip(0, 1)['chosenDip'], 'Subi : pas un creux choisi');
        $this->assertSame('dieu', $dip(0, 1)['focus']);
    }

    public function testAlertAndObservations(): void
    {
        $this->assertTrue(EquilibreV2::analyse(self::data([8, 3, 8, 8, 8, 8, 8]))['alert'], 'Moi à 3 ou moins');
        $this->assertFalse(EquilibreV2::analyse(self::data([3, 8, 3, 8, 8, 8, 8]))['alert'], 'Deux cercles bas, Moi compris non');
        $this->assertTrue(EquilibreV2::analyse(self::data([3, 8, 3, 2, 8, 8, 8]))['alert'], 'Trois cercles à 3 ou moins');

        $r = EquilibreV2::analyse(self::data([8, 8, 4, 5, 8, 7, 7], null, [0, 2, 4, 4, 1, 3, 2]));
        $this->assertTrue($r['observations']['dieu'], 'Note haute, habitude rare');
        $this->assertFalse($r['observations']['moi']);
        $this->assertTrue($r['observations']['famille'], 'Note basse, habitude fréquente');
        $this->assertFalse($r['observations']['amis'], '5 n\'est pas une note basse');
        $this->assertTrue($r['observations']['societe']);
    }

    public function testTheSavedSentenceUsesTheSameThresholdAsTheLevels(): void
    {
        // 7,3 de moyenne : « à consolider » (moins de 7,5) ; la phrase disait « bonne harmonie » dès 7 jusqu'au 13/12/2026
        $calc = static::getContainer()->get(PersonalityScoreService::class)
            ->calculate('EQUILIBRE', ['dieu' => 7, 'moi' => 7, 'famille' => 7, 'amis' => 7, 'societe' => 7, 'travail' => 8, 'ministere' => 8]);
        $this->assertStringContainsString('Équilibre fragile à renforcer.', $calc['insights']);
        $this->assertStringContainsString('Bonne harmonie globale.', EquilibreV2::insights(7.5));
    }

    public function testTextsAreEditableInTheAdministration(): void
    {
        $leaves = Content::leaves('self.equilibre_v2');
        $this->assertSame('Équilibre de Vie : les sept cercles de votre vie', $leaves['intro.title']);
        $this->assertSame('Plusieurs fois par semaine', $leaves['circles.amis.choices.4']);
        $this->assertArrayHasKey('profiles.a_reprendre.text', $leaves);
    }

    // ── Parcours et rapport ────────────────────────────────────────────────

    private function post(KernelBrowser $client, string $url, array $fields): void
    {
        $client->request('POST', $url, $fields + ['_csrf_token' => FixedCsrfTokenManager::VALUE]);
    }

    private function submit(KernelBrowser $client, array $data): ProfileTest
    {
        $this->post($client, '/mes-tests/equilibre/passer', ['s' => $data['s'], 'b' => $data['b'], 'a' => $data['a']]);
        $tests = $this->em()->getRepository(ProfileTest::class)->findBy(['type' => 'EQUILIBRE'], ['id' => 'DESC'], 1);

        return $tests[0];
    }

    public function testTheWholeJourney(): void
    {
        $client = static::createClient();
        $user = $this->createUser(pro: true);
        $client->loginUser($user);

        $client->request('GET', '/mes-tests/');
        $this->assertSelectorTextContains('main', '25 réponses · Auto-évaluation');
        $client->request('GET', '/mes-tests/equilibre/passer');
        $this->assertSelectorTextContains('main', 'Équilibre de Vie : les sept cercles de votre vie');
        $this->assertSelectorTextContains('main', 'Environ 5 minutes. Répondez selon ce que vous avez vécu ces quatre dernières semaines');
        $this->assertSelectorTextContains('main', 'Combien de jours avez-vous pris un moment de prière ou de lecture de la Bible ?');
        $this->assertSelectorTextContains('main', 'Pour la saison que vous vivez, quelle place voulez-vous donner à chaque cercle ?');

        // Dieu à 3 pour une très grande place ; Amis à 8 mais « Jamais » de vraie conversation (observation)
        $test = $this->submit($client, self::data([3, 7, 7, 8, 7, 7, 7], [4, 2, 2, 2, 2, 2, 2], [2, 2, 2, 0, 2, 2, 2]));
        $this->assertResponseRedirects('/mes-tests/equilibre/suite/'.$test->getId());
        $this->assertSame(EquilibreV2::insights(6.6), $test->getInsights());

        $client->request('GET', '/mes-tests/equilibre/suite/'.$test->getId());
        $this->assertSelectorTextContains('main', 'Depuis combien de temps le cercle Dieu est-il à ce niveau ?');
        $this->assertSelectorTextContains('main', 'Satisfaction 3 / 10 · Place voulue 10 / 10 · Écart 7');
        $this->post($client, '/mes-tests/equilibre/suite/'.$test->getId(), ['since' => '2', 'chosen' => '1']);
        $this->assertResponseRedirects('/mes-tests/equilibre/suite/'.$test->getId());

        $client->request('GET', '/mes-tests/equilibre/suite/'.$test->getId());
        $this->assertSelectorTextContains('main', 'Vous avez noté Dieu à 3. Qu\'est-ce qui serait différent dans votre semaine si vous étiez à 4 ?');
        $this->assertSelectorTextContains('main', 'Lire un psaume chaque matin pendant une semaine');
        $this->assertSelectorTextContains('main', 'Qu\'allez-vous faire concrètement dans les 7 prochains jours, et quand ? Une seule chose suffit.');
        // Une réponse manquante (le jour) : rien n'est enregistré
        $this->post($client, '/mes-tests/equilibre/suite/'.$test->getId(), ['action' => '0', 'moment' => 'Le soir']);
        $this->assertResponseRedirects('/mes-tests/equilibre/suite/'.$test->getId());
        $this->post($client, '/mes-tests/equilibre/suite/'.$test->getId(), ['different' => 'Je prierais avant de lire mes messages.', 'action' => '0', 'day' => 'Mardi', 'moment' => 'Le soir']);
        $this->assertResponseRedirects('/mes-tests/equilibre/resultats/'.$test->getId());

        $client->request('GET', '/mes-tests/equilibre/resultats/'.$test->getId());
        $this->assertResponseIsSuccessful();
        foreach (['Une roue pleine qui cahote', 'Votre cercle prioritaire', 'Satisfaction 3 / 10 · Place voulue 10 / 10 · Écart 7',
            'Environ un an · Non, je le subis', 'Je prierais avant de lire mes messages.', 'Lire un psaume chaque matin pendant une semaine · Mardi, le soir',
            'En parler à votre Partenaire de Redevabilité', 'Faire le point sur ce cercle dans 30 jours ; refaire le test complet dans 3 mois',
            'Cercle par cercle', 'Votre note et vos habitudes ne racontent pas la même histoire. Qu\'en pensez-vous ?',
            'Vous avez évalué de 0 à 10 votre satisfaction', 'Place voulue : très grande', 'Bon usage de ce rapport', 'Ajouter à mes rituels',
            'Votre réponse : jamais', 'Votre corps, votre sommeil, vos émotions, votre repos.', 'plus le cercle est satisfaisant', 'Un cercle bas ne signifie pas un échec'] as $text) {
            $this->assertSelectorTextContains('main', $text);
        }
        $html = (string) $client->getResponse()->getContent();
        foreach (['Vos trois priorités', 'vie sociale', 'Domaine par domaine', 'Certains domaines sont très bas', 'plus le domaine',
            'Un domaine bas', 'seul responsable', 'Ce n\'est pas un test', 'car elles reflètent'] as $text) {
            $this->assertStringNotContainsString($text, $html);
        }
        $client->request('GET', '/mes-tests/equilibre/resultats/pdf?id='.$test->getId());
        $this->assertResponseHeaderSame('content-type', 'application/pdf');

        // La suite et le résultat d'un autre membre restent privés
        $client->loginUser($this->createUser());
        $client->request('GET', '/mes-tests/equilibre/suite/'.$test->getId());
        $this->assertResponseStatusCodeSame(404);
    }

    public function testChosenDipTieAndNothingToWorkOn(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser(pro: true));

        // Creux choisi sur Dieu (voulu, depuis quelques mois) : les questions 3 et 4 portent sur Famille
        $test = $this->submit($client, self::data([3, 7, 4, 7, 7, 7, 7], [4, 2, 3, 2, 2, 2, 2]));
        $this->post($client, '/mes-tests/equilibre/suite/'.$test->getId(), ['since' => '1', 'chosen' => '0']);
        $client->request('GET', '/mes-tests/equilibre/suite/'.$test->getId());
        $this->assertSelectorTextContains('main', 'Vous avez noté Famille à 4.');
        $this->assertSelectorTextContains('main', 'Vous avez choisi de donner moins de place au cercle Dieu pendant un temps : c\'est un choix, pas un oubli.');
        $this->post($client, '/mes-tests/equilibre/suite/'.$test->getId(), ['action' => 'autre', 'action_text' => 'Appeler ma sœur', 'day' => 'Samedi', 'moment' => 'Le matin']);
        $client->request('GET', '/mes-tests/equilibre/resultats/'.$test->getId());
        $this->assertSelectorTextContains('main', 'Nous vous proposons donc de travailler plutôt le cercle Famille : c\'est là que l\'écart');
        $this->assertSelectorTextContains('main', 'Appeler ma sœur · Samedi, le matin');

        // Égalité parfaite entre Dieu et Amis : la personne choisit
        $test = $this->submit($client, self::data([3, 7, 7, 3, 7, 7, 7], [4, 2, 2, 4, 2, 2, 2]));
        $client->request('GET', '/mes-tests/equilibre/suite/'.$test->getId());
        $this->assertSelectorTextContains('main', 'Plusieurs cercles arrivent à égalité');
        $this->post($client, '/mes-tests/equilibre/suite/'.$test->getId(), ['choice' => 'moi']);
        $this->assertNull(json_decode((string) $this->em()->getRepository(ProfileTest::class)->find($test->getId())->getResult(), true)['choice'] ?? null, 'Seul un cercle à égalité peut être choisi');
        $this->post($client, '/mes-tests/equilibre/suite/'.$test->getId(), ['choice' => 'amis']);
        $client->request('GET', '/mes-tests/equilibre/suite/'.$test->getId());
        $this->assertSelectorTextContains('main', 'Depuis combien de temps le cercle Amis est-il à ce niveau ?');

        // Aucun écart au-dessus de 1 : directement au rapport, message « entretenir »
        $test = $this->submit($client, self::data([8, 8, 8, 8, 8, 8, 8]));
        $this->assertResponseRedirects('/mes-tests/equilibre/resultats/'.$test->getId());
        $client->request('GET', '/mes-tests/equilibre/resultats/'.$test->getId());
        $this->assertSelectorTextContains('main', 'Une roue pleine et ronde');
        $this->assertSelectorTextContains('main', 'votre enjeu est d\'entretenir ce qui va bien');
    }

    public function testOlderResultsAndTheMobileAppStillWork(): void
    {
        $client = static::createClient();
        $user = $this->createUser(pro: true);
        $client->loginUser($user);
        $em = $this->em();

        // Sept cercles notés de 1 à 10 (avant le 13/12/2026, et toujours l'appli mobile) : ancien rapport, inchangé
        $old = (new ProfileTest())->setUser($user)->setType('EQUILIBRE')->setDate(new \DateTime('-2 months'))->setInsights('')
            ->setResult(json_encode(['dieu' => 3, 'moi' => 7, 'famille' => 6, 'amis' => 8, 'societe' => 5, 'travail' => 7, 'ministere' => 4]));
        $em->persist($old);
        $em->flush();
        $client->request('GET', '/mes-tests/equilibre/resultats/'.$old->getId());
        $this->assertSelectorTextContains('main', 'Vos trois priorités');

        // Un résultat version 2 se lit aussi dans l'API mobile, sous la même forme qu'avant
        $new = $this->submit($client, self::data([3, 7, 7, 8, 7, 7, 7], [4, 2, 2, 2, 2, 2, 2]));
        $json = static::getContainer()->get(MobileTestSerializer::class)->serializeAutoEvaluationReport($new);
        $this->assertSame('equilibre', $json['slug']);
        $this->assertSame(EquilibreV2::insights(6.6), $json['insights']);

        // « Mon évolution » ne compare pas deux questionnaires différents
        $client->request('GET', '/mes-tests/evolution/equilibre');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Une seule passation');
    }
}
