<?php

namespace App\Bible\Service;

use App\Abonnement\Service\Entitlements;
use App\Bible\Entity\BibleHighlight;
use App\Compte\Entity\User;
use App\Journal\Entity\ReflectionNote;
use App\Journal\Enum\ReflectionType;
use App\PlanDeCroissance\Entity\GrowthAction;
use App\PlanDeCroissance\Entity\GrowthGoal;
use App\PlanDeVie\Entity\LifeGoal;
use App\Planner\Entity\PlannerTask;
use App\Rituels\Entity\Habit;
use App\Rituels\Enum\HabitFrequency;
use Doctrine\ORM\EntityManagerInterface;

/**
 * La Bible, lot 2 (demande du fondateur, 01/12/2026) : ce que la personne fait d'un passage.
 *  - commenter un verset, un groupe de versets ou un chapitre : une note du journal rattachée au passage (un seul
 *    carnet : elle apparaît sous le passage et dans le journal) ;
 *  - « Mettre en pratique » : une action dans un objectif du Plan de Croissance, un rituel ou une tâche de l'agenda,
 *    qui gardent le passage d'origine (colonne bible_ref).
 * Tout est privé : rien n'est montré à un Partenaire de Redevabilité ni au couple.
 */
final class BiblePractice
{
    /** Types de note proposés sous un passage (ceux du journal, mêmes libellés : ReflectionType::label()). */
    public const NOTE_TYPES = [
        'REFLECTION' => 'Pensée',
        'PRAYER' => 'Prière',
        'RESOLUTION' => 'Résolution',
        'INSIGHT' => 'Déclic',
        'TEMOIGNAGE' => 'Témoignage',
    ];

    public const KINDS = ['action' => 'Une action dans mon Plan de Croissance', 'rituel' => 'Un rituel', 'agenda' => 'Une tâche dans mon agenda'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Entitlements $entitlements,
    ) {
    }

    public function addNote(User $user, BibleReference $ref, string $content, string $type, ?string $title = null): ReflectionNote
    {
        $note = (new ReflectionNote())
            ->setUser($user)
            ->setTitle($title)
            ->setContent($content)
            ->setDate(new \DateTime())
            ->setType(ReflectionType::tryFrom($type) ?? ReflectionType::REFLECTION)
            ->setBibleRef($ref->key());
        $this->em->persist($note);
        $this->em->flush();

        return $note;
    }

    /** Modifier une note de la personne (titre, texte, type). Null si elle n'existe pas ou n'est pas à elle. */
    public function updateNote(User $user, int $id, ?string $title, string $content, string $type): ?ReflectionNote
    {
        $note = $this->em->getRepository(ReflectionNote::class)->findOneBy(['id' => $id, 'user' => $user]);
        if (!$note) {
            return null;
        }
        $note->setTitle($title)->setContent($content)->setType(ReflectionType::tryFrom($type) ?? $note->getType());
        $this->em->flush();

        return $note;
    }

    public function deleteNote(User $user, int $id): bool
    {
        $note = $this->em->getRepository(ReflectionNote::class)->findOneBy(['id' => $id, 'user' => $user]);
        if (!$note) {
            return false;
        }
        $this->em->remove($note);
        $this->em->flush();

        return true;
    }

    /**
     * Surligner les versets d'un passage dans une couleur, ou effacer le surlignage (couleur vide).
     *
     * @return list<int> versets touchés
     */
    public function highlight(User $user, BibleReference $ref, ?string $color): array
    {
        if (null === $ref->verseStart) {
            throw new \InvalidArgumentException('Choisissez au moins un verset à surligner.');
        }
        if (null !== $color && '' !== $color && !isset(BibleHighlight::COLORS[$color])) {
            throw new \InvalidArgumentException('Couleur inconnue.');
        }
        $verses = range($ref->verseStart, $ref->verseEnd ?? $ref->verseStart);
        $existing = [];
        foreach ($this->em->getRepository(BibleHighlight::class)->findBy(['user' => $user, 'book' => $ref->book, 'chapter' => $ref->chapter, 'verse' => $verses]) as $h) {
            $existing[$h->getVerse()] = $h;
        }
        foreach ($verses as $v) {
            if (null === $color || '' === $color) {
                if (isset($existing[$v])) {
                    $this->em->remove($existing[$v]);
                }
            } elseif (isset($existing[$v])) {
                $existing[$v]->setColor($color);
            } else {
                $this->em->persist(new BibleHighlight($user, $ref->book, $ref->chapter, $v, $color));
            }
        }
        $this->em->flush();

        return $verses;
    }

