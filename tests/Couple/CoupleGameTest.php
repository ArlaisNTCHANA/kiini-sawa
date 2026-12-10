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
 * paquets YAML évolutifs (textes modifiables), réponses secrètes, devinettes, chacun réagit à la devinette faite sur lui, bilan.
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

        // Chacun réagit seulement à la devinette faite sur lui, à son rythme
        $this->assertSelectorCount(3, '#revelation input[name="verdict"]');
        $react = function (string $token, \Closure $verdict) use ($deck, $gameId): void {
            foreach ($deck['questions'] as $i => $q) {
                $this->client->request('POST', '/couple/salon/jeux/'.$gameId.'/reveler', [
                    'qid' => $q['id'], 'carte' => $i + 1, 'verdict' => $verdict($i),
                    'move' => $i + 1 < \count($deck['questions']) ? 'next' : 'finish',
                    '_csrf_token' => $token,
                ]);
            }
        };
        $react($tokenB, fn (int $i) => 'surprise');
        $this->em()->clear();
        $this->assertSame(CoupleGame::STATUS_REVEALING, $this->em()->find(CoupleGame::class, $gameId)->getStatus());
        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('#bilan', 'Le bilan sera complet quand');

        $this->client->loginUser($this->findUser($a->getEmail()));
        $react($tokenA, fn (int $i) => 0 === $i ? 'hit' : 'close');

        // Bilan final + historique « Nos soirées jeu »
        $this->em()->clear();
        $game = $this->em()->find(CoupleGame::class, $gameId);
        $this->assertSame(CoupleGame::STATUS_FINISHED, $game->getStatus());
        $this->assertSame(['hit' => 1, 'close' => 5, 'surprise' => 6], $game->summary());
        // B a réagi à la devinette de A sur lui (côté « a »), A à celle de B (côté « b »)
        $this->assertSame(['a' => 'surprise', 'b' => 'hit'], $game->getVerdicts()['q1']);

        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('#bilan', 'Un beau moment de complicité');
        $this->assertSelectorTextContains('main', 'Relire toutes nos cartes');

        // Une « belle surprise » se garde pour le prochain Salon
        $form = $this->client->getCrawler()->filter('#cartes form input[name="source"][value="jeu"]')->first()->closest('form');
        $text = $form->filter('input[name="text"]')->attr('value');
        $this->client->request('POST', '/couple/salon/sujets', ['source' => 'jeu', 'jeu' => $gameId, 'text' => $text, '_csrf_token' => $tokenA]);
        $this->assertResponseRedirects('/couple/salon/jeux/'.$gameId.'#cartes');
        $this->client->request('GET', '/couple/salon');
        $this->assertSelectorTextContains('#a-aborder', 'Du rire au cœur');
        $this->assertSelectorTextContains('#a-aborder', 'd\'un jeu à deux');

        $this->client->request('GET', '/couple/salon/jeux');
        $this->assertSelectorTextContains('#soirees', 'Du rire au cœur');
    }

    /** Une seule partie en cours par paquet, une seule notification ; une réaction inconnue est refusée. */
    public function testOneRunningGamePerDeckAndStrictReactions(): void
    {
        [$couple, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $token = $this->csrf('/couple/salon/jeux');
        $ids = [];
        for ($i = 0; $i < 2; ++$i) {
            $this->client->request('POST', '/couple/salon/jeux/commencer', ['deck' => 'notre-histoire', '_csrf_token' => $token]);
            preg_match('/(\d+)$/', (string) $this->client->getResponse()->headers->get('Location'), $m);
            $ids[] = (int) $m[1];
        }
        $this->assertSame($ids[0], $ids[1]);
        $this->assertSame(1, $this->em()->getRepository(\App\Notification\Entity\Notification::class)->count(['user' => $b, 'actionUrl' => '/couple/salon/jeux/'.$ids[0]]));

        $game = $this->em()->find(CoupleGame::class, $ids[0]);
        $service = static::getContainer()->get(\App\Couple\Service\CoupleGameService::class);
        $all = array_fill_keys(['q1', 'q2', 'q3', 'q4', 'q5', 'q6'], 'x');
        foreach ([$a, $b] as $u) {
            $u = $this->findUser($u->getEmail());
            $game = $this->em()->find(CoupleGame::class, $ids[0]);
            $service->saveAnswers($game, $u, $all);
            $service->saveGuesses($game, $u, $all);
        }
        $this->assertSame(CoupleGame::STATUS_REVEALING, $game->getStatus());
        foreach ([['q9', 'hit'], ['q1', 'bravo']] as [$qid, $verdict]) {
            try {
                $service->react($game, $this->findUser($a->getEmail()), $qid, $verdict);
                $this->fail('Réaction acceptée : '.$qid.' '.$verdict);
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame([], $game->getVerdicts());
    }

    /** Les cartes sont modifiables dans Admin › Textes du site. */
    public function testCardsAreEditableSiteTexts(): void
    {
        $catalog = static::getContainer()->get(\App\Contenu\Service\SiteTextCatalog::class);
        $entry = $catalog->find('couple.jeux.foi-et-reves.q1.moi');
        $this->assertNotNull($entry);
        $this->assertStringContainsString('verset', $entry['default']);
        $this->assertSame('content/couple/jeux.yaml', $entry['source']);
        $this->assertNotNull($catalog->find('couple.jeux.foi-et-reves.titre'));
    }
}
