<?php

namespace App\Methode\Twig;

use App\Methode\Service\BookExcerpts;
use App\Methode\Service\BookFigures;
use App\Methode\Service\BookLibrary;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * {{ book_panel('wizard.1') }} : encart « Comprendre cette étape » relié au chapitre du livre.
 * N'affiche rien si l'écran n'a pas de chapitre associé.
 * {{ livre_extrait('cle') }} : un extrait nommé du livre (source unique, BookExcerpts) ;
 * {% set eq = livre_equation() %} : l'Équation du But du livre, découpée autour de ses deux blancs (avant, milieu, fin).
 * Dans le texte d'un schéma, « [[livre:equation-du-but]] » est remplacé par l'équation en une ligne.
 */
final class BookExtension extends AbstractExtension
{
    public function __construct(private readonly BookLibrary $book, private readonly BookExcerpts $excerpts)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('book_panel', $this->panel(...), ['is_safe' => ['html'], 'needs_environment' => true]),
            new TwigFunction('book_figure_data', $this->figure(...)),
            new TwigFunction('livre_extrait', $this->excerpts->get(...)),
            new TwigFunction('livre_equation', $this->excerpts->equation(...)),
        ];
    }

    public function panel(Environment $twig, string $step, bool $open = false): string
    {
        $chapter = $this->book->forStep($step);

        return $chapter ? $twig->render('methode/_panel.html.twig', ['chapter' => $chapter, 'open' => $open]) : '';
    }

    public function figure(string $name): ?array
    {
        $fig = BookFigures::get($name);
        if (null !== $fig && str_contains((string) ($fig['hint'] ?? ''), '[[livre:equation-du-but]]')) {
            $fig['hint'] = str_replace('[[livre:equation-du-but]]', $this->excerpts->equationLine(), $fig['hint']);
        }

        return $fig;
    }
}
