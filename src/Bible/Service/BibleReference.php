<?php

namespace App\Bible\Service;

/**
 * Un passage : livre, chapitre, et éventuellement un verset ou un groupe de versets du même chapitre.
 * Reconnaît « Jean 3:16 », « Jn 3.16 », « 1 Co 13:4-7 », « Psaume 23 », « 1re Pierre 5,7 ».
 */
final class BibleReference
{
    public function __construct(
        public readonly string $book,
        public readonly int $chapter,
        public readonly ?int $verseStart = null,
        public readonly ?int $verseEnd = null,
    ) {
    }

    public static function parse(string $text): ?self
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if (!preg_match('/^(.+?)\s*(\d{1,3})(?:\s*[:.,]\s*(\d{1,3})(?:\s*[-–—]\s*(\d{1,3}))?)?$/u', $text, $m)) {
            return null;
        }
        $book = BibleBooks::find($m[1]);
        $chapter = (int) $m[2];
        if (null === $book || $chapter < 1) {
            return null;
        }
        $start = isset($m[3]) && '' !== $m[3] ? (int) $m[3] : null;
        $end = isset($m[4]) && '' !== $m[4] ? (int) $m[4] : null;
        // « Jude 3 », « 3 Jean 2 » : livre d'un seul chapitre, le nombre est le verset
        if (null === $start && \in_array($book, BibleBooks::SINGLE_CHAPTER, true) && $chapter > 1) {
            [$chapter, $start] = [1, $chapter];
        }
        if (null !== $start && ($start < 1 || (null !== $end && $end < $start))) {
            return null;
        }

        return new self($book, $chapter, $start, $end === $start ? null : $end);
    }

    /** Clé enregistrée avec une note ou une action : « JHN 3:16-18 » (code du livre), « PSA 23 » pour un chapitre. */
    public function key(): string
    {
        return $this->book.' '.$this->chapter.(null !== $this->verseStart ? ':'.$this->verses() : '');
    }

    public static function fromKey(?string $key): ?self
    {
        if (null === $key || !preg_match('/^([1-3A-Z]{3}) (\d{1,3})(?::(\d{1,3})(?:-(\d{1,3}))?)?$/', $key, $m) || !isset(BibleBooks::BOOKS[$m[1]])) {
            return null;
        }
        $start = isset($m[3]) ? (int) $m[3] : null;
        $end = isset($m[4]) ? (int) $m[4] : null;
        if ((int) $m[2] < 1 || (null !== $start && $start < 1) || (null !== $end && $end <= $start)) {
            return null;
        }

        return new self($m[1], (int) $m[2], $start, $end);
    }

    /** « Jean 3:16-18 », « Psaume 23 ». */
    public function label(): string
    {
        $label = BibleBooks::chapterLabel($this->book, $this->chapter);
        if (null !== $this->verseStart) {
            $label .= ':'.$this->verseStart.(null !== $this->verseEnd ? '-'.$this->verseEnd : '');
        }

        return $label;
    }

    /** Valeur du paramètre « versets » des adresses (« 16 », « 16-18 »). */
    public function verses(): ?string
    {
        return null === $this->verseStart ? null : $this->verseStart.(null !== $this->verseEnd ? '-'.$this->verseEnd : '');
    }

    public function contains(int $verse): bool
    {
        return null !== $this->verseStart && $verse >= $this->verseStart && $verse <= ($this->verseEnd ?? $this->verseStart);
    }
}
