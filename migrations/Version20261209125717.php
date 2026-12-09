<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209125717 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Admin › Marketing : suivi des publications sur les réseaux sociaux (09/12/2026)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE marketing_publication (id INT AUTO_INCREMENT NOT NULL, idea VARCHAR(80) NOT NULL, network VARCHAR(12) NOT NULL, planned_on DATE DEFAULT NULL, published_on DATE DEFAULT NULL, text LONGTEXT DEFAULT NULL, updated_at DATETIME NOT NULL, UNIQUE INDEX uniq_marketing_idea_network (idea, network), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE marketing_publication');
    }
}
