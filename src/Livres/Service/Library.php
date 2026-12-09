<?php

namespace App\Livres\Service;

use App\Compte\Entity\User;
use App\Livres\Entity\Book;
use App\Livres\Entity\BookAction;
use App\Livres\Entity\BookNote;
use App\Livres\Entity\BookReference;
use App\Livres\Entity\BookTag;
use App\PlanDeVie\Service\PlanCatalog;
use App\Planner\Entity\PlannerTask;
use App\Rituels\Entity\Habit;
use App\Rituels\Enum\HabitFrequency;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « Mes livres » : les règles communes au site et à l'application (ajout, notes, citations, étiquettes, actions).
 * Une saisie refusée lève \InvalidArgumentException avec un message à montrer tel quel.
 */
final class Library
{
    public const MAX_TAGS_PER_BOOK = 8;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PlanGoals $goals,
        private readonly ?ReadingNews $news = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data title, author, isbn, publisher, year, summary, status, rating, pageCount
     */
    public function create(User $user, array $data): Book
    {
        $book = (new Book())->setUser($user);
        $this->apply($book, $data + ['status' => 'TO_READ']);
        if ('' === $book->getTitle()) {
            throw new \InvalidArgumentException('Indiquez au moins le titre du livre.');
        }
        $this->em->persist($book);

        return $book;
    }

    /**
     * Mise à jour partielle : seuls les champs présents changent.
     *
     * @param array<string, mixed> $data
     */
    public function apply(Book $book, array $data): void
    {
        if (\array_key_exists('title', $data)) {
            $title = self::text($data['title']);
            if ('' === $title && '' !== $book->getTitle()) {
                throw new \InvalidArgumentException('Le titre ne peut pas être vide.');
            }
            $book->setTitle($title);
        }
        if (\array_key_exists('author', $data)) {
            $book->setAuthor(self::str($data['author']));
        }
        if (\array_key_exists('isbn', $data)) {
            $raw = self::str($data['isbn']);
            $isbn = Isbn::normalize($raw);
            if (null !== $raw && null === $isbn) {
                throw new \InvalidArgumentException('Ce numéro ISBN n\'est pas valide. Vérifiez les chiffres, ou laissez la case vide.');
            }
            $book->setIsbn($isbn);
            // La couverture vient seulement de la fiche publique de ce numéro (jamais d'un nom de fichier envoyé)
            $ref = null !== $isbn ? $this->em->find(BookReference::class, $isbn) : null;
            if (null !== $ref?->getCover()) {
                $book->setCover($ref->getCover());
            }
            if (null !== $ref?->getPageCount() && null === $book->getPageCount()) {
                $book->setPageCount($ref->getPageCount());
            }
        }
        if (\array_key_exists('publisher', $data)) {
            $book->setPublisher(self::str($data['publisher']));
        }
        if (\array_key_exists('year', $data)) {
            $book->setYear(self::int($data['year']));
        }
        if (\array_key_exists('summary', $data)) {
            $book->setSummary(self::str($data['summary']));
        }
        if (\array_key_exists('description', $data)) {
            $book->setDescription(self::str($data['description']));
        }
        if (\array_key_exists('pageCount', $data)) {
            $pages = self::int($data['pageCount']);
            if (null !== $pages && ($pages < 1 || $pages > Book::MAX_PAGES)) {
                throw new \InvalidArgumentException('Indiquez un nombre de pages entre 1 et '.Book::MAX_PAGES.'.');
            }
            $book->setPageCount($pages);
        }
        if (\array_key_exists('currentPage', $data)) {
            $this->setProgress($book, self::int($data['currentPage']));
        }
        if (\array_key_exists('status', $data) && \is_string($data['status'])) {
            $before = $book->getStatus();
            $book->setStatus($data['status']);
            $this->statusChanged($book, $before);
        }
        if (\array_key_exists('lentTo', $data)) {
            $book->setLentTo(self::str($data['lentTo']));
        }
        if (\array_key_exists('rating', $data)) {
            $book->setRating(self::int($data['rating']));
        }
        foreach (['learned' => 'setLearned', 'willDo' => 'setWillDo', 'passOn' => 'setPassOn'] as $key => $setter) {
            if (\array_key_exists($key, $data)) {
                $book->{$setter}(self::str($data[$key]));
            }
        }
        if (\array_key_exists('tags', $data)) {
            $this->setTags($book, \is_array($data['tags']) ? $data['tags'] : self::splitTags(self::text($data['tags'])));
        }
    }

