<?php

namespace App\Notification\Service;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;

/**
 * Textes d'e-mail réécrits par l'administrateur (Admin › Réglages › Les e-mails, 28/11/2026).
 *
 * Le texte est écrit dans l'éditeur « comme dans Word » (enregistré en Markdown simple) avec des champs entre accolades :
 * {prénom}, {lien}, {code}… remplacés à l'envoi par la valeur propre à chaque membre (EmailRules::fields). Sert à
 * l'envoi (EmailControlSubscriber), à l'aperçu et à l'essai.
 */
final class EmailText
{
    public const TEMPLATE = 'notification/email/custom.html.twig';

    /** Champs d'un e-mail (libellé => variable du gabarit). @return array<string, string> */
    public static function fields(string $key): array
    {
        if (str_starts_with($key, 'auto_')) {
            return ['prénom' => 'name', 'lien' => 'actionUrl'];
        }

        return EmailRules::get($key)['fields'] ?? [];
    }

    /**
     * Ce qui empêche d'enregistrer : champ inconnu, champ indispensable absent.
     *
     * @return list<string> messages prêts à afficher
     */
    public static function problems(string $key, string $subject, string $body): array
    {
        $fields = array_change_key_case(self::fields($key), \CASE_LOWER);
        $errors = [];
        if ('' === trim($subject)) {
            $errors[] = 'L\'objet est vide.';
        }
        if ('' === trim($body)) {
            $errors[] = 'Le texte est vide.';
        }
        $text = self::unescape($subject."\n".$body);
        preg_match_all('/\{([^{}\n]{1,40})\}/u', $text, $m);
        foreach (array_unique($m[1]) as $label) {
            if (!isset($fields[mb_strtolower(trim($label))])) {
                $errors[] = 'Champ inconnu : {'.$label.'}. Utilisez les boutons « Insérer » sous le texte.';
            }
        }
        foreach (EmailRules::get($key)['required'] ?? [] as $required) {
            if (!preg_match('/\{\s*'.preg_quote($required, '/').'\s*\}/iu', $text)) {
                $errors[] = 'Le champ {'.$required.'} est indispensable dans cet e-mail : sans lui, il ne sert plus à rien.';
            }
        }

        return $errors;
    }

    /** Objet : champs remplacés, sans mise en forme. @param array<string, mixed> $context */
    public static function subject(string $key, string $subject, array $context): string
    {
        $out = preg_replace_callback('/\{([^{}\n]{1,40})\}/u', fn ($m) => self::value($key, $m[1], $context) ?? $m[0], self::unescape($subject));

        return trim(preg_replace('/\s+/u', ' ', (string) $out) ?? '');
    }

    /** Texte : Markdown simple en HTML d'e-mail, champs remplacés (échappés). @param array<string, mixed> $context */
    public static function html(string $key, string $body, array $context): string
    {
        $tokens = [];
        $md = preg_replace_callback('/\{([^{}\n]{1,40})\}/u', function ($m) use (&$tokens, $key, $context) {
            $value = self::value($key, $m[1], $context);
            if (null === $value) {
                return $m[0];
            }
            $token = 'KSCHAMP'.\count($tokens).'X';
            $tokens[$token] = htmlspecialchars($value, \ENT_QUOTES);

            return $token;
        }, self::unescape($body));
        $parser = (new \Parsedown())->setSafeMode(true)->setBreaksEnabled(true);
        $html = $parser->text((string) $md);
        $html = str_replace('<a href=', '<a style="color:#2E6B53;" href=', $html);
        $html = str_replace('<ul>', '<ul style="padding-left:20px;margin:0 0 12px;">', $html);

        return strtr($html, $tokens);
    }

