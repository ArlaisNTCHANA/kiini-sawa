<?php

namespace App\Livres\Entity;

use App\Compte\Entity\User;
use App\Livres\Repository\BookRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un livre de la bibliothèque personnelle (« Mes livres », décision du fondateur du 08/12/2026).
 * Privé : jamais montré à un autre membre, sauf choix de la personne (09/12/2026) : son conjoint (« Nous lisons ») ou un
 * Partenaire de Redevabilité à qui elle confie ce livre (titre, auteur, avancement ; les notes et citations seulement si elle le choisit, livre par livre). Le résumé (quatrième de couverture) est un aide-mémoire personnel.
 */
#[ORM\Entity(repositoryClass: BookRepository::class)]
#[ORM\Table(name: 'book')]
#[ORM\Index(columns: ['user_id', 'status'], name: 'idx_book_user_status')]
class Book
{
    /** Statut => libellé affiché. */
    public const STATUSES = [
        'TO_READ' => 'À lire',
        'READING' => 'En cours',
        'READ' => 'Lu',
        'PAUSED' => 'Mis de côté',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(length: 255)]
    private string $title = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $author = null;

    #[ORM\Column(length: 13, nullable: true)]
    private ?string $isbn = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $publisher = null;

    #[ORM\Column(name: 'pub_year', type: Types::SMALLINT, nullable: true)]
    private ?int $year = null;

    /** Vignette de couverture copiée sur le serveur (nom de fichier dans var/couvertures), ou null. */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $cover = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $summary = null;

    /** Présentation de l'éditeur (10/12/2026), trouvée dans une base ouverte ou collée par la personne ; distincte de son résumé. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(length: 12)]
    private string $status = 'TO_READ';

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $rating = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /** Suivi de lecture (09/12/2026) : nombre de pages du livre et page où la personne en est. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $pageCount = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $currentPage = null;

    /** Dernière fois que la page a été notée (alerte « le livre n'avance pas » d'un Partenaire de Redevabilité). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $progressAt = null;

    /** Rituel « Lire chaque jour » créé depuis ce livre (le rituel reste si le livre est retiré). */
    #[ORM\ManyToOne(targetEntity: \App\Rituels\Entity\Habit::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?\App\Rituels\Entity\Habit $readingHabit = null;

    /** « Nous lisons » (09/12/2026) : le conjoint voit ce livre et l'avancement dans l'espace couple. */
    #[ORM\Column(options: ['default' => false])]
    private bool $sharedWithCouple = false;

    /** « Prêté à… » (lot 3, 09/12/2026) : à qui le livre papier est prêté, et depuis quand. Vu aussi du conjoint quand la
     * bibliothèque lui est montrée (« Notre bibliothèque », lot C). */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $lentTo = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lentAt = null;

    /** « À lire ensemble » (lot C, 10/12/2026) : marqué par l'un ou l'autre conjoint dans « Notre bibliothèque ». */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $togetherAt = null;

    /** « Prochain à lire » (09/12/2026) : épinglé en tête de « À lire » (3 au plus), dans l'ordre où on l'a épinglé. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $nextUpAt = null;

    /** Notes et citations visibles par le conjoint (livre partagé en couple), seulement si la personne le choisit (09/12/2026). */
    #[ORM\Column(options: ['default' => false])]
    private bool $notesForCouple = false;

    /** Notes et citations visibles par le Partenaire de Redevabilité qui suit ce livre, seulement si la personne le choisit. */
    #[ORM\Column(options: ['default' => false])]
    private bool $notesForPartner = false;

    /** Fiche de fin de lecture : « Qu'est-ce que ce livre m'a appris ? » */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $learned = null;

    /** « Qu'est-ce que je vais faire ? » */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $willDo = null;

    /** « À qui vais-je le transmettre ? » */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $passOn = null;

    /** @var Collection<int, BookTag> */
    #[ORM\ManyToMany(targetEntity: BookTag::class)]
    #[ORM\JoinTable(name: 'book_tag_link')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    private Collection $tags;

    /** @var Collection<int, BookNote> */
    #[ORM\OneToMany(mappedBy: 'book', targetEntity: BookNote::class, cascade: ['remove'])]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $notes;