    /**
     * Tout ce que la personne a fait dans la Bible, dans l'ordre des livres : surlignages (groupés par versets qui se
     * suivent et ont la même couleur) et notes. Filtres facultatifs : livre (code), couleur, type de note.
     *
     * @return list<array{book: string, chapter: int, highlights: list<array{ref: BibleReference, color: string}>, notes: list<ReflectionNote>}>
     */
    public function overview(User $user, ?string $book = null, ?string $color = null, ?string $type = null): array
    {
        $groups = [];
        $add = function (string $b, int $c) use (&$groups): string {
            $k = $b.' '.$c;
            $groups[$k] ??= ['book' => $b, 'chapter' => $c, 'highlights' => [], 'notes' => []];

            return $k;
        };
        if (null === $type || '' === $type) {
            $criteria = ['user' => $user] + ($book ? ['book' => $book] : []) + ($color ? ['color' => $color] : []);
            $rows = $this->em->getRepository(BibleHighlight::class)->findBy($criteria, ['book' => 'ASC', 'chapter' => 'ASC', 'verse' => 'ASC']);
            $run = null;
            foreach ($rows as $h) {
                if ($run && $run['book'] === $h->getBook() && $run['chapter'] === $h->getChapter() && $run['color'] === $h->getColor() && $run['end'] + 1 === $h->getVerse()) {
                    $run['end'] = $h->getVerse();
                    continue;
                }
                if ($run) {
                    $groups[$add($run['book'], $run['chapter'])]['highlights'][] = ['ref' => new BibleReference($run['book'], $run['chapter'], $run['start'], $run['end'] > $run['start'] ? $run['end'] : null), 'color' => $run['color']];
                }
                $run = ['book' => $h->getBook(), 'chapter' => $h->getChapter(), 'color' => $h->getColor(), 'start' => $h->getVerse(), 'end' => $h->getVerse()];
            }
            if ($run) {
                $groups[$add($run['book'], $run['chapter'])]['highlights'][] = ['ref' => new BibleReference($run['book'], $run['chapter'], $run['start'], $run['end'] > $run['start'] ? $run['end'] : null), 'color' => $run['color']];
            }
        }
        if (null === $color || '' === $color) {
            $qb = $this->em->getRepository(ReflectionNote::class)->createQueryBuilder('n')
                ->where('n.user = :user')->andWhere('n.bibleRef IS NOT NULL')->setParameter('user', $user)
                ->orderBy('n.date', 'DESC')->setMaxResults(2000);
            if ($book) {
                $qb->andWhere('n.bibleRef LIKE :book')->setParameter('book', $book.' %');
            }
            if ($type && ReflectionType::tryFrom($type)) {
                $qb->andWhere('n.type = :type')->setParameter('type', $type);
            }
            foreach ($qb->getQuery()->getResult() as $note) {
                if ($ref = BibleReference::fromKey($note->getBibleRef())) {
                    $groups[$add($ref->book, $ref->chapter)]['notes'][] = $note;
                }
            }
        }
        $order = array_flip(array_keys(BibleBooks::BOOKS));
        uasort($groups, fn ($a, $b) => [$order[$a['book']] ?? 99, $a['chapter']] <=> [$order[$b['book']] ?? 99, $b['chapter']]);

        return array_values($groups);
    }

    /**
     * @param array{goal?: string, frequency?: string, date?: string} $options goal = « growth:ID » ou « life:ID »
     *
     * @throws \InvalidArgumentException message affichable si la demande n'est pas valable
     */
    public function practice(User $user, BibleReference $ref, string $kind, string $title, array $options = []): object
    {
        $title = trim($title);
        if ('' === $title || mb_strlen($title) > 255) {
            throw new \InvalidArgumentException('Écrivez ce que vous allez faire (255 caractères au plus).');
        }
        [$growth, $life] = $this->goal($user, $options['goal'] ?? '');
        $inspired = 'Inspiré de '.$ref->label();

        switch ($kind) {
            case 'action':
                if (!$growth) {
                    throw new \InvalidArgumentException('Choisissez l\'objectif du Plan de Croissance auquel rattacher cette action.');
                }
                $item = (new GrowthAction())->setTitle($title)->setBibleRef($ref->key());
                $growth->addAction($item);
                break;
            case 'rituel':
                $this->entitlements->requireBelowLimit($user, 'habits', $user->getHabits()->count(), 'Limite de rituels de l\'offre gratuite atteinte.');
                $item = (new Habit())->setTitle($title)->setBibleRef($ref->key())
                    ->setFrequency(HabitFrequency::tryFrom($options['frequency'] ?? '') ?? HabitFrequency::DAILY)
                    ->setGrowthGoal($growth)->setLifeGoal($life);
                $user->addHabit($item);
                break;
            case 'agenda':
                $date = \DateTime::createFromFormat('!Y-m-d', $options['date'] ?? '') ?: new \DateTime('tomorrow');
                $item = (new PlannerTask())->setUser($user)->setTitle($title)->setDate($date)
                    ->setDescription($inspired)->setGrowthGoal($growth)->setBibleRef($ref->key());
                break;
            default:
                throw new \InvalidArgumentException('Choisissez comment mettre ce passage en pratique.');
        }
        $this->em->persist($item);
        $this->em->flush();

        return $item;
    }

