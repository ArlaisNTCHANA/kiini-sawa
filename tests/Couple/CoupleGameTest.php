<?php

namespace App\Tests\Couple;

use App\Couple\Entity\CoupleGame;
use App\Couple\Service\CoupleGameCatalog;
use App\Couple\Service\CoupleGameService;
use App\Couple\Service\CoupleService;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Nos jeux à deux » (Le Salon · Sanctuaire du Couple) :
 * - Catégories 2 & 3 (Connaissance de l'autre, Ce que tu penses de moi) : mode 1 rôle par partie + inversion.
 * - Catégorie 1 (Souvenirs & espérances communes) : mode comparaison directe sans devinette.
 */
final class CoupleGameTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @return array{\App\Couple\Entity\Couple, \App\Compte\Entity\User, \App\Compte\Entity\User} */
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

    /** Mode 1 rôle (Connaissance / Ce que tu penses de moi) : A répond, B devine, A réagit, puis bouton « Inverser les rôles ». */
    public function testSpotlightOneRoleGameFlowAndRoleReversal(): void
    {
        [, $a, $b] = $this->activeCouple();
        $catalog = static::getContainer()->get(CoupleGameCatalog::class);
        $deck = $catalog->find('ce-que-tu-penses-de-moi');
        $this->assertNotNull($deck);
        $this->assertCount(6, $deck['questions']);

        // A ouvre le catalogue des 3 catégories et lance « Ce que tu penses de moi »
        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/salon/jeux');
        $this->assertSelectorTextContains('#paquets', 'Souvenirs & espérances communes');
        $this->assertSelectorTextContains('#paquets', 'Connaissance de l\'autre');
        $this->assertSelectorTextContains('#paquets', 'Ce que tu penses de moi');

        $token = $this->csrf('/couple/salon/jeux');
        $this->client->request('POST', '/couple/salon/jeux/commencer', ['deck' => 'ce-que-tu-penses-de-moi', '_csrf_token' => $token]);
        $this->assertResponseRedirects();
        $playUrl = (string) $this->client->getResponse()->headers->get('Location');
        preg_match('/(\d+)$/', $playUrl, $m);
        $gameId = (int) $m[1];

        // A (sujet) écrit ses 6 réponses en secret -> attend directement B (pas d'étape devinette pour A)
        $answersA = [];
        $guessesB = [];
        foreach ($deck['questions'] as $i => $q) {
            $answersA[$q['id']] = 'Vraie confidence A '.($i + 1);
            $guessesB[$q['id']] = 'Devinette B '.($i + 1);
        }
        $tokenA = $this->csrf($playUrl);
        $this->client->request('POST', '/couple/salon/jeux/'.$gameId.'/reponses', ['answers' => $answersA, '_csrf_token' => $tokenA]);
        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('main', 'En attente de '.$b->getDisplayName());

        // B (devineur) voit directement les devinettes et valide -> la partie passe en REVEALING
        $this->client->loginUser($b);
        $tokenB = $this->csrf($playUrl);
        $this->assertSelectorTextContains('main', 'Que va répondre '.$a->getDisplayName());
        $this->client->request('POST', '/couple/salon/jeux/'.$gameId.'/devinettes', ['guesses' => $guessesB, '_csrf_token' => $tokenB]);

        // Révélation progressive : rôle affiché, seul A (sujet) a les boutons de verdict
        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('#revelation', $b->getDisplayName().' lit la question à '.$a->getDisplayName());
        $this->assertSelectorCount(0, '#revelation input[name="verdict"]');

        $this->client->loginUser($this->findUser($a->getEmail()));
        $this->client->request('GET', $playUrl);
        $this->assertSelectorCount(3, '#revelation input[name="verdict"]');
        foreach ($deck['questions'] as $i => $q) {
            $this->client->request('POST', '/couple/salon/jeux/'.$gameId.'/reveler', [
                'qid' => $q['id'],
                'carte' => $i + 1,
                'verdict' => 0 === $i ? 'surprise' : 'hit',
                'move' => $i + 1 < \count($deck['questions']) ? 'next' : 'finish',
                '_csrf_token' => $tokenA,
            ]);
        }

        // Partie terminée dès que A a réagi aux 6 cartes -> bouton « Inverser les rôles » + envoi au Salon
        $this->em()->clear();
        $game = $this->em()->find(CoupleGame::class, $gameId);
        $this->assertSame(CoupleGame::STATUS_FINISHED, $game->getStatus());
        $this->assertSame(['hit' => 5, 'close' => 0, 'surprise' => 1], $game->summary());

        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('#bilan', 'Inverser les rôles : au tour de '.$b->getDisplayName());

        // Une « belle surprise » se garde pour le prochain Salon
        $form = $this->client->getCrawler()->filter('#cartes form input[name="source"][value="jeu"]')->first()->closest('form');
        $text = $form->filter('input[name="text"]')->attr('value');
        $this->client->request('POST', '/couple/salon/sujets', ['source' => 'jeu', 'jeu' => $gameId, 'text' => $text, '_csrf_token' => $tokenA]);
        $this->assertResponseRedirects('/couple/salon/jeux/'.$gameId.'#cartes');
        $this->client->request('GET', '/couple/salon');
        $this->assertSelectorTextContains('#a-aborder', 'Ce que tu penses de moi');
    }

    /** Mode comparaison (Souvenirs & espérances communes) : chacun répond sans devinette, puis comparaison et bilan. */
    public function testCompareModeForSharedMemoriesAndHopes(): void
    {
        [, $a, $b] = $this->activeCouple();
        $deck = static::getContainer()->get(CoupleGameCatalog::class)->find('nos-esperances');
        $this->assertNotNull($deck);

        $this->client->loginUser($a);
        $token = $this->csrf('/couple/salon/jeux');
        $this->client->request('POST', '/couple/salon/jeux/commencer', ['deck' => 'nos-esperances', '_csrf_token' => $token]);
        preg_match('/(\d+)$/', (string) $this->client->getResponse()->headers->get('Location'), $m);
        $gameId = (int) $m[1];
        $playUrl = '/couple/salon/jeux/'.$gameId;

        $all = array_fill_keys(['q1', 'q2', 'q3', 'q4', 'q5', 'q6'], 'Notre rêve partagé');
        $tokenA = $this->csrf($playUrl);
        $this->client->request('POST', $playUrl.'/reponses', ['answers' => $all, '_csrf_token' => $tokenA]);
        $this->client->request('GET', $playUrl);
        $this->assertSelectorTextContains('main', 'En attente de '.$b->getDisplayName());

        $this->client->loginUser($b);
        $tokenB = $this->csrf($playUrl);
        $this->client->request('POST', $playUrl.'/reponses', ['answers' => $all, '_csrf_token' => $tokenB]);

        $this->em()->clear();
        $this->assertSame(CoupleGame::STATUS_REVEALING, $this->em()->find(CoupleGame::class, $gameId)->getStatus());

        // Les deux réagissent aux 6 cartes -> partie terminée
        foreach ([[$b, $tokenB], [$a, $tokenA]] as [$u, $tok]) {
            $this->client->loginUser($this->findUser($u->getEmail()));
            foreach ($deck['questions'] as $i => $q) {
                $this->client->request('POST', $playUrl.'/reveler', [
                    'qid' => $q['id'], 'carte' => $i + 1, 'verdict' => 'hit',
                    'move' => $i + 1 < 6 ? 'next' : 'finish', '_csrf_token' => $tok,
                ]);
            }
        }
        $this->em()->clear();
        $this->assertSame(CoupleGame::STATUS_FINISHED, $this->em()->find(CoupleGame::class, $gameId)->getStatus());

        $this->client->request('GET', '/couple/salon/jeux');
        $this->assertSelectorTextContains('#soirees', 'Nos espérances communes');
    }

    /** Une seule partie en cours par paquet, une seule notification ; une réaction inconnue ou du mauvais joueur est refusée. */
    public function testOneRunningGamePerDeckAndStrictReactions(): void
    {
        [, $a, $b] = $this->activeCouple();
        $this->client->loginUser($a);
        $token = $this->csrf('/couple/salon/jeux');
        $ids = [];
        for ($i = 0; $i < 2; ++$i) {
            $this->client->request('POST', '/couple/salon/jeux/commencer', ['deck' => 'notre-histoire-debuts', '_csrf_token' => $token]);
            preg_match('/(\d+)$/', (string) $this->client->getResponse()->headers->get('Location'), $m);
            $ids[] = (int) $m[1];
        }
        $this->assertSame($ids[0], $ids[1]);
        $this->assertSame(1, $this->em()->getRepository(\App\Notification\Entity\Notification::class)->count(['user' => $b, 'actionUrl' => '/couple/salon/jeux/'.$ids[0]]));

        $service = static::getContainer()->get(CoupleGameService::class);
        $all = array_fill_keys(['q1', 'q2', 'q3', 'q4', 'q5', 'q6'], 'x');
        foreach ([$a, $b] as $u) {
            $u = $this->findUser($u->getEmail());
            $game = $this->em()->find(CoupleGame::class, $ids[0]);
            $service->saveAnswers($game, $u, $all);
        }
        $game = $this->em()->find(CoupleGame::class, $ids[0]);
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
        $entry = $catalog->find('couple.jeux.foi-et-reves-2.q1.moi');
        $this->assertNotNull($entry);
        $this->assertStringContainsString('verset', $entry['default']);
        $this->assertSame('content/couple/jeux.yaml', $entry['source']);
        $this->assertNotNull($catalog->find('couple.jeux.nos-esperances.titre'));
        $this->assertNotNull($catalog->find('couple.jeux.ce-que-tu-penses-de-moi.titre'));
        $this->assertNull($catalog->find('couple.jeux.notre-histoire.titre'), 'Paquet retiré : absent de l\'administration.');
    }

    /**
     * Les anciens paquets (avant le 11/12/2026) ne se lancent plus, mais une partie déjà jouée garde ses questions
     * d'origine : ses réponses sont rangées par numéro de carte.
     */
    public function testPastGamesKeepTheirOriginalQuestions(): void
    {
        [$couple, $a] = $this->activeCouple();
        $game = new CoupleGame($couple, 'notre-histoire');
        $game->setAnswersFor($a, ['q1' => 'Ton rire']);
        $game->setStatus(CoupleGame::STATUS_REVEALING);
        $this->em()->persist($game);
        $this->em()->flush();

        $this->client->loginUser($a);
        $this->client->request('GET', '/couple/salon/jeux/'.$game->getId());
        $this->assertResponseIsSuccessful();
        $page = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('le tout premier détail qui t&#039;a marqué chez moi', $page);
        $this->assertStringNotContainsString('vraiment sérieuse', $page);

        $this->client->request('GET', '/couple/salon/jeux');
        $this->assertStringNotContainsString('value="notre-histoire"', (string) $this->client->getResponse()->getContent());
        $token = $this->csrf('/couple/salon/jeux');
        $this->client->request('POST', '/couple/salon/jeux/commencer', ['deck' => 'notre-histoire', '_csrf_token' => $token]);
        $this->assertResponseRedirects('/couple/salon/jeux');
    }

    /** « Ce que tu penses de moi » nomme le conjoint : jamais « chez moi / de ma part » sur l'écran de celui qui répond. */
    public function testPerspectiveCardsNameTheSpouse(): void
    {
        $deck = static::getContainer()->get(CoupleGameService::class)->deck('ce-que-tu-penses-de-moi');
        foreach ($deck['questions'] as $q) {
            $this->assertStringContainsString('{prenom}', $q['self'], $q['id']);
            $this->assertDoesNotMatchRegularExpression('/\b(moi|ma part|je)\b/u', $q['self'], $q['id']);
        }
    }
}
