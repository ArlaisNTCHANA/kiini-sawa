<?php

namespace App\Bible\Twig;

use App\Bible\Service\BibleBooks;
use App\Bible\Service\BibleLibrary;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class BibleExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [
            new TwigFunction('bible_translations', fn () => BibleLibrary::TRANSLATIONS),
            new TwigFunction('bible_book_slug', [BibleBooks::class, 'slug']),
            new TwigFunction('bible_chapter_label', [BibleBooks::class, 'chapterLabel']),
        ];
    }
}
