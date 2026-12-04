<?php

namespace App\Tests\Notification;

use App\Compte\Entity\User;
use App\Compte\Repository\UserRepository;
use App\Notification\Entity\EmailAutomation;
use App\Notification\Entity\EmailSetting;
use App\Notification\Enum\NotificationType;
use App\Notification\Service\AutomationSender;
use App\Notification\Service\EmailCatalog;
use App\Notification\Service\EmailRules;
use App\Notification\Service\EmailSettings;
use App\Notification\Service\EmailText;
use App\Notification\Service\NotificationMailer;
use App\Notification\Service\OnboardingSequence;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Admin › Réglages › Les e-mails (28/11/2026) : couper un e-mail (jamais un e-mail indispensable), réécrire son texte
 * avec des champs, régler ses délais, limiter les e-mails automatiques par jour, créer des e-mails automatiques.
 */
class EmailControlTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->clearSettings();
    }

    protected function tearDown(): void
    {
        $this->clearSettings();
        $conn = $this->em()->getConnection();
        $conn->executeStatement("DELETE FROM email_automation WHERE name LIKE 'Essai %'");
        $this->cleanUpUsers();
        parent::tearDown();
    }

    private function clearSettings(): void
    {
        $conn = static::getContainer()->get('doctrine')->getConnection();
        $conn->executeStatement('DELETE FROM email_setting');
        $conn->executeStatement("DELETE FROM email_send WHERE recipient LIKE '%@exemple.org'");
        static::getContainer()->get(EmailSettings::class)->reset();
    }

    private function setting(string $key): EmailSetting
    {
        $s = static::getContainer()->get(EmailSettings::class)->forEdit($key);

        return $s;
    }

    private function save(): void
    {
        $this->em()->flush();
        static::getContainer()->get(EmailSettings::class)->reset();
    }

    private function firstName(User $user, string $first): void
    {
        $profile = $user->getUserProfile() ?? (new \App\Compte\Entity\UserProfile())->setUser($user);
        $profile->setFirstName($first);
        $user->setUserProfile($profile);
        $this->em()->persist($profile);
        $this->em()->flush();
    }

    private function createdOn(User $user, \DateTimeImmutable $date): void
    {
        $this->em()->getConnection()->update('`user`', ['created_at' => $date->format('Y-m-d H:i:s')], ['id' => $user->getId()]);
        $this->em()->refresh($user);
    }

    private function weekly(User $user): void
    {
        static::getContainer()->get(NotificationMailer::class)->send($user, NotificationType::WEEKLY_REVIEW_REMINDER,
            'C\'est le moment de votre revue de la semaine', 'Quinze minutes pour faire le point.', '/bilan/revue-hebdomadaire');
    }

    private function sentTo(User $user): array
    {
        return array_values(array_filter($this->getMailerMessages(), fn ($m) => $m->getTo()[0]->getAddress() === $user->getEmail()));
    }

    public function testEveryCatalogEmailHasRulesAndEveryRuleAnEmail(): void
    {
        $catalog = array_keys(static::getContainer()->get(EmailCatalog::class)->all());
        $rules = array_keys(EmailRules::all());
        sort($catalog);
        sort($rules);
        $this->assertSame($catalog, $rules, 'EmailCatalog et EmailRules doivent lister les mêmes e-mails');
        foreach (EmailRules::all() as $key => $r) {
            foreach ($r['required'] ?? [] as $f) {
                $this->assertArrayHasKey($f, $r['fields'] ?? [], $key.' : champ indispensable sans variable');
            }
            foreach ($r['params'] ?? [] as $name => [, $default, $min, $max]) {
                $this->assertTrue($min <= $default && $default <= $max, $key.'.'.$name);
            }
        }
    }

    public function testADisabledEmailDoesNotLeaveButALockedOneAlwaysDoes(): void
    {
        $user = $this->createUser();
        $this->setting('weekly')->setEnabled(false);
        $this->setting('code')->setEnabled(false); // ignoré : indispensable
        $this->save();

        $this->weekly($user);
        $this->assertCount(0, $this->sentTo($user), 'E-mail coupé : rien ne part');

        static::getContainer()->get(\App\Compte\Service\AccountMailer::class)->sendVerificationCode($user, '123456');
        $this->assertCount(1, $this->sentTo($user), 'Le code de vérification part toujours');

        $this->setting('weekly')->setEnabled(true);
        $this->save();
        $this->weekly($user);
        $this->assertCount(2, $this->sentTo($user));
        $this->assertSame(1, (int) $this->em()->getConnection()->fetchOne("SELECT COUNT(*) FROM email_send WHERE email_key = 'weekly' AND recipient = ?", [$user->getEmail()]), 'Envoi compté une fois');
    }

    public function testARewrittenTextReplacesFieldsAndKeepsTheLayout(): void
    {
        $user = $this->createUser();
        $this->firstName($user, 'Ruth');
        $this->setting('weekly')->setDraft('Votre revue, {prénom} !', "Bonjour {prénom},\n\n**Courage** pour cette semaine.\n\n- Vos victoires\n- Vos 3 priorités", 'Faire ma revue')->publish();
        $this->save();

        $this->weekly($user);
        $mail = $this->sentTo($user)[0];
        $this->assertSame('Votre revue, Ruth !', $mail->getSubject());
        $html = (string) $mail->getHtmlBody();
        $this->assertStringContainsString('Bonjour Ruth,', $html);
        $this->assertStringContainsString('<strong>Courage</strong>', $html);
        $this->assertStringContainsString('<li>Vos victoires</li>', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*/bilan/revue-hebdomadaire"[^>]*>Faire ma revue</a>#', $html);
        $this->assertStringContainsString('Se désabonner', $html, 'Le lien de désabonnement reste');
        $this->assertStringContainsString('KIINI SAWA', $html);

        // Un prénom piégé est échappé
        $this->firstName($user, '<b>Eve</b>');
        $this->weekly($user);
        $last = $this->sentTo($user);
        $this->assertStringNotContainsString('<b>Eve</b>', (string) end($last)->getHtmlBody());
    }

    public function testProblemsBlockAMeaninglessText(): void
    {
        $this->assertNotEmpty(EmailText::problems('code', 'Votre code', 'Bonjour {prénom}'), '{code} indispensable');
        $this->assertSame([], EmailText::problems('code', 'Votre code : {code}', 'Bonjour {prénom}, voici {code}.'));
        $this->assertNotEmpty(EmailText::problems('weekly', 'Objet', 'Bonjour {nom de famille}'), 'Champ inconnu refusé');
        $this->assertSame([], EmailText::problems('weekly', 'Objet', 'Bonjour \\{prénom\\}'), 'Accolades échappées par l\'éditeur');
    }

    public function testTheOriginalTextIsOfferedWithFieldsAndWithoutHtml(): void
    {
        $email = static::getContainer()->get(EmailCatalog::class)->all()['j1'];
        $html = static::getContainer()->get('twig')->render($email['template'], $email['context']);
        $editable = EmailText::fromHtml('j1', $html, $email['context']);
        $this->assertStringStartsWith('Bonjour {prénom},', $editable['body']);
        $this->assertStringContainsString('**Où voulez-vous être dans 10 ans ?**', $editable['body']);
        $this->assertStringContainsString('- Quelle personne voulez-vous devenir ?', $editable['body']);
        $this->assertStringNotContainsString('<', $editable['body']);
        $this->assertStringNotContainsString('désabonn', mb_strtolower($editable['body']));
        $this->assertSame('Écrire ma vision', $editable['button']);
    }

    public function testDelaysAreReadFromTheSettings(): void
    {
        $user = $this->createUser();
        $created = new \DateTimeImmutable('2026-03-01 10:00');
        $this->createdOn($user, $created);
        $onboarding = static::getContainer()->get(OnboardingSequence::class);

        $this->setting('j1')->setParams(['jour' => 2]);
        $this->save();
        $this->assertFalse($onboarding->sendFor($user, $created->modify('+1 day')), 'Plus le jour 1');
        $this->assertTrue($onboarding->sendFor($user, $created->modify('+2 days')), 'Le jour 2 réglé');
        $this->assertSame(2, static::getContainer()->get(EmailSettings::class)->param('j1', 'jour'));
        $this->assertSame(3, static::getContainer()->get(EmailSettings::class)->param('j3t', 'jour'), 'J3 test suit J3 rituel');
        $this->assertSame('Le jour 2 après l\'inscription, si la vision n\'est pas encore écrite.', EmailRules::when('j1', ['jour' => 2], ''));
    }

    public function testTheDailyCapHoldsBackAutomaticEmailsOnly(): void
    {
        $user = $this->createUser();
        $this->setting(EmailSetting::GLOBAL)->setParams(['limite' => 1]);
        $this->save();

        $this->weekly($user);
        $this->weekly($user);
        $this->assertCount(1, $this->sentTo($user), 'Le deuxième e-mail automatique du jour est retenu');
        static::getContainer()->get(\App\Compte\Service\AccountMailer::class)->sendVerificationCode($user, '654321');
        $this->assertCount(2, $this->sentTo($user), 'Un e-mail demandé par le membre n\'est jamais retenu');

        // Lettre d'Arlais (04/12/2026) : enregistrée dans les envois, mais jamais retenue par la limite du jour
        $letter = (new \App\Notification\Entity\EmailAutomation())->setName('Essai lettre limite')->setSender('fondateur')->setTrigger('SIGNUP')->setDays(0)->setAudience('ALL')
            ->setSubject('Bonjour {prénom}')->setBody("Bonjour {prénom},\n\nUn mot.\n\nDonnez du poids à ce qui compte vraiment,");
        $this->em()->persist($letter);
        $this->em()->flush();
        $sender = static::getContainer()->get(\App\Notification\Service\AutomationSender::class);
        $this->assertTrue($sender->send($letter, $user, $sender->key($letter, 'x')));
        $this->assertCount(3, $this->sentTo($user), 'Une lettre d\'Arlais part même au-delà de la limite');
        $this->assertSame(1, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM email_send WHERE email_key = ? AND recipient = ?', [$letter->getKey(), mb_strtolower((string) $user->getEmail())]));
        $this->em()->remove($letter);
        $this->em()->flush();
    }

    public function testAutomationsReachOnlyNewTriggersOnceAndRespectTheAudience(): void
    {
        $em = $this->em();
        $today = new \DateTimeImmutable('today');
        $newcomer = $this->createUser();
        $old = $this->createUser();
        $this->createdOn($old, $today->modify('-40 days'));
        $unverified = $this->createUser(verified: false);

        $a = (new EmailAutomation())->setName('Essai bienvenue')->setTrigger('SIGNUP')->setDays(0)->setAudience('ALL')
            ->setSubject('Bienvenue {prénom}')->setBody('Bonjour {prénom}, [ouvrez]({lien}).')->setButton('Ouvrir')->setButtonPath('/academie');
        $em->persist($a);
        $em->flush();
        $sender = static::getContainer()->get(AutomationSender::class);
        $this->assertSame([], $sender->due($a, $today), 'En pause : personne');

        $a->setEnabled(true, $today->modify('-1 day'));
        $em->flush();
        $due = array_column($sender->due($a, $today), 0);
        $this->assertContains($newcomer->getId(), $due);
        $this->assertNotContains($old->getId(), $due, 'Jamais rétroactif');
        $this->assertNotContains($unverified->getId(), $due);

        // (la base de test contient beaucoup de comptes créés aujourd'hui : envoi ciblé sur ce membre)
        $key = 'auto-'.$a->getId().'-x';
        $this->assertTrue($sender->send($a, $newcomer, $key));
        $mail = $this->sentTo($newcomer)[0];
        $this->assertSame('Bienvenue '.$newcomer->getDisplayName(), $mail->getSubject());
        $this->assertStringContainsString('/academie', (string) $mail->getHtmlBody());
        $this->assertStringContainsString('Se désabonner', (string) $mail->getHtmlBody());
        $this->assertFalse($sender->send($a, $newcomer, $key), 'Une seule fois par personne');
        $this->assertCount(1, $this->sentTo($newcomer));

        $a->setAudience('PRO');
        $this->assertFalse($sender->matches($a, $newcomer), 'Public : PRO seulement');
        $newcomer->getNotificationPreference()?->setNotifyAnnouncements(false);
        $a->setAudience('ALL');
        $this->assertFalse($sender->matches($a, $newcomer), 'A coupé les messages de l\'équipe');
    }

    public function testTheAdminCanSwitchRewriteAndCreate(): void
    {
        $admin = static::getContainer()->get(UserRepository::class)->findOneByEmail('admin@kiinisawa.com');
        $this->client->loginUser($admin);
        $t = ['_csrf_token' => FixedCsrfTokenManager::VALUE];

        $this->client->request('GET', '/admin/emails');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Vos e-mails automatiques');

        $this->client->request('POST', '/admin/emails/weekly/activer', $t + ['enabled' => '0']);
        $this->assertResponseRedirects('/admin/emails/weekly');
        $this->assertFalse(static::getContainer()->get(EmailSettings::class)->isEnabled('weekly'));
        $this->client->request('POST', '/admin/emails/code/activer', $t + ['enabled' => '0']);
        static::getContainer()->get(EmailSettings::class)->reset();
        $this->assertTrue(static::getContainer()->get(EmailSettings::class)->isEnabled('code'), 'Indispensable : jamais coupé');

        // Texte refusé sans {code}, puis brouillon, essai, publication, retour à l'origine
        $this->client->request('POST', '/admin/emails/code/texte', $t + ['subject' => 'Votre code', 'body' => 'Bonjour', 'action' => 'brouillon']);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'indispensable');
        $this->client->request('POST', '/admin/emails/code/texte', $t + ['subject' => 'Code : {code}', 'body' => 'Bonjour {prénom}, votre code : **{code}**', 'action' => 'brouillon']);
        $this->assertResponseRedirects('/admin/emails/code?version=brouillon');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.em-meta', 'Code : 482913');
        $this->client->request('POST', '/admin/emails/code/essai', $t + ['version' => 'brouillon']);
        $this->assertSame('[Essai] Code : 482913', $this->getMailerMessages()[0]->getSubject());
        $this->client->request('POST', '/admin/emails/code/publier', $t);
        $this->em()->clear();
        $this->assertSame('Code : {code}', $this->em()->find(EmailSetting::class, 'code')?->getSubject());
        $this->client->request('POST', '/admin/emails/code/origine', $t);
        $this->em()->clear();
        $this->assertFalse($this->em()->find(EmailSetting::class, 'code')?->isRewritten());

        // Délai hors limites refusé
        $this->client->request('POST', '/admin/emails/habits/delais', $t + ['jours' => '99']);
        static::getContainer()->get(EmailSettings::class)->reset();
        $this->assertSame(3, static::getContainer()->get(EmailSettings::class)->param('habits', 'jours'));
        $this->client->request('POST', '/admin/emails/habits/delais', $t + ['jours' => '5']);
        static::getContainer()->get(EmailSettings::class)->reset();
        $this->assertSame(5, static::getContainer()->get(EmailSettings::class)->param('habits', 'jours'));

        // E-mail automatique : créé en pause, adresse de bouton vérifiée
        $this->client->request('POST', '/admin/emails/automatiques/nouveau', $t + ['name' => 'Essai absence', 'trigger' => 'INACTIVE', 'days' => '30', 'audience' => 'ALL',
            'subject' => 'On pense à vous, {prénom}', 'body' => 'Bonjour {prénom}', 'button' => 'Revenir', 'buttonPath' => 'https://ailleurs.example']);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('commence par', (string) $this->client->getResponse()->getContent());
        $this->client->request('POST', '/admin/emails/automatiques/nouveau', $t + ['name' => 'Essai absence', 'trigger' => 'INACTIVE', 'days' => '30', 'audience' => 'ALL',
            'subject' => 'On pense à vous, {prénom}', 'body' => 'Bonjour {prénom}', 'button' => 'Revenir', 'buttonPath' => '/dashboard']);
        $a = $this->em()->getRepository(EmailAutomation::class)->findOneBy(['name' => 'Essai absence']);
        $this->assertNotNull($a);
        $this->assertFalse($a->isEnabled());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'il partirait vers');
        $this->client->request('POST', '/admin/emails/automatiques/'.$a->getId().'/activer', $t + ['enabled' => '1']);
        $this->em()->clear();
        $this->assertTrue($this->em()->find(EmailAutomation::class, $a->getId())->isEnabled());
        $this->client->request('GET', '/admin/emails');
        $this->assertSelectorTextContains('main', 'Essai absence');
    }
}
