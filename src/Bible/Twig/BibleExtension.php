<?php

namespace App\Bible\Twig;

use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class BibleExtension extends AbstractExtension
{
    public function __construct(
        private readonly BibleLibrary $bible,
        private readonly ?\Symfony\Component\Routing\Generator\UrlGeneratorInterface $urls = null,
    ) {
    }

    /**
     * Adresse d'un passage dans la Bible du site à partir d'une référence écrite (« Proverbes 4:23 »), ou null si elle
     * n'est pas reconnue (09/12/2026, « Verset lié » des notes de lecture).
     */
    public function url(?string $text): ?string
    {
        $ref = null !== $text && null !== $this->urls ? \App\Bible\Service\BibleReference::parse(mb_substr($text, 0, 60)) : null;
        if (null === $ref || $ref->chapter < 1 || $ref->chapter > $this->bible->chapterCount($ref->book)) {
            return null;
        }
        $params = ['livre' => BibleBooks::slug($ref->book), 'chapitre' => $ref->chapter];
        if ($ref->verses()) {
            $params['versets'] = $ref->verses();
        }

        return $this->urls->generate('app_bible_chapter', $params).($ref->verseStart ? '#v'.$ref->verseStart : '');
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('bible_translations', fn () => BibleLibrary::TRANSLATIONS),
            new TwigFunction('bible_book_slug', [BibleBooks::class, 'slug']),
            new TwigFunction('bible_book_name', [BibleBooks::class, 'name']),
            new TwigFunction('bible_ref', [\App\Bible\Service\BibleReference::class, 'fromKey']),
            // Texte d'un passage (Segond), versets mis bout à bout
            new TwigFunction('bible_passage_text', fn (\App\Bible\Service\BibleReference $r) => implode(' ', $this->bible->passage($r))),
            new TwigFunction('bible_url', $this->url(...)),
            new TwigFunction('bible_chapter_label', [BibleBooks::class, 'chapterLabel']),
            // Change quand le script ou la liste des livres change (le navigateur garde le script un jour)
            new TwigFunction('bible_links_version', fn () => substr(md5(filemtime(__DIR__.'/../../../templates/bible/liens.js.twig').'-'.filemtime(__DIR__.'/../Service/BibleBooks.php').'-'.filemtime(__DIR__.'/../Controller/BibleController.php')), 0, 8)),
        ];
    }
}
