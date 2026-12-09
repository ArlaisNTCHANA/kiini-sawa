<?php

namespace App\Compte\Service;

use Symfony\Component\Intl\Countries;

/**
 * Pays de résidence (09/12/2026) : liste à l'inscription et dans le profil. On garde le nom français du pays (comme le
 * texte libre d'avant), lu aussi par `CurrencyResolver` (francs CFA ou euros).
 */
final class CountryList
{
    /** Proposés en tête de liste : là où vivent la plupart des membres. */
    public const FREQUENT = ['FR', 'CM', 'CI', 'SN', 'GA', 'CG', 'CD', 'BJ', 'TG', 'BF', 'ML', 'GH', 'BE', 'CH', 'CA'];

    /** Noms plus parlants que ceux de la liste officielle. */
    private const NAMES = [
        'CD' => 'République démocratique du Congo',
        'CG' => 'Congo (Brazzaville)',
        'CI' => 'Côte d\'Ivoire',
    ];

    /** @return array<string, string> code => nom français, ordre alphabétique */
    public function all(): array
    {
        $names = array_merge(Countries::getNames('fr'), self::NAMES);
        $collator = new \Collator('fr_FR');
        uasort($names, fn ($a, $b) => $collator->compare($a, $b));

        return $names;
    }

    /** @return array<string, string> */
    public function frequent(): array
    {
        $all = $this->all();

        return array_combine(self::FREQUENT, array_map(fn ($c) => $all[$c], self::FREQUENT));
    }

    /** Code ISO d'un nom de pays (celui de la liste, ou un ancien texte libre proche : sans accents ni majuscules). */
    public function codeOf(?string $name): ?string
    {
        $wanted = self::normalize((string) $name);
        if ('' === $wanted) {
            return null;
        }
        foreach ([$this->all(), Countries::getNames('fr')] as $list) {
            foreach ($list as $code => $n) {
                if (self::normalize($n) === $wanted) {
                    return $code;
                }
            }
        }

        return null;
    }

    public function isListed(string $name): bool
    {
        return \in_array($name, $this->all(), true);
    }

    private static function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['’' => '\'']);

        return (string) preg_replace('/\p{Mn}/u', '', \Normalizer::normalize($s, \Normalizer::FORM_D));
    }
}
