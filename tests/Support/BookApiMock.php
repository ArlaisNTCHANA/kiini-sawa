<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Fausses bases de livres pour les tests de « Mes livres » (aucune requête ne sort de la machine).
 * - 9782070612758 : connu d'Open Library (avec couverture) ;
 * - 9780000000002 : connu seulement de Google Books ;
 * - tout autre numéro : inconnu ;
 * - recherche « petit prince » : deux résultats Google Books ;
 * - œuvre /works/OL39181496W (« The Let Them Theory ») : deux éditions avec couverture (choix d'une couverture).
 * self::$requests compte les appels (pour vérifier que les fiches sont gardées).
 */
final class BookApiMock extends MockHttpClient
{
    public static int $requests = 0;
    /** Appels à la BnF (elle ne sert qu'en complément d'Open Library). */
    public static int $bnfRequests = 0;
    /** Open Library en panne (délai dépassé) pour simuler l'incident du 10/12/2026. */
    public static bool $openLibraryDown = false;

    public function __construct()
    {
        parent::__construct(function (string $method, string $url): MockResponse {
            ++self::$requests;
            if (self::$openLibraryDown && str_starts_with($url, 'https://openlibrary.org/')) {
                return new MockResponse('', ['error' => 'Idle timeout reached for "'.$url.'".']);
            }
            $json = static fn (array $data) => new MockResponse(json_encode($data, \JSON_THROW_ON_ERROR), ['http_code' => 200, 'response_headers' => ['content-type' => 'application/json']]);

            if (str_starts_with($url, 'https://openlibrary.org/api/books')) {
                return str_contains($url, '9782070612758')
                    ? $json(['ISBN:9782070612758' => ['title' => 'Le Petit Prince', 'authors' => [['name' => 'Antoine de Saint-Exupéry']], 'publishers' => [['name' => 'Gallimard']], 'publish_date' => '2007']])
                    : $json([]);
            }
            if (str_starts_with($url, 'https://openlibrary.org/search.json')) {
                $query = mb_strtolower(urldecode((string) parse_url($url, \PHP_URL_QUERY)));

                if (str_contains($query, 'quatre livres')) {
                    return $json(['docs' => array_map(static fn (int $i) => ['title' => 'Livre '.$i, 'author_name' => ['Auteur '.$i]], range(1, 4))]);
                }

                return str_contains($query, 'let them theory')
                    ? $json(['docs' => [['key' => '/works/OL39181496W', 'title' => 'The Let Them Theory', 'author_name' => ['Mel Robbins'], 'isbn' => ['9781401971373'], 'first_publish_year' => 2024, 'publisher' => ['ΔΙΟΠΤΡΑ', 'Hay House LLC'], 'number_of_pages_median' => 320, 'cover_i' => 14820271]]])
                    : $json(['docs' => []]);
            }
            // Présentation de l'éditeur (10/12/2026) : l'édition du Petit Prince renvoie à son œuvre, qui en a une
            if (str_starts_with($url, 'https://openlibrary.org/isbn/9782070612758.json')) {
                return $json(['title' => 'Le Petit Prince', 'works' => [['key' => '/works/OL45804W']]]);
            }
            if (str_starts_with($url, 'https://openlibrary.org/works/OL45804W.json')) {
                return $json(['description' => ['type' => '/type/text', 'value' => "Un aviateur tombé dans le désert rencontre un petit prince venu d'une autre planète ([source][1]).\n\n----------\nAlso contained in:\n[Œuvres complètes](https://openlibrary.org/works/OL1W)\n\n[1]: https://example.org"]]);
            }
            if (str_starts_with($url, 'https://openlibrary.org/works/OL39181496W.json')) {
                return $json(['description' => 'Une méthode simple pour cesser de vouloir tout contrôler et retrouver la paix dans ses relations.']);
            }
            if (str_starts_with($url, 'https://openlibrary.org/works/OL39181496W/editions.json')) {
                return $json(['entries' => [
                    ['publishers' => ['Hay House LLC'], 'publish_date' => 'December 24, 2024', 'languages' => [['key' => '/languages/eng']], 'covers' => [15164500]],
                    ['publishers' => ['Albatroz'], 'publish_date' => 'April 1, 2025', 'languages' => [['key' => '/languages/por']], 'covers' => [15116761, -1]],
                ]]);
            }
            if (str_starts_with($url, 'https://covers.openlibrary.org/')) {
                return new MockResponse(self::png(), ['http_code' => 200, 'response_headers' => ['content-type' => 'image/png']]);
            }
            if (str_starts_with($url, 'https://www.googleapis.com/books/v1/volumes')) {
                $query = urldecode((string) parse_url($url, \PHP_URL_QUERY));
                if (str_contains($query, 'isbn:9780000000002')) {
                    return $json(['items' => [['volumeInfo' => ['title' => 'Le leader serviteur', 'subtitle' => 'Diriger en servant', 'authors' => ['Jean Exemple'], 'publisher' => 'Éditions Test', 'publishedDate' => '2019-03-01']]]]);
                }
                if (str_contains(mb_strtolower($query), 'petit prince')) {
                    return $json(['items' => [
                        ['volumeInfo' => ['title' => 'Le Petit Prince', 'authors' => ['Antoine de Saint-Exupéry'], 'publishedDate' => '1943', 'industryIdentifiers' => [['type' => 'ISBN_13', 'identifier' => '9782070612758']]]],
                        ['volumeInfo' => ['title' => 'Le Petit Prince (édition illustrée)', 'authors' => ['Antoine de Saint-Exupéry']]],
                    ]]);
                }

                return $json(['totalItems' => 0]);
            }
            if (str_starts_with($url, 'https://catalogue.bnf.fr/api/SRU')) {
                ++self::$bnfRequests;
                $query = urldecode((string) parse_url($url, \PHP_URL_QUERY));
                if (str_contains($query, '9782863145005')) {
                    $xml = '<?xml version="1.0" encoding="UTF-8"?>'
                        .'<srw:searchRetrieveResponse xmlns:srw="http://www.loc.gov/zing/srw/" xmlns:dc="http://purl.org/dc/elements/1.1/">'
                        .'<srw:records><srw:record><srw:recordData><oai_dc:dc xmlns:oai_dc="http://www.openarchives.org/OAI/2.0/oai_dc/">'
                        .'<dc:title>Bâtir sur le roc / Marc Exemple</dc:title>'
                        .'<dc:creator>Exemple, Marc (1975-....). Auteur du texte</dc:creator>'
                        .'<dc:publisher>Éditions Farel (Marne-la-Vallée)</dc:publisher>'
                        .'<dc:date>2022</dc:date>'
                        .'<dc:format>1 vol. (240 p.)</dc:format>'
                        .'<dc:identifier>ISBN 978-2-86314-500-5</dc:identifier>'
                        .'</oai_dc:dc></srw:recordData></srw:record></srw:records></srw:searchRetrieveResponse>';

                    return new MockResponse($xml, ['http_code' => 200, 'response_headers' => ['content-type' => 'application/xml']]);
                }

                return new MockResponse('<?xml version="1.0" encoding="UTF-8"?><srw:searchRetrieveResponse xmlns:srw="http://www.loc.gov/zing/srw/"><srw:records/></srw:searchRetrieveResponse>', ['http_code' => 200, 'response_headers' => ['content-type' => 'application/xml']]);
            }

            return new MockResponse('', ['http_code' => 404]);
        });
    }

    private static function png(): string
    {
        $img = imagecreatetruecolor(40, 60);
        imagefill($img, 0, 0, (int) imagecolorallocate($img, 46, 107, 83));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }
}
