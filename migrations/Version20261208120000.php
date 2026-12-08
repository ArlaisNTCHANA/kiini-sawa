<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Plan d'Intendance (08/12/2026, accord du fondateur) : les sept champs deviennent Corps, Dons et talents, Foyer,
 * Ressources financières, Temps, Influence, Responsabilités. « Opportunités et accès » rejoint le Temps
 * (« pendant que nous en avons l'occasion », Galates 6:10) : les éléments déjà notés y sont rangés, rien n'est perdu.
 */
final class Version20261208120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Plan d\'Intendance : le champ OPPORTUNITES rejoint TEMPS';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE stewardship_item SET origin = 'TEMPS' WHERE origin = 'OPPORTUNITES'");
    }

    public function down(Schema $schema): void
    {
        // Irréversible sans perte d'information : on ne sait plus quels éléments venaient des opportunités.
    }
}
