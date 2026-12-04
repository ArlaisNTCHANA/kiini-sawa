<?php

namespace App\PlanDeVie\Service;

use App\Admin\Entity\AppConfig;
use Doctrine\ORM\EntityManagerInterface;

/**
 * « But d'attente » (décision du fondateur du 04/12/2026) : une phrase proposée, au choix, à celui qui ne discerne pas
 * encore clairement le But de Dieu pour sa vie (livre KIINI, chapitre 4 : « Continue d'exercer fidèlement ce que tu
 * sais être bon. La clarté vient en marchant. »).
 *
 * Elle n'est jamais écrite à la place du membre : un bouton la place dans son texte, qu'il garde ou modifie. Un But qui
 * commence comme elle (« En attendant de discerner… ») est reconnu comme un but d'attente : le Plan de Vie et la revue
 * du mois invitent alors, avec douceur, à y revenir. La phrase se règle dans Admin › Réglages.
 */
final class WaitingPurpose
{
    public const DEFAULT = 'En attendant de discerner plus clairement le But de Dieu pour ma vie, je choisis de faire fructifier fidèlement les capacités qu’Il m’a déjà confiées, afin d’apporter soutien et valeur aux personnes qu’Il place sur mon chemin.';
    private const OPENING = 'en attendant de discerner';

    private ?string $phrase = null;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function phrase(): string
    {
        if (null === $this->phrase) {
            $config = $this->em->getRepository(AppConfig::class)->find('default');
            $this->phrase = trim((string) $config?->getDefaultPurposeStatement()) ?: self::DEFAULT;
        }

        return $this->phrase;
    }

    /** Le But écrit est-il un but d'attente (la phrase proposée, gardée ou retouchée) ? */
    public function isWaiting(?string $statement): bool
    {
        $text = self::opening((string) $statement);

        return '' !== $text && (str_starts_with($text, self::OPENING) || str_starts_with($text, self::opening($this->phrase())));
    }

    /** Les quatre premiers mots, sans majuscules ni ponctuation. */
    private static function opening(string $text): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($text)), -1, \PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', \array_slice($words, 0, 4));
    }
}
