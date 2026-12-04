<?php

namespace App\Tests\Notification;

use App\Bible\Entity\ReadingPlanProgress;
use App\Compte\Entity\User;
use App\Compte\Entity\UserProfile;
use App\Notification\Entity\EmailAutomation;
use App\Notification\Service\AutomationSender;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Lettres du fondateur (02/12/2026) : e-mails automatiques signés Arlais NTCHANA, depuis contact@kiinisawa.com (on
 * peut répondre), aux moments clés (jalons, absence, anniversaires), au plus une par semaine à une même personne.
 */
class FounderLettersTest extends WebTestCase
{
    use AccountTestTrait;

    protected function setUp(): void
    {
        static::createClient();
    }

    protected function tearDown(): void
    {
        // Les essais ne restent pas actifs : ils enverraient des e-mails pendant les autres tests
        $this->em()->getConnection()->executeStatement("UPDATE email_automation SET enabled = 0 WHERE name LIKE 'Essai %'");
        parent::tearDown();
    }

    private function sentTo(User $user): array
    {
        return array_values(array_filter($this->getMailerMessages(), fn ($m) => $m->getTo()[0]->getAddress() === $user->getEmail()));
    }

    private function letter(string $trigger, int $days = 0): EmailAutomation
    {
        $a = (new EmailAutomation())->setName('Essai '.$trigger)->setSender('fondateur')->setTrigger($trigger)->setDays($days)->setAudience('ALL')
            ->setSubject('Bonjour {prénom}')->setBody("Bonjour {prénom},\n\nUn mot.\n\nDonnez du poids à ce qui compte vraiment,");
        $this->em()->persist($a);
        $this->em()->flush();
        $a->setEnabled(true, new \DateTimeImmutable('-1 day'));
        $this->em()->flush();

        return $a;
    }

    public function testTheDraftsAreThereAndPaused(): void
    {
        $drafts = $this->em()->getRepository(EmailAutomation::class)->findBy(['sender' => 'fondateur', 'name' => "Lettre d'Arlais : bienvenue (je me présente)"]);
        $this->assertNotEmpty($drafts);
        $this->assertFalse($drafts[0]->isEnabled(), 'Brouillon en pause : rien ne part avant la relecture du fondateur');
        $this->assertStringContainsString('mon épouse m\'a fait comprendre', $drafts[0]->getBody(), 'Bienvenue écrite avec Arlais (Version20261202190000)');
        $this->assertStringContainsString('Qu\'est-ce qui vous a donné envie de vous inscrire sur KIINI SAWA ?', $drafts[0]->getBody(), 'Une question à laquelle répondre');
        $this->assertStringNotContainsString('[À ÉCRIRE', $drafts[0]->getBody());
        $this->assertStringContainsString('des Partenaires de Redevabilité, pour avancer à plusieurs', $drafts[0]->getBody(), 'Fonctionnalités présentées (Version20261202200000)');
        $all = $this->em()->getRepository(EmailAutomation::class)->findBy(['sender' => 'fondateur']);
        foreach ($all as $a) {
            $this->assertArrayHasKey($a->getTrigger(), EmailAutomation::TRIGGERS, $a->getName());
            $this->assertDoesNotMatchRegularExpression('/(êtes allé|pas venu|serez prêt)/u', $a->getSubject().' '.$a->getBody(), 'Tournures neutres');
        }
    }

