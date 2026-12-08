<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Espace couple : photo du couple, facultative (08/12/2026). Deux colonnes nouvelles, vides : rien d'existant ne change.
 */
final class Version20261208213735 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Espace couple : photo du couple';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE couple ADD photo VARCHAR(40) DEFAULT NULL, ADD photo_updated_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE couple DROP photo, DROP photo_updated_at');
    }
}