    /**
     * « J'en suis à la page… » (09/12/2026). Noter une page, c'est être en train de lire : un livre « à lire » ou « mis de
     * côté » passe « en cours ».
     */
    public function setProgress(Book $book, ?int $page): void
    {
        if (null !== $page && ($page < 0 || $page > ($book->getPageCount() ?? Book::MAX_PAGES))) {
            throw new \InvalidArgumentException(null !== $book->getPageCount()
                ? 'Ce livre a '.$book->getPageCount().' pages : indiquez une page entre 0 et '.$book->getPageCount().'.'
                : 'Indiquez un numéro de page.');
        }
        $book->setCurrentPage($page);
        if (null !== $page && $page > 0 && \in_array($book->getStatus(), ['TO_READ', 'PAUSED'], true)) {
            $before = $book->getStatus();
            $book->setStatus('READING');
            $this->statusChanged($book, $before);
        }
        $book->touch();
    }

    /**
     * Rituel « Lire chaque jour » (09/12/2026) : un rituel quotidien relié au livre, à ancrer ensuite depuis la page Rituels.
     */
    public function createReadingHabit(Book $book, int $minutes): \App\Rituels\Entity\Habit
    {
        if (null !== $book->getReadingHabit()) {
            return $book->getReadingHabit();
        }
        $minutes = \in_array($minutes, [10, 15, 20, 30, 45, 60], true) ? $minutes : 20;
        $title = mb_substr('Lire « '.$book->getTitle().' » ('.$minutes.' min)', 0, 255);
        $habit = (new Habit())->setUser($book->getUser())->setTitle($title)->setFrequency(HabitFrequency::DAILY);
        $this->em->persist($habit);
        $book->setReadingHabit($habit);
        $book->touch();

        return $habit;
    }

    /** Commencer ou finir un livre : prévenir ceux à qui la personne l'a confié (conjoint, Partenaire de Redevabilité). */
    private function statusChanged(Book $book, string $before): void
    {
        if ($before !== $book->getStatus() && null !== $this->news) {
            $this->news->statusChanged($book, $before);
        }
    }

    /**
     * Remplace les étiquettes d'un livre ; les nouvelles sont créées pour la personne.
     *
     * @param list<mixed> $names
     */
    public function setTags(Book $book, array $names): void
    {
        $user = $book->getUser();
        $existing = [];
        foreach ($this->tags($user) as $tag) {
            $existing[mb_strtolower($tag->getName())] = $tag;
        }
        $tags = [];
        foreach ($names as $name) {
            $name = BookTag::normalize(self::text($name));
            if ('' === $name) {
                continue;
            }
            $key = mb_strtolower($name);
            if (!isset($existing[$key])) {
                $existing[$key] = (new BookTag())->setUser($user)->setName($name);
                $this->em->persist($existing[$key]);
            }
            $tags[$key] = $existing[$key];
        }
        if (\count($tags) > self::MAX_TAGS_PER_BOOK) {
            throw new \InvalidArgumentException('Huit étiquettes au plus par livre.');
        }
        $book->replaceTags(array_values($tags));
    }

    /**
     * Renommer une étagère (09/12/2026). Si le nouveau nom est celui d'une autre étagère, les deux sont fusionnées :
     * ses livres passent dans l'autre, puis elle disparaît. Renvoie l'étagère qui reste.
     */
    public function renameTag(BookTag $tag, string $name): BookTag
    {
        $name = BookTag::normalize($name);
        if ('' === $name) {
            throw new \InvalidArgumentException('Donnez un nom à l\'étagère.');
        }
        foreach ($this->tags($tag->getUser()) as $other) {
            if ($other !== $tag && mb_strtolower($other->getName()) === mb_strtolower($name)) {
                foreach ($this->booksWith($tag) as $book) {
                    $book->getTags()->removeElement($tag);
                    if (!$book->getTags()->contains($other)) {
                        $book->getTags()->add($other);
                    }
                }
                $this->em->remove($tag);

                return $other;
            }
        }
        $tag->setName($name);

        return $tag;
    }

    /** Supprimer une étagère : les livres restent dans la bibliothèque, ils quittent seulement cette étagère. */
    public function deleteTag(BookTag $tag): void
    {
        foreach ($this->booksWith($tag) as $book) {
            $book->getTags()->removeElement($tag);
        }
        $this->em->remove($tag);
    }

    /** @return list<Book> */
    private function booksWith(BookTag $tag): array
    {
        return $this->em->getRepository(Book::class)->createQueryBuilder('b')
            ->where(':tag MEMBER OF b.tags')->setParameter('tag', $tag)->getQuery()->getResult();
    }

    /** @return list<BookTag> */
    public function tags(User $user): array
    {
        return $this->em->getRepository(BookTag::class)->findBy(['user' => $user], ['name' => 'ASC']);
    }

