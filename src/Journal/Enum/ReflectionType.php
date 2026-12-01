<?php

namespace App\Journal\Enum;

enum ReflectionType: string
{
    case REFLECTION = 'REFLECTION';
    case IDEA = 'IDEA';
    case MILESTONE = 'MILESTONE';
    case INSIGHT = 'INSIGHT';
    case RESOLUTION = 'RESOLUTION';
    case TEMOIGNAGE = 'TEMOIGNAGE';
    // Point 9 (26/11/2026) : un sujet de prière, un exaucement
    case PRAYER = 'PRAYER';

    /** Libellé affiché (le même que dans la page du journal : templates/journal/index.html.twig, getTypeLabel). */
    public function label(): string
    {
        return match ($this) {
            self::REFLECTION => 'Pensée',
            self::IDEA => 'Idée',
            self::MILESTONE => 'Victoire',
            self::INSIGHT => 'Déclic',
            self::RESOLUTION => 'Résolution',
            self::TEMOIGNAGE => 'Témoignage',
            self::PRAYER => 'Prière',
        };
    }
}
