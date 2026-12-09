<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209205332 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notre bibliothèque (lot C) : chaque conjoint montre ou non toute sa bibliothèque ; livres « À lire ensemble ».';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE book ADD together_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE couple ADD library_a TINYINT DEFAULT 0 NOT NULL, ADD library_b TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE book DROP together_at');
        $this->addSql('ALTER TABLE couple DROP library_a, DROP library_b');
    }
}
