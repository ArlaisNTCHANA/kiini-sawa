<?php

namespace App\Tests\Livres;

use App\Compte\Entity\User;
use App\Livres\Entity\Book;
use App\Livres\Entity\BookAction;
use App\Livres\Entity\BookNote;
use App\Livres\Entity\BookTag;
use App\Tests\Compte\AccountTestTrait;
use App\Tests\Support\FixedCsrfTokenManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « Mes livres », lots 1 et 2 (09/12/2026) : un seul formulaire pour noter, modifier une note, la page qui avance, le
 * verset cliquable, « Marquer comme lu », pas de doublon, couverture gardée ; recherche, notes par page, filtres
 * cumulables et tri, étagères en pastilles et leur gestion, « Prochain à lire ». Lot 3 : « Prêté à… », « En faire une
 * action » depuis la fiche de fin de lecture, fiche complète en PDF.
 */
class ReadingToolsTest extends WebTestCase
{
    use AccountTestTrait;

    private const TOKEN = FixedCsrfTokenManager::VALUE;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** @param array<string, mixed> $extra */
    private function book(User $user, string $title = 'Le leader serviteur', array $extra = []): Book
    {
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => $title, 'author' => 'Jean Exemple', 'pageCount' => '300'] + $extra);
        $this->assertResponseRedirects();
        $this->em()->clear();

        return $this->em()->getRepository(Book::class)->findBy(['user' => $user->getId()], ['id' => 'DESC'])[0];
    }

    private function reload(Book $book): Book
    {
        $this->em()->clear();

        return $this->em()->find(Book::class, $book->getId());
    }

    private function note(Book $book, string $kind, string $content, string $page = ''): void
    {
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => $kind, 'content' => $content, 'page' => $page]);
    }

    public function testOneNoteFormOnTopAndTheListsBelow(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);

        $this->client->request('GET', '/mes-livres/'.$book->getId());
        $this->assertCount(1, $this->client->getCrawler()->filter('form[action$="/notes"]'), 'Un seul formulaire pour noter');
        $this->assertSelectorExists('#noter input[name="bibleRef"]');
        $this->assertSelectorExists('#noter textarea[name="comment"]');

        // Depuis l'onglet Citations, le formulaire est prêt pour une citation
        $this->client->request('GET', '/mes-livres/'.$book->getId().'?onglet=citations');
        $this->assertSelectorExists('#noter input[name="kind"][value="QUOTE"]');
        $this->assertCount(1, $this->client->getCrawler()->filter('form[action$="/notes"]'));
    }

    public function testANoteCanBeCorrectedAndKeepsItsAction(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->note($book, 'NOTE', 'Srevir avant de diriger.', '12');
        $note = $this->reload($book)->getPlainNotes()[0];
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/actions', ['_csrf_token' => self::TOKEN, 'title' => 'Écouter mon équipe', 'plan' => 'VIE', 'sourceId' => (string) $note->getId()]);

        $this->client->request('POST', '/mes-livres/notes/'.$note->getId().'/modifier', ['_csrf_token' => self::TOKEN, 'content' => 'Servir avant de diriger.', 'page' => '14', 'bibleRef' => 'Marc 10:45', 'comment' => '']);
        $this->assertResponseRedirects('/mes-livres/'.$book->getId().'?onglet=notes#note-'.$note->getId());
        $this->em()->clear();
        $note = $this->em()->find(BookNote::class, $note->getId());
        $this->assertSame('Servir avant de diriger.', $note->getContent());
        $this->assertSame('14', $note->getPage());
        $this->assertSame('Marc 10:45', $note->getBibleRef());
        $action = $this->em()->getRepository(BookAction::class)->findOneBy(['book' => $book->getId()]);
        $this->assertSame($note->getId(), $action->getSource()?->getId(), 'L\'action reste reliée à la note corrigée');

        // Vide : refusé ; la note d'une autre personne : introuvable
        $this->client->request('POST', '/mes-livres/notes/'.$note->getId().'/modifier', ['_csrf_token' => self::TOKEN, 'content' => '  ']);
        $this->em()->clear();
        $this->assertSame('Servir avant de diriger.', $this->em()->find(BookNote::class, $note->getId())->getContent());
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('POST', '/mes-livres/notes/'.$note->getId().'/modifier', ['_csrf_token' => self::TOKEN, 'content' => 'Intrusion']);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testANoteFurtherInTheBookMovesTheReadingForward(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/page', ['_csrf_token' => self::TOKEN, 'currentPage' => '42']);

        $this->note($book, 'QUOTE', 'Le plus grand parmi vous sera votre serviteur.', '68');
        $this->assertSame(68, $this->reload($book)->getCurrentPage());
        $this->note($book, 'NOTE', 'Retour en arrière.', '20');
        $this->assertSame(68, $this->reload($book)->getCurrentPage(), 'Jamais en arrière');
        $this->note($book, 'NOTE', 'Page imaginaire.', '900');
        $this->assertSame(68, $this->reload($book)->getCurrentPage(), 'Jamais au-delà du livre');
        $this->note($book, 'NOTE', 'Avec « p. ».', 'p. 75');
        $this->assertSame(75, $this->reload($book)->getCurrentPage());
    }

    public function testTheLinkedVerseOpensTheBibleAndTheLastPageOffersToFinish(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'NOTE', 'content' => 'Garder son cœur.', 'bibleRef' => 'Proverbes 4:23']);
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/notes', ['_csrf_token' => self::TOKEN, 'kind' => 'NOTE', 'content' => 'Référence libre.', 'bibleRef' => 'mon verset préféré']);

        $this->client->request('GET', '/mes-livres/'.$book->getId());
        $href = $this->client->getCrawler()->filter('a.lv-verse')->attr('href');
        $this->assertStringStartsWith('/bible/proverbes/4', $href);
        $this->assertStringEndsWith('#v23', $href);
        $this->assertCount(1, $this->client->getCrawler()->filter('a.lv-verse'), 'Une référence non reconnue reste du texte');
        $this->assertSelectorNotExists('#lv-mark-read');

        $this->client->request('POST', '/mes-livres/'.$book->getId().'/page', ['_csrf_token' => self::TOKEN, 'currentPage' => '300']);
        $this->client->request('GET', '/mes-livres/'.$book->getId());
        $this->assertSelectorExists('#lv-mark-read');
        $this->client->submit($this->client->getCrawler()->filter('#lv-mark-read')->form());
        $this->assertResponseRedirects('/mes-livres/'.$book->getId().'?onglet=fiche#fin-de-lecture');
        $this->assertSame('READ', $this->reload($book)->getStatus());
    }

    public function testTheSameBookIsNotAddedTwiceAndTheCoverSeenIsKept(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user, 'Le leader serviteur');
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => 'le leader SERVITEUR', 'author' => 'jean exemple']);
        $this->assertResponseRedirects('/mes-livres/'.$book->getId());
        $this->assertCount(1, $this->em()->getRepository(Book::class)->findBy(['user' => $user->getId()]));
        // Même titre, autre auteur : un autre livre
        $this->client->request('POST', '/mes-livres/ajouter', ['_csrf_token' => self::TOKEN, 'title' => 'Le leader serviteur', 'author' => 'Autre Auteur']);
        $this->assertCount(2, $this->em()->getRepository(Book::class)->findBy(['user' => $user->getId()]));

        // Couverture vue dans les résultats (Open Library), sans ISBN
        $withCover = $this->book($user, 'Let Them Theory', ['coverId' => '14820271', 'choisi' => '1']);
        $this->assertNotNull($withCover->getCover());
    }

    public function testSearchFindsTitlesAndNotesAndFiltersCombine(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $a = $this->book($user, 'Le leader serviteur', ['newTags' => 'Leadership']);
        $b = $this->book($user, 'La prière', ['newTags' => 'Foi']);
        $c = $this->book($user, 'Diriger avec foi', ['tags' => ['Leadership']]);
        $this->note($b, 'NOTE', 'La persévérance dans la prière change tout.');
        $this->client->request('POST', '/mes-livres/'.$c->getId(), ['_csrf_token' => self::TOKEN, 'status' => 'READ']);

        $this->client->request('GET', '/mes-livres', ['q' => 'persévérance']);
        $this->assertSelectorTextContains('main', 'La prière');
        $this->assertSelectorTextContains('.lv-hit', 'La persévérance dans la prière');
        $this->assertSelectorTextNotContains('main .lv-shelf', 'Le leader serviteur');

        $leadership = $this->em()->getRepository(BookTag::class)->findOneBy(['user' => $user->getId(), 'name' => 'Leadership']);
        $this->client->request('GET', '/mes-livres', ['statut' => 'READ', 'etiquette' => $leadership->getId()]);
        $this->assertSelectorTextContains('main .lv-shelf', 'Diriger avec foi');
        $this->assertSelectorTextNotContains('main .lv-shelf', 'Le leader serviteur');
        // Les liens gardent l'autre filtre ; recliquer sur un filtre actif l'enlève
        $this->assertSelectorExists('a.lv-chip[href*="statut=TO_READ"][href*="etiquette='.$leadership->getId().'"]');
        $this->assertSelectorExists('a.lv-chip.is-active[href*="statut=READ"]:not([href*="etiquette"])');

        // Un tri choisi vaut pour toute la liste, tous statuts confondus
        $this->client->request('GET', '/mes-livres', ['tri' => 'titre', 'etiquette' => $leadership->getId()]);
        $titles = $this->client->getCrawler()->filter('.lv-shelf .lv-book__title')->each(fn ($n) => $n->text());
        $this->assertSame(['Diriger avec foi', 'Le leader serviteur'], $titles);
        $this->assertSame([$a->getId()], array_map(fn (Book $x) => $x->getId(), array_values(array_filter(
            $this->em()->getRepository(Book::class)->findBy(['user' => $user->getId()]),
            fn (Book $x) => $x->getTitle() === 'Le leader serviteur'))));
    }

    public function testNotesCanBeReadInTheOrderOfTheBook(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->note($book, 'NOTE', 'Troisième', '90');
        $this->note($book, 'NOTE', 'Sans page');
        $this->note($book, 'NOTE', 'Première', '10');

        $this->client->request('GET', '/mes-livres/'.$book->getId().'?onglet=notes&ordre=page');
        $texts = $this->client->getCrawler()->filter('.lv-list .lv-text')->each(fn ($n) => $n->text());
        $this->assertSame(['Première', 'Troisième', 'Sans page'], $texts);
    }

    public function testShelvesArePickedInOneClickAndCanBeRenamedMergedOrDeleted(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user, 'Le leader serviteur', ['newTags' => 'Leadrship, Famille']);
        $this->assertSame(['Famille', 'Leadrship'], $this->reload($book)->getTags()->map(fn (BookTag $t) => $t->getName())->getValues());

        // Pastilles dans la fiche : décocher tout enlève les étagères, le statut seul n'y touche pas
        $this->client->request('GET', '/mes-livres/'.$book->getId().'?onglet=fiche');
        $this->assertSelectorExists('.lv-pick input[type="checkbox"][value="Famille"][checked]');
        $this->client->request('POST', '/mes-livres/'.$book->getId(), ['_csrf_token' => self::TOKEN, 'status' => 'READING']);
        $this->assertCount(2, $this->reload($book)->getTags());

        $tags = $this->em()->getRepository(BookTag::class)->findBy(['user' => $user->getId()], ['name' => 'ASC']);
        [$famille, $typo] = $tags;
        $other = $this->book($user, 'La famille', ['tags' => ['Leadership']]);
        $leadership = $this->em()->getRepository(BookTag::class)->findOneBy(['user' => $user->getId(), 'name' => 'Leadership']);

        $this->client->request('GET', '/mes-livres/etageres');
        $this->assertSelectorTextContains('#etagere-'.$typo->getId(), '1 livre');

        // Renommer « Leadrship » en « Leadership » : fusion, le livre passe dans l'autre étagère
        $this->client->request('POST', '/mes-livres/etageres/'.$typo->getId().'/renommer', ['_csrf_token' => self::TOKEN, 'name' => 'leadership']);
        $this->em()->clear();
        $this->assertNull($this->em()->find(BookTag::class, $typo->getId()));
        $names = $this->reload($book)->getTags()->map(fn (BookTag $t) => $t->getName())->getValues();
        $this->assertSame(['Famille', 'Leadership'], $names);

        // Supprimer « Famille » : les livres restent
        $this->client->request('POST', '/mes-livres/etageres/'.$famille->getId().'/supprimer', ['_csrf_token' => self::TOKEN]);
        $this->assertCount(2, $this->em()->getRepository(Book::class)->findBy(['user' => $user->getId()]));
        $this->assertSame(['Leadership'], $this->reload($book)->getTags()->map(fn (BookTag $t) => $t->getName())->getValues());

        // L'étagère d'une autre personne : introuvable
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('POST', '/mes-livres/etageres/'.$leadership->getId().'/supprimer', ['_csrf_token' => self::TOKEN]);
        $this->assertResponseStatusCodeSame(404);
        $this->assertNotNull($other);
    }

    public function testUpToThreeNextReadsComeFirstInToRead(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $books = [];
        foreach (['Un', 'Deux', 'Trois', 'Quatre', 'Cinq'] as $title) {
            $books[$title] = $this->book($user, $title);
        }
        foreach (['Quatre', 'Deux', 'Trois', 'Un'] as $title) {
            $this->client->request('POST', '/mes-livres/'.$books[$title]->getId().'/prochain', ['_csrf_token' => self::TOKEN, 'prochain' => '1']);
        }
        $this->assertFalse($this->reload($books['Un'])->isNextUp(), 'Trois au plus');

        $this->client->request('GET', '/mes-livres');
        $titles = $this->client->getCrawler()->filter('#lv-shelf-to_read ~ .lv-covers .lv-covers__title, .lv-section:has(#lv-shelf-to_read) .lv-covers__title')->each(fn ($n) => $n->text());
        $first = \array_slice($titles, 0, 3);
        sort($first);
        $this->assertSame(['Deux', 'Quatre', 'Trois'], $first, 'Les trois prochains en tête de « À lire »');
        $this->assertCount(3, $this->client->getCrawler()->filter('.lv-pin'));

        // Commencé : il n'est plus « prochain »
        $this->client->request('POST', '/mes-livres/'.$books['Deux']->getId().'/page', ['_csrf_token' => self::TOKEN, 'currentPage' => '5']);
        $this->assertFalse($this->reload($books['Deux'])->isNextUp());
        $this->client->request('POST', '/mes-livres/'.$books['Un']->getId().'/prochain', ['_csrf_token' => self::TOKEN, 'prochain' => '1']);
        $this->assertTrue($this->reload($books['Un'])->isNextUp());
    }

    public function testALentBookShowsWhoHasItUntilItIsReturned(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId(), ['_csrf_token' => self::TOKEN, 'onglet' => 'fiche', 'title' => 'Le leader serviteur', 'lentTo' => 'Paul']);
        $book = $this->reload($book);
        $this->assertSame('Paul', $book->getLentTo());
        $this->assertNotNull($book->getLentAt());

        $this->client->request('GET', '/mes-livres');
        $this->assertSelectorTextContains('.lv-lent-badge', 'Prêté à Paul');
        $this->client->request('GET', '/mes-livres/'.$book->getId());
        $this->assertSelectorTextContains('.lv-lent-line', 'Prêté à Paul depuis le');

        // « Il m'a été rendu »
        $this->client->submit($this->client->getCrawler()->filter('.lv-lent-line')->form());
        $book = $this->reload($book);
        $this->assertNull($book->getLentTo());
        $this->assertNull($book->getLentAt());
    }

    public function testTheEndOfReadingCardBecomesAnAction(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->client->request('POST', '/mes-livres/'.$book->getId(), ['_csrf_token' => self::TOKEN, 'onglet' => 'fiche', 'willDo' => "Écouter avant de décider.\nEt prier plus.", 'passOn' => 'À Paul, mon fils.', 'puis' => 'faire']);
        $this->assertResponseRedirects('/mes-livres/'.$book->getId().'?onglet=actions&fiche=faire#nouvelle-action');
        $this->assertSame("Écouter avant de décider.\nEt prier plus.", $this->reload($book)->getWillDo(), 'La fiche est enregistrée d\'abord');
        $this->client->followRedirect();
        $this->assertSelectorExists('#lv-action[value="Écouter avant de décider."]');

        $this->client->request('GET', '/mes-livres/'.$book->getId().'?onglet=actions&fiche=transmettre');
        $this->assertSelectorExists('#lv-action[value="Transmettre « Le leader serviteur » : À Paul, mon fils."]');
        $this->assertSelectorExists('#lv-plan option[value="TRANSMISSION"][selected]');
    }

    public function testTheWholeBookCardDownloadsAsPdfForItsOwnerOnly(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user);
        $this->note($book, 'QUOTE', 'Le plus grand parmi vous sera votre serviteur.', '42');
        $this->note($book, 'NOTE', 'Servir avant de diriger.', '12');

        $this->client->request('GET', '/mes-livres/'.$book->getId());
        $this->assertSelectorExists('a[href="/mes-livres/'.$book->getId().'/fiche.pdf"]');
        $this->client->request('GET', '/mes-livres/'.$book->getId().'/fiche.pdf');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());
        $this->assertStringContainsString('kiini-sawa-livre-le-leader-serviteur.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/mes-livres/'.$book->getId().'/fiche.pdf');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testABookCoverCanBeFoundOrChangedAfterwards(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user, 'The Let Them Theory', ['author' => 'Mel Robbins']);
        $this->assertNull($book->getCover());

        $this->client->request('GET', '/mes-livres/'.$book->getId());
        $this->assertSelectorTextContains('a.lv-cover-link', 'Chercher une couverture');

        // Les couvertures de chaque édition, avec l'éditeur, l'année et la langue ; jamais la couverture « -1 »
        $crawler = $this->client->request('GET', '/mes-livres/'.$book->getId().'/couverture');
        $this->assertResponseIsSuccessful();
        $labels = $crawler->filter('.lv-cover-choice__meta')->each(static fn ($n) => $n->text());
        $this->assertContains('Hay House LLC · 2024 · anglais', $labels);
        $this->assertContains('Albatroz · 2025 · portugais', $labels);
        $this->assertSame(0, $crawler->filter('input[name=coverId][value="-1"]')->count());

        $this->client->submit($crawler->filter('.lv-cover-choice')->eq(1)->form());
        $this->assertResponseRedirects('/mes-livres/'.$book->getId());
        $this->assertNotNull($this->reload($book)->getCover());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('a.lv-cover-link', 'Changer');

        // Retirer la couverture
        $crawler = $this->client->request('GET', '/mes-livres/'.$book->getId().'/couverture');
        $this->client->submit($crawler->filterXPath('//form[input[@name="coverId" and @value="retirer"]]')->form());
        $this->assertNull($this->reload($book)->getCover());

        // Le livre d'un autre : introuvable
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('GET', '/mes-livres/'.$book->getId().'/couverture');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testOwnPhotoOrImageCanBecomeTheCover(): void
    {
        $user = $this->createUser(pro: true);
        $this->client->loginUser($user);
        $book = $this->book($user, 'Un livre sans couverture en ligne');

        $crawler = $this->client->request('GET', '/mes-livres/'.$book->getId().'/couverture');
        $this->assertSelectorTextContains('.lv-cover-upload', 'Prendre une photo ou choisir une image');
        $form = $crawler->filter('form.lv-cover-upload')->form();

        // Une grande image PNG transparente : redessinée en JPEG de 600 px au plus, sur fond blanc
        $png = $this->imageFile(1200, 900, 'png');
        $form['photo']->upload($png);
        $this->client->submit($form);
        $this->assertResponseRedirects('/mes-livres/'.$book->getId());
        $cover = $this->reload($book)->getCover();
        $this->assertNotNull($cover);
        $this->assertStringEndsWith('.jpg', $cover);
        $path = static::getContainer()->get(\App\Livres\Service\CoverStore::class)->path($cover);
        [$w, $h] = getimagesize((string) $path);
        $this->assertSame([600, 450], [$w, $h]);
        $this->assertSame(255, imagecolorat(imagecreatefromjpeg((string) $path), 5, 5) >> 16 & 0xFF, 'Fond blanc, pas noir');

        // Ce qui n'est pas une image : refusé, la couverture ne change pas
        $crawler = $this->client->request('GET', '/mes-livres/'.$book->getId().'/couverture');
        $form = $crawler->filter('form.lv-cover-upload')->form();
        $text = tempnam(sys_get_temp_dir(), 'ks').'.jpg';
        file_put_contents($text, 'ceci n\'est pas une image');
        $form['photo']->upload($text);
        $this->client->submit($form);
        $this->assertResponseRedirects('/mes-livres/'.$book->getId().'/couverture');
        $this->assertSame($cover, $this->reload($book)->getCover());

        // Le livre d'un autre : introuvable
        $this->client->loginUser($this->createUser(pro: true));
        $this->client->request('POST', '/mes-livres/'.$book->getId().'/couverture/photo', ['_csrf_token' => 'x']);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testPhonePhotoIsTurnedUprightAndLosesItsHiddenData(): void
    {
        $store = static::getContainer()->get(\App\Livres\Service\CoverStore::class);
        // Photo prise téléphone tenu droit : enregistrée couchée (800 × 400) avec « tourner de 90° » (Orientation 6)
        $jpeg = (string) file_get_contents($this->imageFile(800, 400, 'jpg'));
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"."\x00\x01"."\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06\x00\x00"."\x00\x00\x00\x00";
        $app1 = "Exif\x00\x00".$tiff;
        $jpeg = "\xFF\xD8\xFF\xE1".pack('n', \strlen($app1) + 2).$app1.substr($jpeg, 2);
        $this->assertSame(6, (int) (@exif_read_data('data://image/jpeg;base64,'.base64_encode($jpeg))['Orientation'] ?? 0));

        $name = $store->saveUpload($jpeg);
        $this->assertNotNull($name);
        $bytes = (string) file_get_contents((string) $store->path($name));
        [$w, $h] = getimagesizefromstring($bytes);
        $this->assertSame([300, 600], [$w, $h], 'Remise à l\'endroit, puis réduite');
        $this->assertStringNotContainsString('Exif', $bytes, 'Rien d\'autre que l\'image (lieu, appareil…)');

        $this->assertNull($store->saveUpload('pas une image'));
        $this->assertNull($store->saveUpload(str_repeat('x', \App\Livres\Service\CoverStore::MAX_UPLOAD_BYTES + 1)));
    }

    /** Image d'essai : PNG transparent ou JPEG de couleur, enregistrée dans un fichier temporaire. */
    private function imageFile(int $w, int $h, string $type): string
    {
        $img = imagecreatetruecolor($w, $h);
        $file = tempnam(sys_get_temp_dir(), 'ks').'.'.$type;
        if ('png' === $type) {
            imagesavealpha($img, true);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
            imagefilledrectangle($img, (int) ($w / 3), (int) ($h / 3), (int) ($w / 2), (int) ($h / 2), imagecolorallocate($img, 46, 107, 83));
            imagepng($img, $file);
        } else {
            imagefill($img, 0, 0, imagecolorallocate($img, 200, 150, 46));
            imagejpeg($img, $file, 90);
        }

        return $file;
    }
}
