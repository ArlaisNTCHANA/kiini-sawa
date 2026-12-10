<?php

namespace App\Livres\Service;

use App\Livres\Entity\BookReference;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpClient\NativeHttpClient;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Trouve le titre, l'auteur, l'éditeur, l'année et la couverture d'un livre dans des bases ouvertes et gratuites :
 * Open Library d'abord, Google Books ensuite. C'est le serveur qui demande, et il n'envoie que le numéro ISBN ou les
 * mots tapés : jamais le nom ni le compte de la personne. Les fiches trouvées par ISBN sont gardées (BookReference).
 * Une base injoignable ne bloque jamais : la personne complète alors à la main.
 */
final class BookLookup
{
    public const SOURCES = ['OPEN_LIBRARY' => 'Open Library', 'GOOGLE_BOOKS' => 'Google Books', 'BNF' => 'BnF'];
    /** Un numéro cherché sans résultat est redemandé au bout de 30 jours (les bases s'enrichissent). */
    private const MISS_TTL = '-30 days';
    /** Couvertures acceptées : seulement depuis ces adresses (jamais une adresse fournie par la personne). */
    private const COVER_HOSTS = ['covers.openlibrary.org', 'books.google.com', 'books.googleusercontent.com'];

    private ?HttpClientInterface $native = null;
    /** Une base qui ne répond pas est laissée de côté pendant ce temps (incident du 10/12/2026 : Open Library muette). */
    public const DOWN_SECONDS = 300;
    /** Vrai si la dernière recherche par ISBN n'a pas pu interroger toutes les bases (panne, base mise de côté). */
    private bool $incomplete = false;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly EntityManagerInterface $em,
        private readonly CoverStore $covers,
        private readonly LoggerInterface $logger,
        #[Autowire(service: 'limiter.book_lookup')] private readonly RateLimiterFactory $limiter,
        #[Autowire(service: 'cache.app')] private readonly \Psr\Cache\CacheItemPoolInterface $cache,
        /** Client du second essai (le client PHP de base en production ; les fausses bases pendant les tests). */
        private readonly ?HttpClientInterface $fallback = null,
    ) {
    }

    /** false si la personne a fait trop de recherches (protection des bases ouvertes). */
    public function allow(int $userId): bool
    {
        return $this->limiter->create('book_lookup|'.$userId)->consume()->isAccepted();
    }

    /**
     * Fiche d'un livre par son ISBN, ou null si aucune base ne le connaît.
     *
     * @return array{isbn: string, title: string, author: ?string, publisher: ?string, year: ?int, cover: ?string, source: ?string}|null
     */
    /**
     * Réponse déjà connue ici (fiche trouvée, ou absence récente) : byIsbn() n'interrogera aucune base, donc la
     * limite de recherches n'a pas à être comptée (10/12/2026 : un même livre vérifié puis ajouté comptait deux fois).
     */
    public function isKnown(string $raw): bool
    {
        $isbn = Isbn::normalize($raw);
        $ref = null === $isbn ? null : $this->em->find(BookReference::class, $isbn);

        return null !== $ref && ($ref->isFound() || $ref->getFetchedAt() > new \DateTimeImmutable(self::MISS_TTL));
    }

    /** La dernière recherche par ISBN a-t-elle manqué une base ? Le livre n'est alors pas « introuvable ». */
    /** Remet en service une base mise de côté (tests, ou après une panne connue réparée). */
    public function forgetDown(string $host): void
    {
        $this->cache->deleteItem('livres_source_down_'.md5($host));
    }

    public function wasIncomplete(): bool
    {
        return $this->incomplete;
    }

    public function byIsbn(string $raw): ?array
    {
        $this->incomplete = false;
        $isbn = Isbn::normalize($raw);
        if (null === $isbn) {
            return null;
        }
        $ref = $this->em->find(BookReference::class, $isbn);
        if (null !== $ref && ($ref->isFound() || $ref->getFetchedAt() > new \DateTimeImmutable(self::MISS_TTL))) {
            return $ref->isFound() ? self::export($ref) : null;
        }
        $ref ??= new BookReference($isbn);

        $data = $this->openLibraryIsbn($isbn) ?? $this->googleIsbn($isbn) ?? $this->bnfIsbn($isbn);
        if (null === $data && $this->incomplete) {
            // Une base n'a pas répondu : on ne note pas le livre « introuvable » pour 30 jours
            return null;
        }
        if (null === $data) {
            $ref->markMissing();
        } else {
            $ref->fill($data);
            if (null === $ref->getCover() && null !== $data['coverUrl']) {
                $ref->setCover($this->downloadCover($data['coverUrl']));
            }
        }
        $this->em->persist($ref);
        $this->em->flush();

        return $ref->isFound() ? self::export($ref) : null;
    }

    /**
     * Recherche par titre (et auteur) : quelques propositions à choisir. Rien n'est gardé.
     *
     * @return list<array{isbn: ?string, title: string, author: ?string, publisher: ?string, year: ?int, source: string}>
     */
    public function search(string $query, int $max = 10): array
    {
        $query = trim(mb_substr($query, 0, 120));
        if (mb_strlen($query) < 2) {
            return [];
        }
        // Open Library d'abord (09/12/2026), complété par la BnF (livres francophones) et Google Books si peu de résultats
        $results = [];
        $seen = [];
        $push = static function (array $r) use (&$results, &$seen): void {
            $key = $r['isbn'] ?? mb_strtolower(trim($r['title']).'|'.trim((string) ($r['author'] ?? '')));
            if ('' === $key || isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $results[] = $r;
        };

        $json = $this->getJson('https://openlibrary.org/search.json', ['q' => $query, 'limit' => $max, 'fields' => 'title,author_name,isbn,first_publish_year,publisher,number_of_pages_median,cover_i']);
        foreach ($json['docs'] ?? [] as $doc) {
            $title = trim((string) ($doc['title'] ?? ''));
            if ('' === $title) {
                continue;
            }
            $isbn = null;
            foreach ($doc['isbn'] ?? [] as $candidate) {
                if (null !== ($isbn = Isbn::normalize((string) $candidate))) {
                    break;
                }
            }
            $push([
                'isbn' => $isbn, 'title' => $title, 'author' => self::names($doc['author_name'] ?? []),
                'publisher' => self::publisher($doc['publisher'] ?? []),
                'year' => isset($doc['first_publish_year']) ? (int) $doc['first_publish_year'] : null, 'source' => 'OPEN_LIBRARY',
                'pages' => self::pages($doc['number_of_pages_median'] ?? null),
                'coverId' => isset($doc['cover_i']) && is_numeric($doc['cover_i']) ? (int) $doc['cover_i'] : null,
            ]);
        }
        // BnF seulement si Open Library trouve peu : elle peut prendre jusqu'à 8 secondes et renvoie aussi
        // d'anciennes éditions sans ISBN (retour au réglage du 10/12/2026 au matin)
        if (\count($results) < 4) {
            foreach ($this->bnfSearch($query, $max) as $r) {
                $push($r);
            }
        }
        if ([] === $results) {
            $json = $this->getJson('https://www.googleapis.com/books/v1/volumes', ['q' => $query, 'maxResults' => $max, 'printType' => 'books']);
            foreach ($json['items'] ?? [] as $item) {
                if (null !== ($r = self::fromGoogle($item['volumeInfo'] ?? []))) {
                    $push(['isbn' => self::googleIsbn13($item['volumeInfo'] ?? [])] + self::public($r));
                }
            }
        }

        return \array_slice($results, 0, $max);
    }

    /** @return array{title: string, author: ?string, publisher: ?string, year: ?int, source: string, coverUrl: ?string}|null */
    private function openLibraryIsbn(string $isbn): ?array
    {
        $json = $this->getJson('https://openlibrary.org/api/books', ['bibkeys' => 'ISBN:'.$isbn, 'format' => 'json', 'jscmd' => 'data']);
        $book = $json['ISBN:'.$isbn] ?? null;
        if (!\is_array($book) || '' === trim((string) ($book['title'] ?? ''))) {
            return null;
        }
        $title = trim((string) $book['title']);
        if ('' !== trim((string) ($book['subtitle'] ?? ''))) {
            $title .= ' : '.trim((string) $book['subtitle']);
        }

        return [
            'title' => $title,
            'author' => self::names(array_column($book['authors'] ?? [], 'name')),
            'publisher' => isset($book['publishers'][0]['name']) ? (string) $book['publishers'][0]['name'] : null,
            'year' => self::year($book['publish_date'] ?? null),
            'pages' => self::pages($book['number_of_pages'] ?? null),
            'source' => 'OPEN_LIBRARY',
            'coverUrl' => 'https://covers.openlibrary.org/b/isbn/'.$isbn.'-M.jpg?default=false',
        ];
    }

    /** @return array{title: string, author: ?string, publisher: ?string, year: ?int, source: string, coverUrl: ?string}|null */
    private function googleIsbn(string $isbn): ?array
    {
        $json = $this->getJson('https://www.googleapis.com/books/v1/volumes', ['q' => 'isbn:'.$isbn, 'maxResults' => 1]);

        return self::fromGoogle($json['items'][0]['volumeInfo'] ?? []);
    }

    /**
     * Catalogue général de la BnF (API SRU ouverte, gratuite, sans clé) : très fiable pour les livres francophones
     * et maisons d'édition chrétiennes absents d'Open Library (10/12/2026).
     *
     * @return array{title: string, author: ?string, publisher: ?string, year: ?int, pages: ?int, source: string, coverUrl: ?string}|null
     */
    private function bnfIsbn(string $isbn): ?array
    {
        $items = $this->bnfSru('bib.isbn all "'.$isbn.'"', 1);
        if ([] === $items) {
            return null;
        }
        $r = $items[0];

        return [
            'title' => $r['title'],
            'author' => $r['author'],
            'publisher' => $r['publisher'],
            'year' => $r['year'],
            'pages' => $r['pages'],
            'source' => 'BNF',
            'coverUrl' => 'https://covers.openlibrary.org/b/isbn/'.$isbn.'-M.jpg?default=false',
        ];
    }

    /** @return list<array{isbn: ?string, title: string, author: ?string, publisher: ?string, year: ?int, pages: ?int, source: string}> */
    private function bnfSearch(string $query, int $max): array
    {
        $safe = str_replace('"', ' ', $query);

        return $this->bnfSru('bib.anywhere all "'.$safe.'"', $max);
    }

    /** @return list<array{isbn: ?string, title: string, author: ?string, publisher: ?string, year: ?int, pages: ?int, source: string}> */
    private function bnfSru(string $cql, int $max): array
    {
        try {
            $response = $this->send('https://catalogue.bnf.fr/api/SRU', [
                'query' => [
                    'version' => '1.2',
                    'operation' => 'searchRetrieve',
                    'recordSchema' => 'dublincore',
                    'maximumRecords' => (string) $max,
                    'query' => $cql,
                ],
                'timeout' => 5,
                'max_duration' => 8,
                'headers' => ['Accept' => 'application/xml, text/xml', 'User-Agent' => 'KIINI-SAWA-livres/1.0'],
            ]);
            if (200 !== $response->getStatusCode()) {
                return [];
            }
            $body = $response->getContent(false);
        } catch (\Throwable $e) {
            $this->incomplete = true;
            $this->logger->info('Mes livres : BnF indisponible', ['error' => $e->getMessage()]);

            return [];
        }

        if ('' === trim($body) || !str_contains($body, '<')) {
            return [];
        }
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (false === $xml) {
            return [];
        }

        $xml->registerXPathNamespace('srw', 'http://www.loc.gov/zing/srw/');
        $xml->registerXPathNamespace('dc', 'http://purl.org/dc/elements/1.1/');
        $records = $xml->xpath('//srw:recordData/*') ?: [];
        $out = [];
        foreach ($records as $dc) {
            $dc->registerXPathNamespace('dc', 'http://purl.org/dc/elements/1.1/');
            $rawTitle = trim((string) (($dc->xpath('dc:title')[0] ?? '') ?: ''));
            if ('' === $rawTitle) {
                continue;
            }
            // La BnF inclut souvent « / par Nom Auteur » dans dc:title
            $title = trim((string) preg_replace('#\s*/\s*.*$#u', '', $rawTitle));
            if ('' === $title) {
                continue;
            }
            $creators = [];
            foreach ($dc->xpath('dc:creator') ?: [] as $c) {
                $name = trim((string) $c);
                // Nettoie « Saint-Exupéry, Antoine de (1900-1944). Auteur du texte » → « Antoine de Saint-Exupéry »
                $name = trim((string) preg_replace('/\s*\([^)]*\).*$/u', '', $name));
                $name = trim((string) preg_replace('/\.\s*(Auteur|Traducteur|Éditeur|Préfacier).*$/iu', '', $name));
                if (str_contains($name, ',')) {
                    [$last, $first] = array_map('trim', explode(',', $name, 2));
                    $name = trim($first.' '.$last);
                }
                if ('' !== $name) {
                    $creators[] = $name;
                }
            }
            $isbn = null;
            foreach ($dc->xpath('dc:identifier') ?: [] as $id) {
                if (preg_match('/ISBN\s*([0-9Xx\-\s]{10,17})/i', (string) $id, $m) && null !== ($norm = Isbn::normalize($m[1]))) {
                    $isbn = $norm;
                    break;
                }
            }
            $pubRaw = trim((string) (($dc->xpath('dc:publisher')[0] ?? '') ?: ''));
            $publisher = '' !== $pubRaw ? trim((string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $pubRaw)) : null;
            $year = self::year((string) (($dc->xpath('dc:date')[0] ?? '') ?: ''));
            $pages = null;
            foreach ($dc->xpath('dc:format') ?: [] as $fmt) {
                if (preg_match('/\b(\d{2,4})\s*p\b/i', (string) $fmt, $m)) {
                    $pages = self::pages($m[1]);
                    break;
                }
            }
            $out[] = [
                'isbn' => $isbn,
                'title' => $title,
                'author' => self::names($creators),
                'publisher' => $publisher ?: null,
                'year' => $year,
                'pages' => $pages,
                'source' => 'BNF',
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $info
     *
     * @return array{title: string, author: ?string, publisher: ?string, year: ?int, source: string, coverUrl: ?string}|null
     */
    private static function fromGoogle(array $info): ?array
    {
        $title = trim((string) ($info['title'] ?? ''));
        if ('' === $title) {
            return null;
        }
        if ('' !== trim((string) ($info['subtitle'] ?? ''))) {
            $title .= ' : '.trim((string) $info['subtitle']);
        }
        $cover = $info['imageLinks']['thumbnail'] ?? $info['imageLinks']['smallThumbnail'] ?? null;

        return [
            'title' => $title,
            'author' => self::names($info['authors'] ?? []),
            'publisher' => isset($info['publisher']) ? (string) $info['publisher'] : null,
            'year' => self::year($info['publishedDate'] ?? null),
            'pages' => self::pages($info['pageCount'] ?? null),
            'source' => 'GOOGLE_BOOKS',
            'coverUrl' => \is_string($cover) ? preg_replace('#^http://#', 'https://', $cover) : null,
        ];
    }

    /** @param array<string, mixed> $info */
    private static function googleIsbn13(array $info): ?string
    {
        foreach ($info['industryIdentifiers'] ?? [] as $id) {
            if (null !== ($isbn = Isbn::normalize((string) ($id['identifier'] ?? '')))) {
                return $isbn;
            }
        }

        return null;
    }

    /** @param array{title: string, author: ?string, publisher: ?string, year: ?int, source: string, coverUrl: ?string} $r */
    private static function public(array $r): array
    {
        unset($r['coverUrl']);

        return $r;
    }

    private function downloadCover(string $url): ?string
    {
        $host = parse_url($url, \PHP_URL_HOST);
        if ('https' !== parse_url($url, \PHP_URL_SCHEME) || !\in_array($host, self::COVER_HOSTS, true)) {
            return null;
        }
        try {
            $response = $this->send($url, ['timeout' => 5, 'max_redirects' => 2, 'max_duration' => 8]);
            if (200 !== $response->getStatusCode()) {
                return null;
            }
            $length = (int) ($response->getHeaders(false)['content-length'][0] ?? 0);
            if ($length > CoverStore::MAX_BYTES) {
                return null;
            }

            return $this->covers->save($response->getContent(false));
        } catch (\Throwable $e) {
            $this->logger->info('Mes livres : couverture indisponible', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @param array<string, scalar> $query
     *
     * @return array<string, mixed>
     */
    private function getJson(string $url, array $query): array
    {
        try {
            $response = $this->send($url, [
                'query' => $query, 'timeout' => 5, 'max_duration' => 8,
                'headers' => ['Accept' => 'application/json', 'User-Agent' => 'KIINI-SAWA-livres/1.0'],
            ]);
            if (200 !== $response->getStatusCode()) {
                return [];
            }
            $data = json_decode($response->getContent(false), true);

            return \is_array($data) ? $data : [];
        } catch (\Throwable $e) {
            $this->incomplete = true;
            if ($e instanceof SourceDown) {
                return [];
            }
            // Erreur et non simple information (09/12/2026) : une recherche muette donnait « aucun livre trouvé »
            $this->logger->error('Mes livres : base de livres injoignable', ['host' => parse_url($url, \PHP_URL_HOST), 'error' => $e::class.' : '.$e->getMessage()]);

            return [];
        }
    }

    /**
     * Demande à une base ouverte. Si le client HTTP du site échoue avant toute réponse (ce qui arrivait sur le serveur
     * web et pas en ligne de commande, 09/12/2026), on réessaie une fois avec le client PHP de base (flux).
     *
     * @param array<string, mixed> $options
     */
    private function send(string $url, array $options): ResponseInterface
    {
        $host = (string) parse_url($url, \PHP_URL_HOST);
        $down = $this->cache->getItem('livres_source_down_'.md5($host));
        if ($down->isHit()) {
            throw new SourceDown($host);
        }
        try {
            $response = $this->http->request('GET', $url, $options);
            $response->getStatusCode(); // force la demande ici, pour pouvoir réessayer

            return $response;
        } catch (\Throwable $e) {
            if ($e instanceof \Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface) {
                throw $e;
            }
            $this->logger->warning('Mes livres : nouvel essai avec le client PHP de base', ['host' => $host, 'error' => $e::class.' : '.$e->getMessage()]);
            try {
                $this->native ??= $this->fallback ?? new NativeHttpClient();
                $response = $this->native->request('GET', $url, $options);
                $response->getStatusCode();

                return $response;
            } catch (\Throwable $second) {
                // Deux essais sans réponse : la base est laissée de côté quelques minutes, les suivantes prennent le relais
                $this->cache->save($down->set(true)->expiresAfter(self::DOWN_SECONDS));
                throw $second;
            }
        }
    }

    /**
     * Open Library mêle les éditeurs de toutes les éditions (09/12/2026 : « ΔΙΟΠΤΡΑ » pour un livre anglais) :
     * le premier écrit en lettres latines, sinon le premier tout court.
     *
     * @param iterable<mixed> $publishers
     */
    private static function publisher(iterable $publishers): ?string
    {
        $first = null;
        foreach ($publishers as $p) {
            if ('' === ($p = trim((string) $p))) {
                continue;
            }
            $first ??= $p;
            if (preg_match('/^[\p{Latin}\p{N}\p{P}\p{S}\s]+$/u', $p)) {
                return $p;
            }
        }

        return $first;
    }

    /** @param iterable<mixed> $names */
    private static function names(iterable $names): ?string
    {
        $list = [];
        foreach ($names as $n) {
            if ('' !== ($n = trim((string) $n)) && !\in_array($n, $list, true)) {
                $list[] = $n;
            }
        }

        return [] === $list ? null : implode(', ', \array_slice($list, 0, 3));
    }

    private static function pages(mixed $n): ?int
    {
        return is_numeric($n) && (int) $n > 0 && (int) $n <= \App\Livres\Entity\Book::MAX_PAGES ? (int) $n : null;
    }

    /**
     * Vignette d'un résultat de recherche (09/12/2026) : Open Library donne un numéro de couverture ; on la copie sur notre
     * serveur (le site refuse les images venues d'ailleurs) et on retient le nom du fichier 30 jours.
     */
    /** Langues d'édition les plus courantes, pour distinguer les couvertures proposées (codes Open Library). */
    private const LANGUAGES = ['eng' => 'anglais', 'fre' => 'français', 'por' => 'portugais', 'spa' => 'espagnol', 'ger' => 'allemand', 'ita' => 'italien', 'dut' => 'néerlandais', 'gre' => 'grec', 'ara' => 'arabe', 'rus' => 'russe', 'pol' => 'polonais'];

    /**
     * Couvertures possibles d'un livre déjà dans la bibliothèque (10/12/2026) : celles de toutes les éditions des
     * œuvres qu'Open Library trouve pour ce livre (la recherche simple n'en donne qu'une par œuvre, souvent une
     * traduction). Chaque choix porte l'éditeur, l'année et la langue, pour reconnaître la bonne édition.
     *
     * @return list<array{coverId: int, label: string}>
     */
    public function coverChoices(?string $isbn, string $title, ?string $author, int $max = 12): array
    {
        $choices = [];
        $works = [];
        foreach (array_filter([$isbn, trim($title.' '.($author ?? ''))]) as $query) {
            $json = $this->getJson('https://openlibrary.org/search.json', ['q' => mb_substr($query, 0, 120), 'limit' => 3, 'fields' => 'key,cover_i,first_publish_year']);
            foreach ($json['docs'] ?? [] as $doc) {
                $key = (string) ($doc['key'] ?? '');
                if (preg_match('#^/works/OL\d+W$#', $key) && !\in_array($key, $works, true)) {
                    $works[] = $key;
                }
                if (isset($doc['cover_i']) && is_numeric($doc['cover_i']) && (int) $doc['cover_i'] > 0) {
                    $choices[(int) $doc['cover_i']] ??= trim((string) ($doc['first_publish_year'] ?? ''));
                }
            }
            if (\count($works) >= 2) {
                break;
            }
        }
        foreach (\array_slice($works, 0, 2) as $work) {
            $json = $this->getJson('https://openlibrary.org'.$work.'/editions.json', ['limit' => 50]);
            foreach ($json['entries'] ?? [] as $edition) {
                $label = implode(' · ', array_filter([
                    \is_array($edition['publishers'] ?? null) ? mb_substr((string) ($edition['publishers'][0] ?? ''), 0, 30) : null,
                    preg_match('/\b(1[5-9]\d\d|20\d\d)\b/', (string) ($edition['publish_date'] ?? ''), $m) ? $m[1] : null,
                    self::LANGUAGES[substr((string) ($edition['languages'][0]['key'] ?? ''), \strlen('/languages/'))] ?? null,
                ]));
                foreach ((array) ($edition['covers'] ?? []) as $cover) {
                    if (is_numeric($cover) && (int) $cover > 0) {
                        // L'étiquette de l'édition remplace celle, plus pauvre, de la recherche
                        $choices[(int) $cover] = '' !== $label ? $label : ($choices[(int) $cover] ?? '');
                    }
                }
            }
        }
        $list = [];
        foreach (\array_slice($choices, 0, $max, true) as $coverId => $label) {
            $list[] = ['coverId' => $coverId, 'label' => $label];
        }

        return $list;
    }

    public function searchCover(int $coverId, bool $large = false): ?string
    {
        if ($coverId <= 0) {
            return null;
        }
        // Petite vignette pour la liste des résultats ; taille moyenne pour la couverture gardée (10/12/2026)
        $size = $large ? 'M' : 'S';
        $item = $this->cache->getItem('livres_cover_'.$coverId.($large ? '_m' : ''));
        if ($item->isHit()) {
            return $item->get() ?: null;
        }
        $name = $this->downloadCover('https://covers.openlibrary.org/b/id/'.$coverId.'-'.$size.'.jpg?default=false');
        $item->set($name ?? '')->expiresAfter(null !== $name ? 2592000 : 86400);
        $this->cache->save($item);

        return $name;
    }

    /**
     * Présentation de l'éditeur (10/12/2026), d'après Open Library : celle de l'édition (par l'ISBN), sinon celle de
     * l'œuvre ; sans ISBN, l'œuvre trouvée par le titre et l'auteur. Google Books n'est pas utilisé : il refuse les
     * demandes sans clé venant du serveur. Gardée 30 jours en cache (ou 1 jour si rien n'est trouvé).
     */
    public function description(?string $isbn, string $title, ?string $author): ?string
    {
        $isbn = null !== $isbn ? Isbn::normalize($isbn) : null;
        $item = $this->cache->getItem('livres_desc_'.md5($isbn ?? mb_strtolower($title.'|'.$author)));
        if ($item->isHit()) {
            return $item->get() ?: null;
        }
        $text = null;
        $work = null;
        if (null !== $isbn) {
            $edition = $this->getJson('https://openlibrary.org/isbn/'.$isbn.'.json', []);
            $text = self::olText($edition['description'] ?? null);
            $work = $edition['works'][0]['key'] ?? null;
        }
        if (null === $text && null === $work && '' !== trim($title)) {
            $json = $this->getJson('https://openlibrary.org/search.json', ['q' => mb_substr(trim($title.' '.($author ?? '')), 0, 120), 'limit' => 1, 'fields' => 'key']);
            $work = $json['docs'][0]['key'] ?? null;
        }
        if (null === $text && \is_string($work) && preg_match('#^/works/OL\d+W$#', $work)) {
            $text = self::olText(($this->getJson('https://openlibrary.org'.$work.'.json', []))['description'] ?? null);
        }
        $item->set($text ?? '')->expiresAfter(null !== $text ? 2592000 : 86400);
        $this->cache->save($item);

        return $text;
    }

    /** Texte d'Open Library (chaîne ou {type, value}), sans les liens au format Markdown ni les notes de fin. */
    public static function olText(mixed $value): ?string
    {
        $text = \is_array($value) ? ($value['value'] ?? null) : $value;
        if (!\is_string($text)) {
            return null;
        }
        $text = preg_split('/\n\s*-{3,}\s*\n/', str_replace("\r", '', $text))[0];      // « ---- » puis « Also contained in… »
        $text = preg_replace('/\(\[source\]\[\d+\]\)|\[(?:source|\d+)\]:\s*\S+/i', '', $text); // ([source][1]) et [1]: https://…
        $text = preg_replace('/\[([^\]]+)\]\[\d+\]/', '$1', (string) $text);                       // [texte][1] → texte
        $text = preg_replace('/\[([^\]]+)\]\((?:https?:)?[^)]*\)/', '$1', (string) $text);          // [texte](lien) → texte
        $text = trim(preg_replace("/[ \t]+\n/", "\n", preg_replace("/\n{3,}/", "\n\n", (string) $text)));

        return mb_strlen($text) >= 40 ? mb_substr($text, 0, 6000) : null;
    }

    /**
     * Compléter un livre (10/12/2026) : ce que les bases ouvertes savent, pour les cases vides seulement.
     * Sans ISBN, on ne retient un résultat de recherche que si son titre est bien celui du livre.
     *
     * @return array{author?: string, publisher?: string, year?: int, pageCount?: int, isbn?: string, cover?: string, description?: string}
     */
    public function complete(\App\Livres\Entity\Book $book): array
    {
        $card = null !== $book->getIsbn() ? $this->byIsbn($book->getIsbn()) : null;
        if (null === $card) {
            foreach ($this->search(trim($book->getTitle().' '.($book->getAuthor() ?? '')), 3) as $r) {
                if (self::sameTitle($r['title'], $book->getTitle())) {
                    $card = (null !== $r['isbn'] ? $this->byIsbn($r['isbn']) : null) ?? $r;
                    if (null === ($card['cover'] ?? null) && null !== ($r['coverId'] ?? null)) {
                        $card['cover'] = $this->searchCover((int) $r['coverId'], true);
                    }
                    break;
                }
            }
        }
        $found = [];
        $isbn = $book->getIsbn() ?? ($card['isbn'] ?? null);
        foreach (['author' => 'getAuthor', 'publisher' => 'getPublisher', 'year' => 'getYear', 'pages' => 'getPageCount', 'cover' => 'getCover'] as $key => $getter) {
            if (null === $book->{$getter}() && null !== ($card[$key] ?? null)) {
                $found['pages' === $key ? 'pageCount' : $key] = $card[$key];
            }
        }
        if (null === $book->getIsbn() && null !== $isbn) {
            $found['isbn'] = $isbn;
        }
        if (null === $book->getDescription() && null !== ($text = $this->description($isbn, $book->getTitle(), $book->getAuthor() ?? ($card['author'] ?? null)))) {
            $found['description'] = $text;
        }

        return $found;
    }

    /** Même titre, à la casse, aux accents et au sous-titre près. */
    private static function sameTitle(string $a, string $b): bool
    {
        $fold = static fn (string $t): string => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', explode(' : ', $t)[0]))));

        return '' !== $fold($a) && $fold($a) === $fold($b);
    }

    private static function year(mixed $date): ?int
    {
        return preg_match('/\b(1[5-9]\d\d|20\d\d)\b/', (string) $date, $m) ? (int) $m[1] : null;
    }

    /** @return array{isbn: string, title: string, author: ?string, publisher: ?string, year: ?int, cover: ?string, source: ?string} */
    private static function export(BookReference $ref): array
    {
        return [
            'isbn' => $ref->getIsbn(), 'title' => (string) $ref->getTitle(), 'author' => $ref->getAuthor(),
            'publisher' => $ref->getPublisher(), 'year' => $ref->getYear(), 'cover' => $ref->getCover(), 'source' => $ref->getSource(),
            'pages' => $ref->getPageCount(),
        ];
    }
}
