<?php

namespace App\Bible\Service;

use App\Bible\Entity\BibleHighlight;
use App\Compte\Entity\User;
use App\Contenu\Service\SiteTexts;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le verset du jour (02/12/2026), sur « Aujourd'hui » et dans l'application. Un jour sur deux, un des versets que la
 * personne a surlignés (pour relire ce qui l'a touchée) ; sinon un verset de la liste choisie par le fondateur (document
 * modifiable `bible.versets_du_jour`, Admin › Textes du site › La Bible). Le même verset toute la journée.
 */
final class VerseOfDay
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly BibleLibrary $bible,
        private readonly SiteTexts $texts,
    ) {
    }

    /** @return array{ref: BibleReference, text: string, mine: bool}|null */
    public function forUser(?User $user, ?\DateTimeImmutable $day = null): ?array
    {
        $day ??= new \DateTimeImmutable('today');
        $seed = (int) $day->format('z') + 366 * (int) $day->format('Y');
        $own = $user ? $this->ownPassages($user) : [];
        $useOwn = $own && 0 === $seed % 2;
        $list = $useOwn ? $own : $this->curated();
        if (!$list) {
            return null;
        }
        $ref = $list[($seed + ($user?->getId() ?? 0)) % \count($list)];
        $text = implode(' ', $this->bible->passage($ref));
        // Un verset commence parfois au milieu d'une phrase (« et déchargez-vous… ») : majuscule pour l'affichage seul
        $text = mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);

        return '' === $text ? null : ['ref' => $ref, 'text' => $text, 'mine' => $useOwn];
    }

    /** @return list<BibleReference> versets de la liste du fondateur */
    public function curated(): array
    {
        $refs = [];
        foreach (preg_split('/\R/', $this->texts->document('bible.versets_du_jour')) ?: [] as $line) {
            if (preg_match('/^\s*[-*]\s*(.+?)\s*$/u', strip_tags($line), $m) && ($ref = BibleReference::parse($m[1])) && $this->bible->passage($ref)) {
                $refs[] = $ref;
            }
        }

        return $refs;
    }

    /** @return list<BibleReference> passages surlignés par la personne (versets qui se suivent regroupés), 300 au plus */
    private function ownPassages(User $user): array
    {
        $rows = $this->em->getRepository(BibleHighlight::class)->findBy(['user' => $user], ['book' => 'ASC', 'chapter' => 'ASC', 'verse' => 'ASC'], 1500);
        $refs = [];
        $run = null;
        foreach ($rows as $h) {
            if ($run && $run[0] === $h->getBook() && $run[1] === $h->getChapter() && $run[3] + 1 === $h->getVerse() && $run[3] - $run[2] < 4) {
                $run[3] = $h->getVerse();
                continue;
            }
            if ($run) {
                $refs[] = new BibleReference($run[0], $run[1], $run[2], $run[3] > $run[2] ? $run[3] : null);
            }
            $run = [$h->getBook(), $h->getChapter(), $h->getVerse(), $h->getVerse()];
        }
        if ($run) {
            $refs[] = new BibleReference($run[0], $run[1], $run[2], $run[3] > $run[2] ? $run[3] : null);
        }

        return \array_slice($refs, 0, 300);
    }
}