    /** Version20261204120000 : textes justes pour tout le monde, et la base de test garde ses brouillons en pause. */
    public function testTheLettersSayTheRightThingToEveryone(): void
    {
        $repo = $this->em()->getRepository(EmailAutomation::class);
        $body = fn (string $name) => $repo->findOneBy(['sender' => 'fondateur', 'name' => "Lettre d'Arlais : ".$name])->getBody();
        $this->assertStringContainsString('trente jours que vous cochez vos rituels', $body('30 jours de rituels'));
        $this->assertStringContainsString("si vous n'avez pas encore commencé, il n'est pas trop tard", $body('45 jours sans visite'));
        $this->assertStringContainsString('Que vous ayez beaucoup avancé ou seulement fait quelques pas', $body('un an sur KIINI SAWA'));
        $this->assertStringContainsString('Laprincesse', $body('un an sur KIINI SAWA'));
        // Version20261204180000 : le vœu d'Arlais (Philippiens 1.6) remplace le passage à écrire ; phrase PRO dans la bienvenue
        $this->assertStringNotContainsString('[À ÉCRIRE', $body('anniversaire'));
        $this->assertStringContainsString('« Je suis persuadé que celui qui a commencé en vous cette bonne œuvre la rendra parfaite pour le jour de Jésus-Christ » (Philippiens 1.6)', $body('anniversaire'));
        $this->assertStringContainsString("et bien d'autres choses encore.\n\nLe Plan de Vie est gratuit. D'autres outils font partie de l'offre PRO", $body('bienvenue (je me présente)'));
        // Version20261204150000 : rien que ce que l'application sait
        $this->assertStringContainsString('Vous avez suivi le parcours jusqu\'au bout', $body('parcours de 90 jours terminé'));
        $this->assertStringContainsString('Trois réponses sont arrivées', $body('trois regards reçus'));
        $this->assertSame('Trois réponses à votre demande de feedback', $repo->findOneBy(['sender' => 'fondateur', 'name' => "Lettre d'Arlais : trois regards reçus"])->getSubject());
        $this->assertStringContainsString('Passage après passage', $body('plan de lecture terminé'));
        $this->assertStringContainsString('sauf si vous revenez sur KIINI SAWA', $body('45 jours sans visite'));
        $this->assertStringContainsString('ce pour quoi vous existez', $body('anniversaire'));
        $this->assertStringContainsString('bénissez-le aussi pour mon épouse, Laprincesse', $body('un an sur KIINI SAWA'));
    }

    /** Une lettre activée avec un passage « [À ÉCRIRE… » ne part pas. */
    public function testADraftNeverLeavesEvenWhenActivated(): void
    {
        $a = $this->letter('SIGNUP', 0);
        $a->setBody("Bonjour {prénom},\n\nJoyeux anniversaire ! [À ÉCRIRE PAR ARLAIS : un vœu.]\n\nDonnez du poids à ce qui compte vraiment,");
        $this->em()->flush();
        $sender = static::getContainer()->get(AutomationSender::class);
        $this->assertTrue(AutomationSender::isDraft($a));
        $this->assertFalse($sender->send($a, $this->createUser(), 'lettre-brouillon'));
        $a->setBody("Bonjour {prénom},\n\nJoyeux anniversaire !\n\nDonnez du poids à ce qui compte vraiment,");
        $this->em()->flush();
        $this->assertTrue($sender->send($a, $this->createUser(), 'lettre-pret'), 'Sans passage à écrire, la même lettre part');
    }

