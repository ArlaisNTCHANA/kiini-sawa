<?php

namespace App\Tests\Compte;

use App\Abonnement\Service\CurrencyResolver;
use App\Compte\Entity\User;
use App\Compte\Entity\UserProfile;
use App\Compte\Service\CountryList;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

/** Pays de résidence (09/12/2026) : liste à l'inscription (obligatoire) et dans le profil ; la monnaie suit. */
final class CountryTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testRegistrationAsksForTheCountryFromTheList(): void
    {
        $crawler = $this->client->request('GET', '/inscription');
        $this->assertSelectorExists('select[name=country][required] optgroup option[value="Cameroun"]');
        $values = ['firstName' => 'Noé', 'email' => $this->uniqueEmail('pays'), 'password' => 'une phrase assez longue', 'dateOfBirth' => '1990-05-12', 'gender' => 'HOMME', 'acceptTerms' => '1',
            '_csrf_token' => $crawler->filter('input[name=_csrf_token]')->attr('value')];

        foreach (['', 'Wakanda'] as $bad) {
            $this->client->request('POST', '/inscription', $values + ['country' => $bad]);
            $this->assertResponseStatusCodeSame(422);
            $this->assertSelectorTextContains('.form-error', 'pays de résidence');
        }
        $this->assertNull($this->findUser($values['email']));

        $crawler = $this->client->request('GET', '/inscription');
        unset($values['_csrf_token'], $values['acceptTerms']);
        $this->client->submit($crawler->selectButton('Créer mon compte')->form(), $values + ['country' => 'Côte d\'Ivoire', 'acceptTerms' => true]);
        $this->assertResponseRedirects('/verification-email');
        $user = $this->findUser($values['email']);
        $this->assertSame('Côte d\'Ivoire', $user->getUserProfile()->getCountry());
        $this->assertSame('XAF', (new CurrencyResolver())->resolve(new Request(), $user), 'Zone CFA : prix en francs CFA');
    }

    public function testProfileUsesTheListAndKeepsAnOldFreeText(): void
    {
        $user = $this->createUser();
        $profile = (new UserProfile())->setFirstName('Anne')->setCountry('Cameroon (Douala)');
        $user->setUserProfile($profile)->setIsOnboardingCompleted(true);
        $this->em()->persist($profile);
        $this->em()->flush();
        $this->client->loginUser($user);

        // L'ancien texte libre reste affiché et choisi ; enregistrer le reste ne le perd pas
        $crawler = $this->client->request('GET', '/profil');
        $this->assertSame('Cameroon (Douala)', $crawler->filter('select#country option[selected]')->attr('value'));
        $form = $crawler->filter('form[action$="/informations"]')->form();
        $this->client->submit($form, ['city' => 'Douala']);
        $this->assertSame('Cameroon (Douala)', $this->findUser($user->getEmail())->getUserProfile()->getCountry());

        // Un pays de la liste
        $crawler = $this->client->request('GET', '/profil');
        $this->client->submit($crawler->filter('form[action$="/informations"]')->form(), ['country' => 'Belgique']);
        $this->assertSame('Belgique', $this->findUser($user->getEmail())->getUserProfile()->getCountry());

        // Hors liste : refusé
        $this->client->request('POST', '/profil/informations', ['country' => 'Wakanda', 'firstName' => 'Anne', '_csrf_token' => $crawler->filter('form[action$="/informations"] input[name=_csrf_token]')->attr('value')]);
        $this->assertSame('Belgique', $this->findUser($user->getEmail())->getUserProfile()->getCountry());
    }

    public function testFriendlierNamesAndOldTexts(): void
    {
        $list = new CountryList();
        $this->assertSame('République démocratique du Congo', $list->all()['CD']);
        $this->assertSame('CI', $list->codeOf('côte d’ivoire'));
        $this->assertSame('CG', $list->codeOf('Congo (Brazzaville)'));
        $this->assertArrayHasKey('GH', $list->frequent());
        $r = new CurrencyResolver();
        $this->assertTrue($r->isCfaCountryName('Congo (Brazzaville)'));
        $this->assertFalse($r->isCfaCountryName('République démocratique du Congo'), 'La RDC n\'est pas en zone CFA');
        $this->assertFalse($r->isCfaCountryName('Ghana'));
    }
}
