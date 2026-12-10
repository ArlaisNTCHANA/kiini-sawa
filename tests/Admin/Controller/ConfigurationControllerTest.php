<?php

namespace App\Tests\Admin\Controller;

use App\Admin\Entity\AppConfig;
use App\Compte\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ConfigurationControllerTest extends WebTestCase
{
    public function testAdminConfigRedirectsToLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/config');

        $this->assertResponseRedirects('/login');
    }

    public function testAdminConfigRendersSuccessfully(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);
        $testUser = $userRepository->findOneByEmail('admin@kiinisawa.com');

        $client->loginUser($testUser);
        $crawler = $client->request('GET', '/admin/config');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Réglages de l\'application');
        $this->assertSelectorExists('textarea[name="app_config[defaultPurposeStatement]"]');
    }

    public function testAdminConfigFormSubmission(): void
    {
        $client = static::createClient();
        $userRepository = static::getContainer()->get(UserRepository::class);
        $testUser = $userRepository->findOneByEmail('admin@kiinisawa.com');

        $client->loginUser($testUser);
        $crawler = $client->request('GET', '/admin/config');

        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['app_config[defaultPurposeStatement]'] = 'Nouveau But de Dieu par défaut';
        $form['app_config[proMonthlyPriceXaf]'] = 10000;
        $form['app_config[yearlyDiscountPct]'] = 20;
        $form['app_config[trialDurationDays]'] = 30;

        $client->submit($form);
        $this->assertResponseRedirects('/admin/config');

        $client->followRedirect();
        $this->assertSelectorTextContains('body', 'La configuration de la plateforme a été mise à jour avec succès.');

        // Verify database entry
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $config = $em->getRepository(AppConfig::class)->find('default');
        $this->assertEquals('Nouveau But de Dieu par défaut', $config->getDefaultPurposeStatement());
        // Tarifs calculés (10/12/2026) : 12 × 10 000 − 20 % = 96 000 FCFA ; l'euro par la parité fixe
        $this->assertSame(10000, $config->getProMonthlyPriceXaf());
        $this->assertSame(96000, $config->getProYearlyPriceXaf());
        $this->assertSame(15.24, $config->getProMonthlyPrice());
        $this->assertSame(146.35, $config->getProYearlyPrice());
        // La base de test n'est pas remise à zéro : on rend les prix d'origine aux autres tests
        $config->setProMonthlyPriceXaf(6500)->setYearlyDiscountPct(32.7);
        $em->flush();
        $this->assertEquals(30, $config->getTrialDurationDays());
    }

    /** Le tableau « Prix obtenus » suit les réglages ; une remise hors limites est refusée. */
    public function testComputedPricesTableAndDiscountLimits(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(UserRepository::class)->findOneByEmail('admin@kiinisawa.com'));
        $crawler = $client->request('GET', '/admin/config');
        $this->assertSelectorTextContains('#tarifs-calcules [data-ligne="annuel"]', '52 500 FCFA');
        $this->assertSelectorTextContains('#tarifs-calcules [data-ligne="annuel"]', '80,04 €');
        $this->assertSelectorTextContains('#tarifs-calcules [data-ligne="annuel"]', '78 000 FCFA', 'Prix avant remise : 12 × 6 500');
        $this->assertSelectorTextContains('#tarifs-calcules [data-ligne="annuel"]', '−32,7 %');
        $this->assertSelectorTextContains('#tarifs-orga-calcules [data-ligne="pack250"]', '5 000 000 FCFA', 'Avant remise : 250 × 20 000');
        $this->assertSelectorTextContains('#tarifs-orga-calcules [data-ligne="pack250"]', '−35 %');
        $this->assertSelectorTextContains('#tarifs-orga-calcules [data-ligne="pack250"]', '3 250 000 FCFA');
        $this->assertSelectorTextContains('#tarifs-orga-calcules [data-ligne="pack10"]', 'aucune');

        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['app_config[duoDiscountPct]'] = 95;
        $client->submit($form);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', '90');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $this->assertNotEquals(95.0, $em->getRepository(AppConfig::class)->find('default')->getDuoDiscountPct());
    }
}
