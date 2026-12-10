<?php

namespace App\Livres\Service;

/** Base de livres laissée de côté quelques minutes après deux essais sans réponse (BookLookup::DOWN_SECONDS). */
final class SourceDown extends \RuntimeException
{
    public function __construct(public readonly string $host)
    {
        parent::__construct('Base de livres mise de côté : '.$host);
    }
}