    /** Admin (04/12/2026) : voir ce qui part à qui, et pourquoi une lettre « à écrire » ne part pas. */
    public function testTheAdminSeesWhatWentToWhom(): void
    {
        $client = static::getClient();
        $user = $this->createUser();
        $a = $this->letter('SIGNUP');
        $sender = static::getContainer()->get(AutomationSender::class);
        $this->assertTrue($sender->send($a, $user, $sender->key($a, 'x')));

        $client->loginUser($this->em()->getRepository(User::class)->findOneBy(['email' => 'admin@kiinisawa.com']));
        $client->request('GET', '/admin/emails/envois');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', $user->getEmail());
        $this->assertSelectorTextContains('body', 'Essai SIGNUP');

        // L'essai part avec l'expéditeur de la vraie lettre
        $client->request('POST', '/admin/emails/automatiques/'.$a->getId().'/essai', ['_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE]);
        $essai = array_values(array_filter($this->getMailerMessages(), fn ($m) => str_starts_with((string) $m->getSubject(), '[Essai]')))[0];
        $this->assertSame('Arlais NTCHANA', $essai->getFrom()[0]->getName());
        $this->assertSame('contact@kiinisawa.com', $essai->getFrom()[0]->getAddress());

        $client->request('GET', '/admin/emails/automatiques/'.$a->getId());
        $this->assertSelectorTextContains('body', 'Derniers envois');
        $this->assertSelectorTextContains('body', $user->getEmail());
        $this->assertSelectorNotExists('.ks-alert--warning');

        $db = $this->em()->getConnection();
        $db->executeStatement('UPDATE email_automation SET body = ? WHERE id = ?', ["Bonjour {prénom},\n\n[À ÉCRIRE PAR ARLAIS : un vœu.]\n\nDonnez du poids à ce qui compte vraiment,", $a->getId()]);
        $client->request('GET', '/admin/emails/automatiques/'.$a->getId());
        $this->assertSelectorTextContains('.ks-alert--warning', 'ne partira pas');
        $db->executeStatement('UPDATE email_automation SET body = ? WHERE id = ?', ["Bonjour {prénom},\n\nUn mot.\n\nDonnez du poids à ce qui compte vraiment,", $a->getId()]);
    }

    public function testALetterComesFromArlaisCanBeAnsweredAndIsSigned(): void
    {
        $user = $this->createUser();
        $a = $this->letter('SIGNUP');
        $sender = static::getContainer()->get(AutomationSender::class);
        $this->assertTrue($sender->send($a, $user, $sender->key($a, 'x')));
        $mail = $this->sentTo($user)[0];
        $this->assertSame('Arlais NTCHANA', $mail->getFrom()[0]->getName());
        $this->assertSame('contact@kiinisawa.com', $mail->getFrom()[0]->getAddress());
        $this->assertSame('contact@kiinisawa.com', $mail->getReplyTo()[0]->getAddress());
        $html = (string) $mail->getHtmlBody();
        $this->assertStringContainsString('Arlais NTCHANA<br>Co-fondateur de KIINI SAWA', $html);
        $this->assertStringContainsString('Vous pouvez y répondre directement', $html);

        // Un e-mail de l'équipe part de bonjour@
        $team = $this->letter('SIGNUP')->setSender('equipe');
        $this->em()->flush();
        $other = $this->createUser();
        $sender->send($team, $other, $sender->key($team, 'x'));
        $this->assertSame('bonjour@kiinisawa.com', $this->sentTo($other)[0]->getFrom()[0]->getAddress());
        $this->assertNotSame('Arlais NTCHANA', $this->sentTo($other)[0]->getFrom()[0]->getName());
    }

    public function testNewMomentsFindTheRightPeople(): void
    {
        $sender = static::getContainer()->get(AutomationSender::class);
        $today = new \DateTimeImmutable('today');

        $founded = $this->createUser();
        $founded->setFoundationsAt(new \DateTimeImmutable());
        $reader = $this->createUser();
        $plan = (new ReadingPlanProgress($reader, 'proverbes-31-jours', $today->modify('-31 days')))->setFinishedAt(new \DateTimeImmutable());
        $this->em()->persist($plan);
        $birthday = $this->createUser();
        $profile = $birthday->getUserProfile() ?? (new UserProfile())->setUser($birthday);
        $profile->setDateOfBirth(new \DateTime($today->modify('-30 years')->format('Y-m-d')));
        $birthday->setUserProfile($profile);
        $this->em()->persist($profile);
        $this->em()->flush();

        $this->assertContains($founded->getId(), array_column($sender->due($this->letter('FOUNDATIONS'), $today), 0));
        $this->assertContains($reader->getId(), array_column($sender->due($this->letter('READING_PLAN_DONE'), $today), 0));
        $birthdays = $sender->due($this->letter('BIRTHDAY'), $today);
        $this->assertContains([(int) $birthday->getId(), $today->format('Y')], array_map(fn ($r) => [$r[0], $r[1]], $birthdays), 'Une fois par an : la clé porte l\'année');
        $this->assertNotContains($founded->getId(), array_column($birthdays, 0));
        // Les requêtes des autres moments tournent sans erreur (fenêtres, ROW_NUMBER)
        foreach (['RITUALS_30', 'FEEDBACK_3', 'JOURNEY_DONE'] as $t) {
            $this->assertIsArray($sender->due($this->letter($t), $today));
        }
    }

    public function testAtMostOneLetterAWeek(): void
    {
        $user = $this->createUser();
        $user->setFoundationsAt(new \DateTimeImmutable());
        $this->em()->flush();
        $sender = static::getContainer()->get(AutomationSender::class);
        $first = $this->letter('SIGNUP');
        $second = $this->letter('FOUNDATIONS');
        $this->assertTrue($sender->send($first, $user, $sender->key($first, 'x')));

        // La tournée suivante : la lettre « fondations » attend son tour pour cette personne
        $sender->sendAll(new \DateTimeImmutable('today'));
        $letters = array_filter($this->sentTo($user), fn ($m) => 'Arlais NTCHANA' === $m->getFrom()[0]->getName());
        $this->assertCount(1, $letters, 'Une seule lettre d\'Arlais sur la semaine');
        $this->assertSame('lettre-'.$second->getId().'-x', $sender->key($second, 'x'));
    }

    public function testTheAdminChoosesWhoSigns(): void
    {
        $client = static::getClient();
        $admin = static::getContainer()->get(\App\Compte\Repository\UserRepository::class)->findOneByEmail('admin@kiinisawa.com');
        $client->loginUser($admin);
        $draft = $this->em()->getRepository(EmailAutomation::class)->findOneBy(['sender' => 'fondateur']);
        $client->request('GET', '/admin/emails/automatiques/'.$draft->getId());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('[data-automation-sender] option[value="fondateur"][selected]');
        $this->assertStringContainsString('Arlais&#x20;NTCHANA', (string) $client->getResponse()->getContent(), 'Aperçu signé (dans l\'iframe, texte échappé)');
    }

    /** Décision du fondateur (02/12/2026) : « Avec vous sur le chemin » n'est plus employé (lui n'est pas le Christ). */
    public function testTheClosingIsGiveWeightToWhatTrulyMatters(): void
    {
        $dir = \dirname(__DIR__, 2).'/templates';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $this->assertStringNotContainsString('Avec vous sur le chemin', (string) file_get_contents((string) $file), (string) $file);
        }
        foreach ($this->em()->getRepository(EmailAutomation::class)->findBy(['sender' => 'fondateur']) as $a) {
            $this->assertStringEndsWith('Donnez du poids à ce qui compte vraiment,', $a->getBody(), $a->getName());
        }
    }

    /** La lettre « 45 jours sans visite » promet « Je ne vous écrirai plus » : les autres lettres d'Arlais se taisent ensuite. */
    public function testNoLetterAfterFortyFiveDaysAway(): void
    {
        $sender = static::getContainer()->get(AutomationSender::class);
        $user = $this->createUser();
        $this->em()->getConnection()->update('`user`', ['last_active_at' => (new \DateTimeImmutable('-50 days'))->format('Y-m-d H:i:s')], ['id' => $user->getId()]);
        $this->em()->refresh($user);

        $this->assertFalse($sender->matches($this->letter('BIRTHDAY'), $user), 'Plus de lettre après 45 jours d\'absence');
        $this->assertTrue($sender->matches($this->letter('INACTIVE', 45), $user), 'Sauf la lettre d\'absence elle-même');
        $team = $this->letter('SIGNUP', 365)->setSender('equipe');
        $this->assertTrue($sender->matches($team, $user), 'Les e-mails de l\'équipe ne sont pas concernés');

        $this->em()->getConnection()->update('`user`', ['last_active_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')], ['id' => $user->getId()]);
        $this->em()->refresh($user);
        $this->assertTrue($sender->matches($this->letter('BIRTHDAY'), $user), 'De retour : les lettres reprennent');
    }

    /** « 90 jours terminé » : les 13 semaines cochées ET 90 jours réels depuis le début du parcours. */
    public function testTheJourneyLetterWaitsForNinetyRealDays(): void
    {
        $sender = static::getContainer()->get(AutomationSender::class);
        $today = new \DateTimeImmutable('today');
        $letter = $this->letter('JOURNEY_DONE');
        $ids = function () use ($sender, $letter, $today) { return array_column($sender->due($letter, $today, $today->modify('-200 days')), 0); };

        $hasty = $this->createUser();
        $honest = $this->createUser();
        foreach ([[$hasty, '-3 days'], [$honest, '-95 days']] as [$u, $start]) {
            $j = (new \App\Methode\Entity\JourneyProgress())->setUser($u)->setStartedAt(new \DateTimeImmutable($start));
            foreach (range(1, \App\Methode\Service\Journey::WEEKS) as $w) {
                $j->toggleWeek($w);
            }
            $this->em()->persist($j);
        }
        $this->em()->flush();

        $this->assertNotContains($hasty->getId(), $ids(), 'Tout coché en 3 jours : pas encore de « bravo »');
        $this->assertContains($honest->getId(), $ids(), '95 jours et 13 semaines : la lettre part');
    }
}
