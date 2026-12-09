<?php

namespace App\Tests\Compte;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Inscription depuis l'invitation de la page merci du feedback (02/12/2026) : après la vérification de l'e-mail, la
 * personne arrive sur ce qu'elle a choisi (son propre feedback, ou le test DISC), puis l'accueil complet plus tard.
 */
class SignupIntentTest extends WebTestCase
{
    use AccountTestTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function signUpAndVerify(string $intent): string
    {
        $email = $this->uniqueEmail('intention-'.$intent);
        $crawler = $this->client->request('GET', '/inscription?commencer='.$intent.'&utm_source=feedback&utm_content=merci-'.$intent);
        $form = $crawler->selectButton('Créer mon compte')->form();
        $form['acceptTerms']->tick();
        $this->client->submit($form, ['firstName' => 'Lydie', 'email' => $email, 'password' => 'une phrase assez longue', 'dateOfBirth' => '1990-05-12', 'gender' => 'FEMME', 'country' => 'Cameroun']);
        $this->assertResponseRedirects('/verification-email');
        $code = $this->codeFrom($this->lastEmail());
        $crawler = $this->client->request('GET', '/verification-email');
        $this->client->submit($crawler->selectButton('Valider')->form(), ['code' => $code]);

        return $email;
    }

    public function testAskingForMyOwnFeedbackLeadsToMyFeedbackPage(): void
    {
        $this->signUpAndVerify('feedback');
        $this->assertResponseRedirects('/mes-tests/feedback');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        // Une seule fois : ensuite, l'accueil habituel reprend
        $this->client->request('GET', '/dashboard');
        $this->assertResponseRedirects('/onboarding');
    }

    public function testDiscoveringMyDiscProfileLeadsToTheTest(): void
    {
        $this->signUpAndVerify('disc');
        $this->assertResponseRedirects('/mes-tests/questionnaire/disc');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testAnUnknownIntentIsIgnored(): void
    {
        $this->signUpAndVerify('admin');
        $this->assertResponseRedirects('/onboarding');
    }
}