    /**
     * Applique un texte réécrit à un e-mail prêt à partir : objet, et texte dans le gabarit commun (même en-tête, même
     * bas de page, bouton et lien de désabonnement gardés).
     */
    public static function apply(TemplatedEmail $email, string $key, ?string $subject, ?string $body, ?string $button): void
    {
        $context = $email->getContext();
        if (null !== $subject && '' !== trim($subject)) {
            $email->subject(self::subject($key, $subject, $context));
        }
        if (null === $body || '' === trim($body)) {
            return;
        }
        $buttonVar = EmailRules::get($key)['button'] ?? (str_starts_with($key, 'auto_') ? 'actionUrl' : null);
        $url = null !== $buttonVar ? self::resolve($context, $buttonVar) : null;
        $rules = EmailRules::get($key);
        $email->htmlTemplate(self::TEMPLATE)->context([
            'customHtml' => self::html($key, $body, $context),
            'buttonLabel' => null !== $button && '' !== trim($button) ? trim($button) : null,
            'buttonUrl' => \is_string($url) && '' !== $url ? $url : null,
            'transactional' => (bool) ($context['transactional'] ?? false) || isset($rules['locked']),
            'unsubscribeUrl' => $context['unsubscribeUrl'] ?? null,
            'footerText' => self::footer($key),
        ]);
    }

    /**
     * Texte d'origine d'un e-mail, prêt à modifier : le gabarit rendu avec les données d'exemple, traduit en texte simple
     * (paragraphes, gras, italique, listes, liens), les valeurs d'exemple remplacées par leur champ ({prénom}…).
     *
     * @param array<string, mixed> $sample données d'exemple de l'aperçu
     *
     * @return array{body: string, button: ?string}
     */
    public static function fromHtml(string $key, string $html, array $sample): array
    {
        // Seul le cœur du message (cellule de contenu du gabarit commun), sans l'en-tête ni le bas de page
        if (preg_match('#<td style="padding:32px;font-size:15px;line-height:1.6;">(.*?)</td>\s*</tr>\s*<tr><td style="padding:16px 32px 28px;#s', $html, $m)) {
            $html = $m[1];
        }
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8"><div id="ks">'.$html.'</div>', \LIBXML_NOERROR | \LIBXML_NOWARNING);
        $root = $doc->getElementById('ks');
        $unsubscribe = (string) ($sample['unsubscribeUrl'] ?? "\0");
        $button = null;
        $blocks = [];
        foreach ($root?->childNodes ?? [] as $node) {
            if (!$node instanceof \DOMElement) {
                $text = trim((string) $node->textContent);
                if ('' !== $text) {
                    $blocks[] = $text;
                }
                continue;
            }
            $tag = strtolower($node->tagName);
            $anchors = $node->getElementsByTagName('a');
            // Bouton : un paragraphe qui ne contient qu'un lien en forme de bouton
            if (1 === $anchors->length && str_contains((string) $anchors->item(0)?->getAttribute('style'), 'background') && trim($node->textContent) === trim((string) $anchors->item(0)?->textContent)) {
                $button ??= trim(preg_replace('/\s+/u', ' ', (string) $anchors->item(0)?->textContent) ?? '');
                continue;
            }
            // Lien de désabonnement : remis automatiquement
            foreach ($anchors as $a) {
                if ($a->getAttribute('href') === $unsubscribe) {
                    continue 2;
                }
            }
            if (\in_array($tag, ['ul', 'ol'], true)) {
                $items = [];
                $n = 0;
                foreach ($node->childNodes as $li) {
                    if ($li instanceof \DOMElement && 'li' === strtolower($li->tagName)) {
                        $items[] = ('ol' === $tag ? (++$n).'. ' : '- ').self::inline($li);
                    }
                }
                $blocks[] = implode("\n", $items);
                continue;
            }
            $style = $node->getAttribute('style');
            $text = self::inline($node);
            if ('' === trim(str_replace('\\', '', $text))) {
                continue;
            }
            // Titre en vert gras → gras ; verset en italique → italique
            if (str_contains($style, 'font-weight: bold') || str_contains($style, 'font-weight:bold')) {
                $text = '**'.trim($text, '* ').'**';
            } elseif (str_contains($style, 'font-style:italic') || str_contains($style, 'font-style: italic')) {
                $text = '*'.trim($text, '* ').'*';
            }
            $blocks[] = $text;
        }
        $body = implode("\n\n", array_filter(array_map('trim', $blocks), fn ($b) => '' !== $b));

        return ['body' => self::toFields($key, $body, $sample), 'button' => $button];
    }

