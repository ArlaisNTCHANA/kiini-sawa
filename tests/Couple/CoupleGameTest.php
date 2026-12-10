<?php

namespace App\Tests\Couple;

use App\Couple\Entity\CoupleGame;
use App\Couple\Service\CoupleGameCatalog;
use App\Couple\Service\CoupleService;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Nos jeux à deux » (Le Salon · Sanctuaire du Couple, 10/12/2026) :
 * paquets YAML évolutifs, réponses secrètes, devinettes, révélation carte par carte et bilan final.
 */
class CoupleGameTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function activeCouple(): array
    {
        $couples = static::getContainer()->get(CoupleService::class);
        $a = $this->createUser(pro: true);
        $b = $this->createUser(pro: true);
        $couple = $couples->create($a, null);
        $couples->join($b, $couple, true);

        return [$couple, $a, $b];
    }

    private function csrf(string $url): string
    {
        $crawler = $this->client->request('GET', $url);

        return $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
    }

    public function testFullTwoPlayerGameFlowFromStartToSummary(): void
    {
        [, $a, $b] = $this->activeCouple();
        $catalog = static::getContainer()->get(CoupleGameCatalog::class);
        $deck = $catalog->find('du-rire-au-coeur');
        $this->assertNotNull($deck);
        $this->assertCount(6, $deck['questions']);

        // A ouvre le Salon, voit la carte « Nos jeux à deux », puis lance le paquet « Du rire au cœur »
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/salon');
        $this->assertSelectorTextContains('#jeux', 'Nos jeux à deux');

        $token = $this->csrf('/couple/salon/jeux');
        $this->client->request('POST', '/couple/salon/jeux/commencer', ['deck' => 'du-rire-au-coeur', '_csrf_token' => $token]);
        $this->assertResponseRedirects();
        $playUrl = (string) $this->client->getResponse()->headers->get('Location');
        preg_match('/(\d+)$/', $playUrl, $m);
        $gameId = (int) $m[1];

        // Étape 1 (A) : ses vraies réponses (secrètes)
        $answersA = [];
        $guessesA = [];
        foreach ($deck['questions'] as $i => $q) {
            $answersA[$q['id']] = 'Vraie réponse A '.($i + 1);
            $guessesA[$q['id']] = 'Devinette A '.($i + 1);
        }
        $tokenA = $this->csrf($playUrl);
        $this->client->request('POST', '/couple/salon/jeux/'.$gameId.'/reponses', ['answers' => $answersA, '_csrf_token' => $tokenA]);
        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('main', 'Étape 2');

        // Étape 2 (A) : ses devinettes -> passe en attente de B (sans dévoiler les réponses)
        $this->client->request('POST', '/couple/salon/jeux/'.$gameId.'/devinettes', ['guesses' => $guessesA, '_csrf_token' => $tokenA]);
        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('main', 'En attente de '.$b->getDisplayName());

        // B joue ses vraies réponses puis ses devinettes -> le jeu passe en REVEALING
        $this->client->loginUser($b);
        $tokenB = $this->csrf($playUrl);
        $answersB = [];
        $guessesB = [];
        foreach ($deck['questions'] as $i => $q) {
            $answersB[$q['id']] = 'Vraie réponse B '.($i + 1);
            $guessesB[$q['id']] = 'Devinette B '.($i + 1);
        }
        $this->client->request('POST', '/couple/salon/jeux/'.$gameId.'/reponses', ['answers' => $answersB, '_csrf_token' => $tokenB]);
        $this->client->request('POST', '/couple/salon/jeux/'.$gameId.'/devinettes', ['guesses' => $guessesB, '_csrf_token' => $tokenB]);

        // Phase 3 : révélation carte par carte (6 cartes)
        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('#revelation', 'Carte 1 sur 6');
        $this->assertSelectorTextContains('#revelation', 'Vraie réponse A 1');
        $this->assertSelectorTextContains('#revelation', 'Vraie réponse B 1');

        foreach ($deck['questions'] as $i => $q) {
            $this->client->request('POST', '/couple/salon/jeux/'.$gameId.'/reveler', [
                'qid' => $q['id'],
                'verdictA' => 0 === $i ? 'hit' : 'close',
                'verdictB' => 'surprise',
                'move' => $i + 1 < \count($deck['questions']) ? 'next' : 'finish',
                '_csrf_token' => $tokenB,
            ]);
        }

        // Bilan final + historique « Nos soirées jeu »
        $this->em()->clear();
        $game = $this->em()->find(CoupleGame::class, $gameId);
        $this->assertSame(CoupleGame::STATUS_FINISHED, $game->getStatus());
        $this->assertSame(['hit' => 1, 'close' => 5, 'surprise' => 6], $game->summary());

        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('#bilan', 'Un beau moment de complicité');
        $this->assertSelectorTextContains('main', 'Relire toutes nos cartes');

        $this->client->request('GET', '/couple/salon/jeux');
        $this->assertSelectorTextContains('#soirees', 'Du rire au cœur');
    }
}
