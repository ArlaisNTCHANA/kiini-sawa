<?php

namespace App\Journal\Service;

use App\Bible\Service\BibleReference;
use App\Compte\Entity\User;
use App\Journal\Entity\JournalCollection;
use App\Journal\Entity\ReflectionNote;
use App\Shared\Service\PdfFactory;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Environment;

/**
 * Export du journal (demande du fondateur, 01/12/2026) : les notes de la personne sur une période, d'un carnet ou de tous,
 * en PDF (à imprimer, à garder) ou en texte (lisible partout, Word, Notes…). Groupées par mois, de la plus ancienne à la
 * plus récente, avec leur type, leur carnet et le passage biblique commenté.
 * Les notes de revue (scores des objectifs) n'en font pas partie : ce sont des données de plan.
 */
final class JournalExporter
{
    public const PERIODS = ['mois' => 'Ce mois-ci', 'trimestre' => 'Les 3 derniers mois', 'annee' => 'Cette année', 'tout' => 'Tout mon journal', 'dates' => 'Entre deux dates'];
    /** Au-delà, le PDF serait trop lourd à fabriquer sur l'hébergement : on propose le texte. */
    public const PDF_MAX = 600;
    public const TEXT_MAX = 5000;

    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Environment $twig,
        private readonly PdfFactory $pdf,
    ) {
    }

    /** @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable, 2: string} début inclus, fin exclue, libellé */
    public function period(string $period, string $from = '', string $to = ''): array
    {
        $today = new \DateTimeImmutable('today');

        return match ($period) {
            'mois' => [$today->modify('first day of this month'), null, 'Ce mois-ci ('.self::MONTHS[(int) $today->format('n') - 1].' '.$today->format('Y').')'],
            'trimestre' => [$today->modify('first day of this month')->modify('-2 months'), null, 'Les 3 derniers mois'],
            'annee' => [$today->modify('first day of january this year'), null, 'Année '.$today->format('Y')],
            'dates' => $this->between($from, $to),
            default => [null, null, 'Tout le journal'],
        };
    }

    /** @return list<ReflectionNote> */
    public function notes(User $user, ?\DateTimeImmutable $start, ?\DateTimeImmutable $end, ?JournalCollection $collection, int $max): array
    {
        $qb = $this->em->getRepository(ReflectionNote::class)->createQueryBuilder('n')
            ->leftJoin('n.collection', 'c')->addSelect('c')
            ->where('n.user = :user')->setParameter('user', $user)
            ->orderBy('n.date', 'ASC')->addOrderBy('n.id', 'ASC')
            ->setMaxResults($max);
        if ($start) {
            $qb->andWhere('n.date >= :start')->setParameter('start', \DateTime::createFromImmutable($start));
        }
        if ($end) {
            $qb->andWhere('n.date < :end')->setParameter('end', \DateTime::createFromImmutable($end));
        }
        if ($collection) {
            $qb->andWhere('n.collection = :collection')->setParameter('collection', $collection);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Notes groupées par mois, prêtes à afficher.
     *
     * @param list<ReflectionNote> $notes
     *
     * @return array<string, list<array{date: string, type: string, collection: ?string, passage: ?string, location: ?string, content: string}>>
     */
    public function grouped(array $notes): array
    {
        $months = [];
        foreach ($notes as $n) {
            $d = $n->getDate();
            $key = ucfirst(self::MONTHS[(int) $d->format('n') - 1]).' '.$d->format('Y');
            $months[$key][] = [
                'date' => $this->day($d),
                'type' => $n->getType()->label(),
                'title' => $n->getTitle(),
                'collection' => $n->getCollection()?->getName(),
                'passage' => BibleReference::fromKey($n->getBibleRef())?->label(),
                'location' => $n->getLocation(),
                'content' => trim((string) $n->getContent()),
            ];
        }

        return $months;
    }

    /** @param array<string, list<array<string, ?string>>> $months */
    public function pdf(User $user, array $months, string $periodLabel, ?string $collection, int $count): string
    {
        return $this->pdf->render($this->twig->render('journal/export.pdf.twig', [
            'name' => $user->getDisplayName(), 'months' => $months, 'period' => $periodLabel, 'collection' => $collection,
            'count' => $count, 'generatedAt' => $this->day(new \DateTimeImmutable()),
        ]));
    }

    /** @param array<string, list<array<string, ?string>>> $months */
    public function text(User $user, array $months, string $periodLabel, ?string $collection, int $count): string
    {
        $out = ['MON JOURNAL — KIINI SAWA', $user->getDisplayName(), $periodLabel.($collection ? ' · Carnet : '.$collection : ''),
            $count.' note'.($count > 1 ? 's' : '').' · Exporté le '.$this->day(new \DateTimeImmutable()), ''];
        foreach ($months as $month => $entries) {
            $out[] = '';
            $out[] = str_repeat('=', mb_strlen($month));
            $out[] = mb_strtoupper($month);
            $out[] = str_repeat('=', mb_strlen($month));
            foreach ($entries as $e) {
                $out[] = '';
                $out[] = '— '.$e['date'].' · '.$e['type'].($e['collection'] ? ' · '.$e['collection'] : '').($e['passage'] ? ' · '.$e['passage'] : '').($e['location'] ? ' · '.$e['location'] : '');
                if ($e['title']) {
                    $out[] = mb_strtoupper($e['title']);
                }
                $out[] = $e['content'];
            }
        }
        if (!$months) {
            $out[] = 'Aucune note sur cette période.';
        }

        // Fins de ligne Windows : le fichier s'ouvre proprement dans le Bloc-notes comme sur Mac et téléphone
        return "\u{FEFF}".implode("\r\n", array_map(fn ($l) => str_replace(["\r\n", "\n"], "\r\n", (string) $l), $out))."\r\n";
    }

    /** @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable, 2: string} */
    private function between(string $from, string $to): array
    {
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $from) ?: null;
        $last = \DateTimeImmutable::createFromFormat('!Y-m-d', $to) ?: null;
        if ($start && $last && $last < $start) {
            [$start, $last] = [$last, $start];
        }
        $label = match (true) {
            $start && $last => 'Du '.$this->day($start).' au '.$this->day($last),
            (bool) $start => 'Depuis le '.$this->day($start),
            (bool) $last => 'Jusqu\'au '.$this->day($last),
            default => 'Tout le journal',
        };

        return [$start, $last?->modify('+1 day'), $label];
    }

    private function day(\DateTimeInterface $d): string
    {
        return (int) $d->format('j').('1' === $d->format('j') ? 'er' : '').' '.self::MONTHS[(int) $d->format('n') - 1].' '.$d->format('Y');
    }
}