    /** Valeurs d'exemple remplacées par leur champ (« Esther » → {prénom}), les plus longues d'abord. @param array<string, mixed> $sample */
    public static function toFields(string $key, string $text, array $sample): string
    {
        $pairs = [];
        foreach (self::fields($key) as $label => $var) {
            $value = self::resolve($sample, $var);
            if (\is_string($value) && mb_strlen($value) >= 3) {
                $pairs[$value] = '{'.$label.'}';
            }
        }
        uksort($pairs, fn ($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));

        return strtr($text, $pairs);
    }

    /** Contenu d'un élément en texte simple avec gras, italique, liens. */
    private static function inline(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $out .= preg_replace('/\s+/u', ' ', $child->textContent);
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $inner = self::inline($child);
            $out .= match (strtolower($child->tagName)) {
                'strong', 'b' => '' === trim($inner) ? $inner : '**'.trim($inner).'**',
                'em', 'i' => '' === trim($inner) ? $inner : '*'.trim($inner).'*',
                'br' => "\n",
                'a' => '['.trim($inner).']('.$child->getAttribute('href').')',
                default => $inner,
            };
        }

        return preg_replace('/ *\n */u', "\n", $out) ?? $out;
    }

    /** Valeur d'un champ pour un envoi (null : champ inconnu). @param array<string, mixed> $context */
    private static function value(string $key, string $label, array $context): ?string
    {
        $fields = array_change_key_case(self::fields($key), \CASE_LOWER);
        $var = $fields[mb_strtolower(trim($label))] ?? null;
        if (null === $var) {
            return null;
        }
        $value = self::resolve($context, $var);

        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('d/m/Y'),
            \is_scalar($value) => (string) $value,
            default => '',
        };
    }

    /** « course.title » dans un tableau ou un objet (getTitle()). @param array<string, mixed> $context */
    public static function resolve(array $context, string $path): mixed
    {
        $value = $context;
        foreach (explode('.', $path) as $part) {
            if (\is_array($value)) {
                $value = $value[$part] ?? null;
            } elseif (\is_object($value)) {
                $getter = 'get'.ucfirst($part);
                $value = method_exists($value, $getter) ? $value->{$getter}() : (method_exists($value, $part) ? $value->{$part}() : null);
            } else {
                return null;
            }
        }

        return $value;
    }

    /** L'éditeur échappe les accolades (« \{ ») : elles redeviennent des champs. */
    private static function unescape(string $text): string
    {
        return str_replace(['\\{', '\\}'], ['{', '}'], $text);
    }

    private static function footer(string $key): string
    {
        return match (true) {
            \in_array($key, ['j0', 'j1', 'j3r', 'j3t', 'j7', 'j9'], true) => 'Vous recevez cet e-mail parce que vous avez créé votre compte KIINI SAWA récemment : quelques conseils pendant vos deux premières semaines.',
            str_starts_with($key, 'auto_') => 'Vous recevez ce message parce que vous avez un compte KIINI SAWA et que les messages de l\'équipe sont activés dans votre profil.',
            \in_array($key, ['code', 'reset', 'already', 'deleted', 'admin_code'], true) => 'Vous recevez cet e-mail parce qu\'une action a été demandée sur un compte KIINI SAWA associé à cette adresse.',
            \in_array($key, ['paid', 'rejected', 'refunded'], true) => 'Vous recevez ce message parce que vous avez déclaré un paiement sur votre compte KIINI SAWA. Une question ? Répondez simplement à cet e-mail.',
            default => 'Vous recevez ce message parce que vous avez un compte KIINI SAWA et que ce type de message est activé dans votre profil.',
        };
    }
}
