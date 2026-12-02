<?php

namespace App\Tests\Bible;

use App\Compte\Entity\User;
use App\Journal\Entity\ReflectionNote;
use App\PlanDeCroissance\Entity\GrowthAction;
use App\PlanDeCroissance\Entity\GrowthGoal;
use App\PlanDeCroissance\Entity\PlanDeCroissance;
use App\PlanDeCroissance\Enum\GrowthAxis;
use App\Planner\Entity\PlannerTask;
use App\Rituels\Entity\Habit;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * La Bible, lot 2 (01/12/2026) : commenter un verset, un groupe de versets ou un chapitre (note du journal rattachée au
 * passage) et le mettre en pratique (action du Plan de Croissance, rituel, tâche de l'agenda).
 */
class BiblePracticeTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function token(string $page = '/bible/jean/3'): string
    {
        $this->client->request('GET', $page);

        return (string) $this->client->getCrawler()->filter('[data-bible-note-form] input[name="_token"]')->attr('value');
    }

    private function growthGoal(User $user, string $title = 'Mieux pardonner'): GrowthGoal
    {
        $plan = new PlanDeCroissance();
        $user->setPlanDeCroissance($plan);
        $goal = (new GrowthGoal())->setTitle($title)->setAxis(GrowthAxis::CHARACTER);
        $plan->addGrowthGoal($goal);
        $this->em()->persist($plan);
        $this->em()->persist($goal);
        $this->em()->flush();

        return $goal;
    }

    public function testVisitorsSeeAnInvitationAndCannotWrite(): void
    {
        $this->client->request('GET', '/bible/jean/3');
        $this->assertSelectorExists('[data-bible-signup]');
        $this->assertSelectorNotExists('[data-bible-note-form]');
        $this->assertSelectorNotExists('[data-bible-mine]');

        $this->client->request('POST', '/mes-passages/note', ['ref' => 'JOH 3:16', 'content' => 'x']);
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testANoteOnAGroupOfVersesGoesToTheChapterAndTheJournal(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $token = $this->token();
        $this->assertSelectorExists('[data-bible-tool="notes"]');
        $this->assertSelectorExists('[data-bible-practice-form]');
        $this->assertSelectorExists('[data-bible-text] .bb-v--pick#v16');

        $this->client->request('POST', '/mes-passages/note', ['_token' => $token, 'ref' => 'JOH 3:16-18', 'content' => "Dieu a tant aimé…\nJe le crois.", 'type' => 'PRAYER']);
        $this->assertResponseRedirects('/bible/jean/3#mes-notes');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('[data-bible-note]', 'Jean 3:16-18');
        $this->assertSelectorTextContains('[data-bible-note]', 'Prière');
        $this->assertSelectorTextContains('[data-bible-note]', 'Je le crois.');
        $this->assertSelectorExists('#v17.has-note');
        $this->assertSelectorNotExists('#v19.has-note');

        $note = $this->em()->getRepository(ReflectionNote::class)->findOneBy(['user' => $user]);
        $this->assertSame('JOH 3:16-18', $note->getBibleRef());

        // Dans le journal : même note, avec le passage et son lien
        $this->client->request('GET', '/api/journal/entries');
        $entry = json_decode((string) $this->client->getResponse()->getContent(), true)['entries'][0];
        $this->assertSame('La Bible', $entry['source']);
        $this->assertSame(['label' => 'Jean 3:16-18', 'url' => '/bible/jean/3?versets=16-18#v16'], $entry['passage']);

        // Un chapitre entier, et rien d'un autre compte
        $this->client->request('POST', '/mes-passages/note', ['_token' => $token, 'ref' => 'PSA 23', 'content' => 'Mon berger.', 'type' => 'REFLECTION', 'traduction' => 'darby']);
        $this->assertResponseRedirects('/bible/psaumes/23?traduction=darby#mes-notes');
        $other = $this->createUser();
        $this->client->loginUser($other);
        $this->client->request('GET', '/bible/jean/3');
        $this->assertSelectorNotExists('[data-bible-note]');
    }

    public function testPuttingAPassageIntoPractice(): void
    {
        $user = $this->createUser(pro: true);
        $goal = $this->growthGoal($user);
        $this->client->loginUser($user);
        $token = $this->token('/bible/jacques/1');
        $this->assertSelectorExists('[data-bible-practice-form] option[value="growth:'.$goal->getId().'"]');

        $this->client->request('POST', '/mes-passages/pratique', ['_token' => $token, 'ref' => 'JAM 1:22', 'kind' => 'action', 'title' => 'Mettre en œuvre un conseil reçu', 'goal' => 'growth:'.$goal->getId()]);
        $this->assertResponseRedirects('/bible/jacques/1#mes-notes');
        $this->client->request('POST', '/mes-passages/pratique', ['_token' => $token, 'ref' => 'JAM 1:22', 'kind' => 'rituel', 'title' => 'Relire Jacques 1 le matin', 'frequency' => 'WEEKLY', 'goal' => 'growth:'.$goal->getId()]);
        $this->client->request('POST', '/mes-passages/pratique', ['_token' => $token, 'ref' => 'JAM 1', 'kind' => 'agenda', 'title' => 'Écrire à Paul', 'date' => '2027-01-15']);
        $this->client->followRedirect();
        $this->assertSelectorExists('[data-bible-practice="action"]');
        $this->assertSelectorExists('[data-bible-practice="rituel"]');
        $this->assertSelectorTextContains('[data-bible-practice="agenda"]', 'Écrire à Paul');

        $this->em()->clear();
        $action = $this->em()->getRepository(GrowthAction::class)->findOneBy(['bibleRef' => 'JAM 1:22']);
        $this->assertSame($goal->getId(), $action->getGrowthGoal()->getId());
        $habit = $this->em()->getRepository(Habit::class)->findOneBy(['user' => $user->getId()]);
        $this->assertSame(['JAM 1:22', 'WEEKLY', $goal->getId()], [$habit->getBibleRef(), $habit->getFrequency()->value, $habit->getGrowthGoal()->getId()]);
        $task = $this->em()->getRepository(PlannerTask::class)->findOneBy(['user' => $user->getId()]);
        $this->assertSame(['JAM 1', '2027-01-15', 'Inspiré de Jacques 1'], [$task->getBibleRef(), $task->getDate()->format('Y-m-d'), $task->getDescription()]);
    }

    public function testInvalidRequestsAreRefused(): void
    {
        $user = $this->createUser(pro: true);
        $intruderGoal = $this->growthGoal($this->createUser(pro: true), 'Objectif d\'un autre');
        $this->client->loginUser($user);
        $token = $this->token();

        // L'objectif d'un autre compte n'est pas accepté
        $this->client->request('POST', '/mes-passages/pratique', ['_token' => $token, 'ref' => 'JOH 3:16', 'kind' => 'action', 'title' => 'Essai', 'goal' => 'growth:'.$intruderGoal->getId()]);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Choisissez l\'objectif du Plan de Croissance');
        $this->assertSame(0, $this->em()->getRepository(GrowthAction::class)->count(['bibleRef' => 'JOH 3:16']));

        // Passage inexistant, jeton absent, note vide
        foreach ([['ref' => 'JOH 30:1'], ['ref' => 'XXX 1'], ['_token' => 'faux']] as $bad) {
            $this->client->request('POST', '/mes-passages/note', $bad + ['_token' => $token, 'ref' => 'JOH 3:16', 'content' => 'x']);
            $this->assertResponseRedirects('/bible');
        }
        $this->client->request('POST', '/mes-passages/note', ['_token' => $token, 'ref' => 'JOH 3:16', 'content' => '   ']);
        $this->assertResponseRedirects('/bible/jean/3#mes-notes');
        $this->assertSame(0, $this->em()->getRepository(ReflectionNote::class)->count(['user' => $user->getId()]));
    }
}
