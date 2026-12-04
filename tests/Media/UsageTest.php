<?php

namespace App\Tests\Media;

use App\Media\Service\UsageReport;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Admin › Utilisation (04/12/2026) : des totaux par jour (rubriques ouvertes, membres venus), jamais qui ;
 * administrateurs et pré-chargements non comptés.
 */
class UsageTest extends WebTestCase
{
    use AccountTestTrait;

    private function hits(string $section): int
    {
        return (int) static::getContainer()->get('doctrine.dbal.default_connection')
            ->fetchOne('SELECT COALESCE(SUM(hits), 0) FROM usage_count WHERE day = CURRENT_DATE AND section = ?', [$section]);
    }

    private function activeToday(): int
    {
        return (int) static::getContainer()->get('doctrine.dbal.default_connection')
            ->fetchOne('SELECT COALESCE(SUM(members), 0) FROM daily_active WHERE day = CURRENT_DATE');
    }

    private function admin(): \App\Compte\Entity\User
    {
        return static::getContainer()->get(\App\Compte\Repository\UserRepository::class)->findOneByEmail('admin@kiinisawa.com');
    }

    public function testEachPageBelongsToTheRightSection(): void
    {
        $this->assertSame('journal', UsageReport::sectionFor('app_journal'));
        $this->assertSame('journal', UsageReport::sectionFor('app_journal_export'));
        $this->assertSame('plan_de_vie', UsageReport::sectionFor('app_plan_wizard'));
        $this->assertSame('mes_plans', UsageReport::sectionFor('app_plans'));
        $this->assertSame('rituels', UsageReport::sectionFor('app_user_habits'));
        $this->assertSame('bilan', UsageReport::sectionFor('app_weekly_review'));
        $this->assertSame('partenaires', UsageReport::sectionFor('app_accountability'));
        $this->assertSame('livre:vision', UsageReport::sectionFor('app_methode_chapter', ['slug' => 'vision']));
        $this->assertNull(UsageReport::sectionFor('app_methode_chapter', ['slug' => 'n-importe-quoi']), 'seuls les vrais chapitres sont comptés');
        $this->assertNull(UsageReport::sectionFor('app_login'));
        $this->assertNull(UsageReport::sectionFor('admin_users'));
        $this->assertNull(UsageReport::sectionFor(null));
    }

    public function testAMemberOpeningTheJournalIsCountedWithoutSayingWho(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $client->loginUser($user);
        $before = $this->hits('journal');

        $client->request('GET', '/journal');
        $this->assertResponseIsSuccessful();
        $this->assertSame($before + 1, $this->hits('journal'));

        $client->request('GET', '/journal', [], [], ['HTTP_SEC_PURPOSE' => 'prefetch']);
        $this->assertSame($before + 1, $this->hits('journal'), 'un pré-chargement n\'est pas une ouverture');

        $columns = static::getContainer()->get('doctrine.dbal.default_connection')->createSchemaManager()->listTableColumns('usage_count');
        $this->assertSame(['day', 'section', 'hits'], array_values(array_map(fn ($c) => $c->getName(), $columns)), 'aucune colonne ne désigne une personne');
    }

    public function testAdminsAreNotCounted(): void
    {
        $client = static::createClient();
        $client->loginUser($this->admin());
        $before = $this->hits('bible');
        $client->request('GET', '/bible');
        $this->assertSame($before, $this->hits('bible'));
    }

    public function testAMemberCountsOncePerDay(): void
    {
        $client = static::createClient();
        $user = $this->createUser();
        $user->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $client->loginUser($user);
        $before = $this->activeToday();

        $client->request('GET', '/dashboard');
        $this->assertSame($before + 1, $this->activeToday(), 'première visite du jour');
        $client->request('GET', '/journal');
        $this->assertSame($before + 1, $this->activeToday(), 'deuxième visite du même jour : pas comptée deux fois');
    }

    public function testThePageIsForAdminsOnlyAndShowsLastVisits(): void
    {
        $client = static::createClient();
        $member = $this->createUser();
        $member->setIsOnboardingCompleted(true);
        $this->em()->flush();
        $client->loginUser($member);
        $client->request('GET', '/journal');
        $client->request('GET', '/admin/utilisation');
        $this->assertResponseStatusCodeSame(403);

        $client->loginUser($this->admin());
        $client->request('GET', '/admin/utilisation');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Les rubriques les plus utilisées');
        $this->assertSelectorTextContains('body', 'Les chapitres du livre KIINI');
        $this->assertSelectorTextContains('body', 'Dernières visites');
        $this->assertStringContainsString((string) $member->getEmail(), (string) $client->getResponse()->getContent(), 'le membre venu à l\'instant est en tête');
    }

    public function testThePrivacyPolicySaysSo(): void
    {
        $client = static::createClient();
        $client->request('GET', '/confidentialite');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Mesure de l\'utilisation');
        $this->assertSelectorTextContains('body', 'ce comptage ne lit jamais ce que vous écrivez');
    }
}
