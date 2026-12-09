<?php

namespace App\Tests\Compte;

use App\Compte\Entity\User;
use App\Compte\Entity\UserProfile;
use App\Couple\Entity\Couple;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Vous êtes : une femme / un homme » (09/12/2026, demande du fondateur) : inscription, profil, invitation de l'accueil
 * pour les comptes existants, et prénom de la femme en premier dans l'espace couple.
 */
final class GenderTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function member(?string $gender = null): User
    {
        $user = $this->createUser();
        $profile = (new UserProfile())->setFirstName('Anne')->setDateOfBirth(new \DateTime('1990-01-01'))->setGender($gender);
        $user->setUserProfile($profile)->setIsOnboardingCompleted(true);
        $this->em()->persist($profile);
        $this->em()->flush();

        return $user;
    }

    public function testRegistrationAsksAndKeepsTheAnswer(): void
    {
        $crawler = $this->client->request('GET', '/inscription');
        $this->assertSelectorExists('input[type=radio][name=gender][value=FEMME][required]');
        $values = ['firstName' => 'Noé', 'email' => $this->uniqueEmail('genre'), 'password' => 'une phrase assez longue', 'dateOfBirth' => '1990-05-12', 'country' => 'Sénégal', 'acceptTerms' => true];

        // Sans réponse : refus, rien n'est créé
        $this->client->request('POST', '/inscription', $values + ['_csrf_token' => $crawler->filter('input[name=_csrf_token]')->attr('value')]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.form-error', 'une femme ou un homme');
        $this->assertNull($this->findUser($values['email']));

        $crawler = $this->client->request('GET', '/inscription');
        $this->client->submit($crawler->selectButton('Créer mon compte')->form(), $values + ['gender' => 'HOMME']);
        $this->assertResponseRedirects('/verification-email');
        $this->assertSame('HOMME', $this->findUser($values['email'])->getUserProfile()->getGender());
    }

    public function testExistingMembersAreAskedOnceAndCanChangeInTheirProfile(): void
    {
        $user = $this->member();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/dashboard');
        $this->assertSelectorExists('[data-gender-prompt]');

        $this->client->submit($crawler->filter('[data-gender-prompt] form')->first()->form(), ['gender' => 'FEMME']);
        $this->assertResponseRedirects('/dashboard');
        $this->client->followRedirect();
        $this->assertSelectorNotExists('[data-gender-prompt]');
        $this->assertSame('FEMME', $this->findUser($user->getEmail())->getUserProfile()->getGender());

        // Dans le profil : modifiable ; une valeur inconnue est refusée
        $crawler = $this->client->request('GET', '/profil');
        // Un seul formulaire, un seul bouton (09/12/2026) : prénom, date et « Vous êtes » enregistrés ensemble
        $this->assertCount(1, $crawler->filter('#informations button[type=submit]'));
        $this->client->submit($crawler->filter('#mes-informations')->form(), ['gender' => 'HOMME', 'firstName' => 'Paul', 'dateOfBirth' => '1985-06-07']);
        $profile = $this->findUser($user->getEmail())->getUserProfile();
        $this->assertSame('HOMME', $profile->getGender());
        $this->assertSame('Paul', $profile->getFirstName());
        $this->assertSame('1985-06-07', $profile->getDateOfBirth()->format('Y-m-d'));
        $this->client->request('POST', '/profil/vous-etes', ['gender' => 'AUTRE', '_csrf_token' => \App\Tests\Support\FixedCsrfTokenManager::VALUE]);
        $this->assertSame('HOMME', $this->findUser($user->getEmail())->getUserProfile()->getGender());

        // « Plus tard » : l'invitation ne revient plus
        $other = $this->member();
        $this->client->loginUser($other);
        $this->client->request('GET', '/dashboard');
        $this->client->submit($this->client->getCrawler()->filter('#genderLater')->form());
        $this->client->followRedirect();
        $this->assertSelectorNotExists('[data-gender-prompt]');
        $this->assertNull($this->findUser($other->getEmail())->getUserProfile()->getGender());
    }

    public function testTheWomanIsShownFirstInTheCouple(): void
    {
        $person = static fn (?string $gender, string $name) => (new User())->setEmail($name.'@exemple.test')->setUserProfile((new UserProfile())->setFirstName($name)->setGender($gender));
        $samuel = $person(UserProfile::MAN, 'Samuel');
        $esther = $person(UserProfile::WOMAN, 'Esther');

        $couple = new Couple($samuel, null);
        $this->assertSame([$samuel, null], $couple->shownInOrder(), 'Pas encore rejoint');
        $couple->join($esther, false);
        $this->assertSame([$esther, $samuel], $couple->shownInOrder(), 'Elle a rejoint : son prénom passe en premier');

        $this->assertSame([$esther, $samuel], (function () use ($esther, $samuel) { $c = new Couple($esther, null); $c->join($samuel, false); return $c->shownInOrder(); })());

        // Sans réponse : l'ordre d'arrivée
        $ruth = $person(null, 'Ruth');
        $c = new Couple($samuel, null);
        $c->join($ruth, false);
        $this->assertSame([$samuel, $ruth], $c->shownInOrder());
    }
}