    /** @var Collection<int, BookAction> */
    #[ORM\OneToMany(mappedBy: 'book', targetEntity: BookAction::class, cascade: ['remove'])]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $actions;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->tags = new ArrayCollection();
        $this->notes = new ArrayCollection();
        $this->actions = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = mb_substr(trim($title), 0, 255);

        return $this->touch();
    }

    public function getAuthor(): ?string
    {
        return $this->author;
    }

    public function setAuthor(?string $author): static
    {
        $this->author = self::clean($author, 255);

        return $this->touch();
    }

    public function getIsbn(): ?string
    {
        return $this->isbn;
    }

    public function setIsbn(?string $isbn): static
    {
        $this->isbn = $isbn ?: null;

        return $this->touch();
    }

    public function getPublisher(): ?string
    {
        return $this->publisher;
    }

    public function setPublisher(?string $publisher): static
    {
        $this->publisher = self::clean($publisher, 255);

        return $this->touch();
    }

    public function getYear(): ?int
    {
        return $this->year;
    }

    public function setYear(?int $year): static
    {
        $this->year = null !== $year && $year > 0 && $year < 3000 ? $year : null;

        return $this->touch();
    }

    public function getCover(): ?string
    {
        return $this->cover;
    }

    public function setCover(?string $cover): static
    {
        $this->cover = $cover;

        return $this->touch();
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = self::clean($description, 6000);

        return $this->touch();
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(?string $summary): static
    {
        $this->summary = self::clean($summary, 4000);

        return $this->touch();
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getStatusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Change le statut et tient les dates de lecture à jour (début, fin). */
    public function setStatus(string $status): static
    {
        if (!isset(self::STATUSES[$status])) {
            return $this;
        }
        $this->status = $status;
        if ('TO_READ' !== $status) {
            $this->nextUpAt = null; // commencé, lu ou mis de côté : il n'est plus « prochain »
        }
        $now = new \DateTimeImmutable();
        if ('READING' === $status && null === $this->startedAt) {
            $this->startedAt = $now;
        }
        if ('READ' === $status) {
            $this->startedAt ??= $now;
            $this->finishedAt ??= $now;
            if (null !== $this->pageCount) {
                $this->currentPage = $this->pageCount;
            }
        } else {
            $this->finishedAt = null;
        }

        return $this->touch();
    }

    public const MAX_PAGES = 20000;

    public function getPageCount(): ?int
    {
        return $this->pageCount;
    }

    public function setPageCount(?int $pages): static
    {
        $this->pageCount = null !== $pages && $pages > 0 ? min($pages, self::MAX_PAGES) : null;
        if (null !== $this->pageCount && null !== $this->currentPage && $this->currentPage > $this->pageCount) {
            $this->currentPage = $this->pageCount;
        }

        return $this;
    }

    public function getCurrentPage(): ?int
    {
        return $this->currentPage;
    }

    public function setCurrentPage(?int $page): static
    {
        $page = null !== $page ? max(0, min($page, $this->pageCount ?? self::MAX_PAGES)) : null;
        if ($page !== $this->currentPage) {
            $this->currentPage = $page;
            $this->progressAt = new \DateTimeImmutable();
        }

        return $this;
    }

    public function getProgressAt(): ?\DateTimeImmutable
    {
        return $this->progressAt;
    }

    /** Part lue, en pour cent (null si on ne connaît pas le nombre de pages ou la page). Un livre lu est à 100 %. */
    public function getProgressPercent(): ?int
    {
        if ('READ' === $this->status) {
            return 100;
        }
        if (null === $this->pageCount || null === $this->currentPage) {
            return null;
        }

        return (int) min(100, floor(100 * $this->currentPage / $this->pageCount));
    }

    public function getReadingHabit(): ?\App\Rituels\Entity\Habit
    {
        return $this->readingHabit;
    }

    public function setReadingHabit(?\App\Rituels\Entity\Habit $habit): static
    {
        $this->readingHabit = $habit;

        return $this;
    }

    public function getLentTo(): ?string
    {
        return $this->lentTo;
    }

    public function getLentAt(): ?\DateTimeImmutable
    {
        return $this->lentAt;
    }

    /** Prêter (la date est celle du jour où le nom change) ou noter qu'il est rendu (vide). */
    public function setLentTo(?string $name): static
    {
        $name = self::clean($name, 120);
        if ($name !== $this->lentTo) {
            $this->lentAt = null !== $name ? new \DateTimeImmutable() : null;
        }
        $this->lentTo = $name;

        return $this;
    }

    public const MAX_NEXT_UP = 3;

    public function isNextUp(): bool
    {
        return null !== $this->nextUpAt;
    }

    public function getNextUpAt(): ?\DateTimeImmutable
    {
        return $this->nextUpAt;
    }

    public function setNextUp(bool $next): static
    {
        $this->nextUpAt = $next && 'TO_READ' === $this->status ? ($this->nextUpAt ?? new \DateTimeImmutable()) : null;

        return $this;
    }

    public function getTogetherAt(): ?\DateTimeImmutable
    {
        return $this->togetherAt;
    }

    public function isTogether(): bool
    {
        return null !== $this->togetherAt;
    }

    public function setTogether(bool $together): static
    {
        $this->togetherAt = $together ? ($this->togetherAt ?? new \DateTimeImmutable()) : null;

        return $this;
    }

    public function isNotesForCouple(): bool
    {
        return $this->sharedWithCouple && $this->notesForCouple;
    }

    public function setNotesForCouple(bool $show): static
    {
        $this->notesForCouple = $show && $this->sharedWithCouple;

        return $this;
    }

    public function isNotesForPartner(): bool
    {
        return $this->notesForPartner;
    }

    public function setNotesForPartner(bool $show): static
    {
        $this->notesForPartner = $show;

        return $this;
    }

    public function isSharedWithCouple(): bool
    {
        return $this->sharedWithCouple;
    }

    public function setSharedWithCouple(bool $shared): static
    {
        $this->sharedWithCouple = $shared;
        if (!$shared) {
            $this->notesForCouple = false; // un nouveau partage repart sans les notes
        }

        return $this;
    }

    public function getRating(): ?int
    {
        return $this->rating;
    }

    public function setRating(?int $rating): static
    {
        $this->rating = null !== $rating && $rating >= 1 && $rating <= 5 ? $rating : null;

        return $this->touch();
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getLearned(): ?string
    {
        return $this->learned;
    }

    public function setLearned(?string $learned): static
    {
        $this->learned = self::clean($learned, 4000);

        return $this->touch();
    }

    public function getWillDo(): ?string
    {
        return $this->willDo;
    }

    public function setWillDo(?string $willDo): static
    {
        $this->willDo = self::clean($willDo, 4000);

        return $this->touch();
    }

    public function getPassOn(): ?string
    {
        return $this->passOn;
    }

    public function setPassOn(?string $passOn): static
    {
        $this->passOn = self::clean($passOn, 4000);

        return $this->touch();
    }

    /** @return Collection<int, BookTag> */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    /** @param iterable<BookTag> $tags */
    public function replaceTags(iterable $tags): static
    {
        $this->tags->clear();
        foreach ($tags as $tag) {
            if (!$this->tags->contains($tag)) {
                $this->tags->add($tag);
            }
        }

        return $this->touch();
    }

    /** @return Collection<int, BookNote> */
    public function getNotes(): Collection
    {
        return $this->notes;
    }

    /** @return list<BookNote> */
    public function getQuotes(): array
    {
        return array_values($this->notes->filter(fn (BookNote $n) => $n->isQuote())->toArray());
    }

    /** @return list<BookNote> */
    public function getPlainNotes(): array
    {
        return array_values($this->notes->filter(fn (BookNote $n) => !$n->isQuote())->toArray());
    }

    /** @return Collection<int, BookAction> */
    public function getActions(): Collection
    {
        return $this->actions;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): static
    {
        $this->updatedAt = new \DateTimeImmutable();

        return $this;
    }

    public static function clean(?string $text, int $max): ?string
    {
        $text = null === $text ? '' : trim($text);

        return '' === $text ? null : mb_substr($text, 0, $max);
    }
}