    /**
     * Objectifs auxquels rattacher une action : ceux du Plan de Croissance (si la personne y a accès) et du Plan de Vie.
     *
     * @return array{growth: array<string, string>, life: array<string, string>} valeur du formulaire => titre
     */
    public function goals(User $user): array
    {
        $growth = $life = [];
        if ($this->entitlements->can($user, 'croissance')) {
            foreach ($user->getPlanDeCroissance()?->getGrowthGoals() ?? [] as $g) {
                $growth['growth:'.$g->getId()] = (string) $g->getTitle();
            }
        }
        foreach ($user->getPlanDeVie()?->getLifeGoals() ?? [] as $g) {
            $life['life:'.$g->getId()] = (string) $g->getTitle();
        }

        return ['growth' => array_filter($growth), 'life' => array_filter($life)];
    }

    /**
     * Notes et mises en pratique de la personne sur un chapitre (tous les passages de ce chapitre).
     *
     * @return array{notes: list<ReflectionNote>, practices: list<array{kind: string, title: string, ref: BibleReference}>, verses: array<int, true>, notesByVerse: array<int, list<int>>, highlights: array<int, string>}
     */
    public function forChapter(User $user, string $book, int $chapter): array
    {
        $prefix = $book.' '.$chapter;
        $match = fn (string $class, string $owner) => $this->em->getRepository($class)->createQueryBuilder('x')
            ->where('x.'.$owner.' = :user')->andWhere('x.bibleRef = :chapter OR x.bibleRef LIKE :verses')
            ->setParameter('user', $user)->setParameter('chapter', $prefix)->setParameter('verses', $prefix.':%');

        $notes = $match(ReflectionNote::class, 'user')->orderBy('x.date', 'DESC')->setMaxResults(100)->getQuery()->getResult();
        $practices = [];
        foreach ([['action', GrowthAction::class], ['rituel', Habit::class], ['agenda', PlannerTask::class]] as [$kind, $class]) {
            $qb = GrowthAction::class === $class
                ? $this->em->getRepository($class)->createQueryBuilder('x')->join('x.growthGoal', 'g')->join('g.planDeCroissance', 'p')
                    ->where('p.user = :user')->andWhere('x.bibleRef = :chapter OR x.bibleRef LIKE :verses')
                    ->setParameter('user', $user)->setParameter('chapter', $prefix)->setParameter('verses', $prefix.':%')
                : $match($class, 'user');
            foreach ($qb->setMaxResults(50)->getQuery()->getResult() as $item) {
                if ($ref = BibleReference::fromKey($item->getBibleRef())) {
                    $practices[] = ['kind' => $kind, 'title' => (string) $item->getTitle(), 'ref' => $ref];
                }
            }
        }
        $verses = [];
        $byVerse = [];
        foreach ($notes as $note) {
            $ref = BibleReference::fromKey($note->getBibleRef());
            if ($ref && null !== $ref->verseStart) {
                foreach (range($ref->verseStart, $ref->verseEnd ?? $ref->verseStart) as $v) {
                    $verses[$v] = true;
                }
                // La bulle de la marge se pose sur le dernier verset du passage commenté
                $byVerse[$ref->verseEnd ?? $ref->verseStart][] = $note->getId();
            }
        }
        $highlights = [];
        foreach ($this->em->getRepository(BibleHighlight::class)->findBy(['user' => $user, 'book' => $book, 'chapter' => $chapter]) as $h) {
            $highlights[$h->getVerse()] = $h->getColor();
        }

        return ['notes' => $notes, 'practices' => $practices, 'verses' => $verses, 'notesByVerse' => $byVerse, 'highlights' => $highlights];
    }

    /** @return array{0: ?GrowthGoal, 1: ?LifeGoal} l'objectif choisi, s'il appartient bien à la personne */
    private function goal(User $user, string $value): array
    {
        if (!preg_match('/^(growth|life):(\d+)$/', $value, $m)) {
            return [null, null];
        }
        if ('growth' === $m[1]) {
            $goal = $this->em->getRepository(GrowthGoal::class)->find((int) $m[2]);

            return [$goal && $goal->getPlanDeCroissance()?->getUser() === $user && $this->entitlements->can($user, 'croissance') ? $goal : null, null];
        }
        $goal = $this->em->getRepository(LifeGoal::class)->find((int) $m[2]);

        return [null, $goal && $goal->getPlanDeVie()?->getUser() === $user ? $goal : null];
    }
}
