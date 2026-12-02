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

        // Un e-mail de l'équipe garde noreply@
        $team = $this->letter('SIGNUP')->setSender('equipe');
        $this->em()->flush();
        $other = $this->createUser();
        $sender->send($team, $other, $sender->key($team, 'x'));
        $this->assertSame('noreply@kiinisawa.com', $this->sentTo($other)[0]->getFrom()[0]->getAddress());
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
}
