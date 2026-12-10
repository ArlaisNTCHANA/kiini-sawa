<?php

namespace App\Tests\Compte;

use App\Abonnement\Service\SubscriptionManager;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Pages légales corrigées le 01/12/2026 : prix des CGV tirés des réglages, remboursement, plus de plateforme européenne
 * de règlement des litiges (fermée en juillet 2025), partages, copie hors ligne et feedback des proches.
 */
class LegalPagesTest extends WebTestCase
{
    public function testTheSalesTermsShowTheCurrentPricesAndHowToGetARefund(): void
    {
        $client = static::createClient();
        $s = static::getContainer()->get(SubscriptionManager::class);
        $client->request('GET', '/cgv');
        $this->assertResponseIsSuccessful();
        $page = $client->getResponse()->getContent();
        foreach ([['MONTHLY', 'EUR'], ['YEARLY', 'XAF'], ['DUO', 'XAF']] as [$period, $currency]) {
            $this->assertStringContainsString(SubscriptionManager::formatAmount($s->price($period, $currency), $currency), $page);
        }
        $this->assertStringNotContainsString('{pro_', $page);
        $this->assertStringContainsString('Pour demander un remboursement', $page);
        $this->assertStringNotContainsString('plateforme européenne', $page);
    }

    public function testTheTermsAndPrivacyPolicyCoverSharingOfflineCopyAndFeedback(): void
    {
        $client = static::createClient();
        $client->request('GET', '/cgu');
        $page = $client->getResponse()->getContent();
        foreach (['Défis collectifs', 'Feedback de vos proches', 'Espace couple', 'sans réseau'] as $text) {
            $this->assertStringContainsString($text, $page);
        }
        $this->assertStringNotContainsString('droit français', $page);

        $this->assertStringNotContainsString('COMPLÉTER', $page);

        $client->request('GET', '/confidentialite');
        $page = $client->getResponse()->getContent();
        $this->assertStringContainsString('Si vous demandez un feedback à vos proches', $page);
        $this->assertStringContainsString('Copie gardée sur votre appareil', $page);
        // v5 (08/12/2026) : adresses des proches invités
        $this->assertStringContainsString('Si vous invitez un proche', $page);
        // v6 (08/12/2026) : photo du couple
        $this->assertStringContainsString('La photo du couple', $page);
        // v7 (09/12/2026) : femme ou homme
        $this->assertStringContainsString('Femme ou homme', $page);
        // v8 (09/12/2026) : pays de résidence
        $this->assertStringContainsString('Pays de résidence', $page);
        // v9 (10/12/2026) : paiement en ligne SasPay
        $this->assertStringContainsString('SasPay (saspay.me), prestataire de paiement par Mobile Money', $page);
        $this->assertStringNotContainsString('Si un prestataire de paiement en ligne est ajouté plus tard', $page);
        $this->assertStringContainsString('10 décembre 2026', $page);

        // CGV v3 (10/12/2026) : paiement en ligne SasPay à côté du paiement déclaré
        $client->request('GET', '/cgv');
        $page = $client->getResponse()->getContent();
        $this->assertStringContainsString('Paiement en ligne par Mobile Money', $page);
        $this->assertStringContainsString('notre prestataire SasPay', $page);
        $this->assertStringContainsString('Paiement déclaré', $page);
        $this->assertStringContainsString('10 décembre 2026', $page);
    }

    public function testNoCompanyPlaceholderIsLeft(): void
    {
        $client = static::createClient();
        foreach (['/mentions-legales', '/confidentialite', '/cgu', '/cgv'] as $url) {
            $client->request('GET', $url);
            $page = $client->getResponse()->getContent();
            $this->assertStringNotContainsString('COMPLÉTER', $page, $url);
            $this->assertStringNotContainsString('CONFIRMER', $page, $url);
            $this->assertStringNotContainsString('immatricul', $page, $url);
        }
        foreach (['abonnement', 'organisation'] as $dir) {
            $this->assertStringNotContainsString('COMPLÉTER', (string) file_get_contents(__DIR__.'/../../templates/'.$dir.'/receipt.html.twig'));
        }
    }
}