    /** @return list<string> */
    public static function splitTags(string $raw): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn (string $t) => '' !== $t));
    }

    /**
     * Note (kind NOTE) ou citation (kind QUOTE).
     *
     * @param array<string, mixed> $data kind, content, page, comment, bibleRef
     */
    public function addNote(Book $book, array $data): BookNote
    {
        $kind = 'QUOTE' === ($data['kind'] ?? null) ? 'QUOTE' : 'NOTE';
        $content = self::text($data['content'] ?? '');
        if ('' === $content) {
            throw new \InvalidArgumentException('QUOTE' === $kind ? 'Écrivez le passage que vous voulez garder.' : 'Écrivez votre note.');
        }
        if ('QUOTE' === $kind && mb_strlen($content) > BookNote::QUOTE_MAX) {
            throw new \InvalidArgumentException('Une citation, c\'est un passage court (un paragraphe, '.BookNote::QUOTE_MAX.' caractères au plus). Gardez l\'essentiel.');
        }
        $note = (new BookNote())->setBook($book)->setKind($kind)->setContent($content)
            ->setPage(self::str($data['page'] ?? null))->setComment(self::str($data['comment'] ?? null))
            ->setBibleRef(self::str($data['bibleRef'] ?? null));
        $book->getNotes()->add($note);
        $book->touch();
        if ('NOTE' === $kind && 'TO_READ' === $book->getStatus()) {
            $book->setStatus('READING'); // prendre des notes, c'est être en train de lire
            $this->statusChanged($book, 'TO_READ');
        }
        $this->advanceTo($book, $note->getPage());
        $this->em->persist($note);

        return $note;
    }

    /**
     * Corriger une note ou une citation (09/12/2026) : texte, page, verset, commentaire. Le genre (note ou citation) ne
     * change pas ; les actions tirées de la note lui restent reliées.
     *
     * @param array<string, mixed> $data content, page, comment, bibleRef (seuls les champs présents changent)
     */
    public function updateNote(BookNote $note, array $data): void
    {
        if (\array_key_exists('content', $data)) {
            $content = self::text($data['content']);
            if ('' === $content) {
                throw new \InvalidArgumentException($note->isQuote() ? 'Le passage ne peut pas être vide.' : 'La note ne peut pas être vide.');
            }
            if ($note->isQuote() && mb_strlen($content) > BookNote::QUOTE_MAX) {
                throw new \InvalidArgumentException('Une citation, c\'est un passage court (un paragraphe, '.BookNote::QUOTE_MAX.' caractères au plus). Gardez l\'essentiel.');
            }
            $note->setContent($content);
        }
        if (\array_key_exists('page', $data)) {
            $note->setPage(self::str($data['page']));
        }
        if (\array_key_exists('comment', $data)) {
            $note->setComment(self::str($data['comment']));
        }
        if (\array_key_exists('bibleRef', $data)) {
            $note->setBibleRef(self::str($data['bibleRef']));
        }
        if (null !== ($book = $note->getBook())) {
            $book->touch();
            $this->advanceTo($book, $note->getPage());
        }
    }

    /**
     * Une note prise plus loin dans le livre fait avancer la page en cours (09/12/2026) : « p. 68 » quand on en était à
     * la page 42. Jamais en arrière, jamais au-delà du livre, jamais pour un livre déjà lu.
     */
    private function advanceTo(Book $book, ?string $page): void
    {
        if (null === $page || !preg_match('/^\s*(?:p\.?\s*)?(\d{1,5})/iu', $page, $m) || 'READ' === $book->getStatus()) {
            return;
        }
        $n = (int) $m[1];
        if ($n > ($book->getCurrentPage() ?? 0) && $n <= ($book->getPageCount() ?? Book::MAX_PAGES)) {
            $this->setProgress($book, $n);
        }
    }

    /**
     * Le même livre déjà dans la bibliothèque (09/12/2026) : même ISBN, ou même titre et même auteur (sans tenir compte
     * des majuscules).
     *
     * @param array<string, mixed> $data title, author, isbn
     */
    public function duplicateOf(User $user, array $data): ?Book
    {
        $isbn = Isbn::normalize(self::str($data['isbn'] ?? null));
        $title = mb_strtolower(self::text($data['title'] ?? ''));
        $author = mb_strtolower(self::text($data['author'] ?? ''));
        foreach ($this->em->getRepository(Book::class)->findBy(['user' => $user]) as $book) {
            if (null !== $isbn && $isbn === $book->getIsbn()) {
                return $book;
            }
            if ('' !== $title && $title === mb_strtolower($book->getTitle()) && $author === mb_strtolower((string) $book->getAuthor())) {
                return $book;
            }
        }

        return null;
    }

    /**
     * Action tirée d'une lecture, reliée à un plan. form : A_FAIRE (par défaut), RITUEL (fréquence) ou AGENDA (date).
     *
     * @param array<string, mixed> $data title, plan, goal, form, frequency, date, sourceId
     */
    public function addAction(Book $book, array $data): BookAction
    {
        $user = $book->getUser();
        $title = self::text($data['title'] ?? '');
        $plan = self::text($data['plan'] ?? '');
        if ('' === $title) {
            throw new \InvalidArgumentException('Écrivez l\'action en une phrase.');
        }
        if (!isset(PlanCatalog::PLANS[$plan])) {
            throw new \InvalidArgumentException('Choisissez le plan que cette action nourrit.');
        }
        $action = (new BookAction())->setBook($book)->setTitle($title)->setPlan($plan);

        $goal = $this->goals->resolve($user, $plan, self::str($data['goal'] ?? null));
        $action->setGoal($goal['value'] ?? null, $goal['label'] ?? null);

        if (null !== ($sourceId = $data['sourceId'] ?? null) && is_numeric($sourceId)) {
            foreach ($book->getNotes() as $note) {
                if ($note->getId() === (int) $sourceId) {
                    $action->setSource($note);
                }
            }
        }

        $form = self::text($data['form'] ?? 'A_FAIRE');
        if ('RITUEL' === $form) {
            $frequency = HabitFrequency::tryFrom(self::text($data['frequency'] ?? 'DAILY')) ?? HabitFrequency::DAILY;
            $habit = (new Habit())->setUser($user)->setTitle($title)->setFrequency($frequency);
            // L'ancrage du rituel reste à écrire par la personne (page Rituels) : on n'y met rien d'office
            $this->linkHabit($habit, $goal['entity'] ?? null);
            $this->em->persist($habit);
            $action->setHabit($habit);
        } elseif ('AGENDA' === $form) {
            $raw = self::text($data['date'] ?? '');
            $date = \DateTime::createFromFormat('!Y-m-d', $raw);
            // « 2026-13-45 » n'est pas une date (PHP en ferait le 14/02/2027)
            if (false === $date || $date->format('Y-m-d') !== $raw) {
                throw new \InvalidArgumentException('Choisissez la date à laquelle vous ferez cette action.');
            }
            $task = (new PlannerTask())->setUser($user)->setTitle($title)->setDate($date)->setIsAllDay(true)
                ->setDescription(self::inspiredBy($action));
            if (($goal['entity'] ?? null) instanceof \App\PlanDeCroissance\Entity\GrowthGoal) {
                $task->setGrowthGoal($goal['entity']);
            }
            $this->em->persist($task);
            $action->setPlannerTask($task);
        }
        $book->getActions()->add($action);
        $book->touch();
        $this->em->persist($action);

        return $action;
    }

    /** « Inspiré par : Titre, p. 42 » (encadré de la page du plan et description de la tâche de l'Agenda). */
    public static function inspiredBy(BookAction $action): string
    {
        $page = $action->getSource()?->getPage();

        return 'Inspiré par : '.$action->getBook()?->getTitle().(null !== $page ? ', p. '.$page : '');
    }

    private function linkHabit(Habit $habit, ?object $goal): void
    {
        match (true) {
            $goal instanceof \App\PlanDeVie\Entity\LifeGoal => $habit->setLifeGoal($goal),
            $goal instanceof \App\PlanDeCroissance\Entity\GrowthGoal => $habit->setGrowthGoal($goal),
            $goal instanceof \App\PlanDeDeveloppement\Entity\SkillGoal => $habit->setSkillGoal($goal),
            $goal instanceof \App\PlanDHygiene\Entity\HygieneDomain => $habit->setHygieneDomain($goal),
            $goal instanceof \App\PlanDeTransmission\Entity\LegacyGoal => $habit->setLegacyGoal($goal),
            // Le Plan d'Intendance n'a pas (encore) de lien direct avec les Rituels : l'action garde le lien
            default => null,
        };
    }

    /**
     * Texte saisi : une liste ou un objet envoyé à la place (API) compte comme vide, au lieu de « Array »
     * (test d'intrusion du 08/12/2026).
     */
    private static function text(mixed $value): string
    {
        return \is_scalar($value) ? trim((string) $value) : '';
    }

    /** Nombre entier raisonnable, ou null (1e30 n'est pas un entier PHP). */
    private static function int(mixed $value): ?int
    {
        return is_numeric($value) && abs((float) $value) < 1e9 ? (int) $value : null;
    }

    private static function str(mixed $value): ?string
    {
        if (null === $value || \is_array($value)) {
            return null;
        }
        $value = trim((string) $value);

        return '' === $value ? null : $value;
    }
}
