<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210131043 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Couple : propositions entre conjoints (parcours, défi, livre à lire ensemble)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE couple_proposal (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(12) NOT NULL, code VARCHAR(64) NOT NULL, title VARCHAR(255) NOT NULL, note VARCHAR(255) DEFAULT NULL, status VARCHAR(10) NOT NULL, answer_note VARCHAR(255) DEFAULT NULL, created_at DATETIME NOT NULL, answered_at DATETIME DEFAULT NULL, couple_id INT NOT NULL, proposed_by_id INT DEFAULT NULL, INDEX IDX_C76457B6F66468CA (couple_id), INDEX IDX_C76457B6DAB5A938 (proposed_by_id), INDEX idx_couple_proposal_status (couple_id, status), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE couple_proposal ADD CONSTRAINT FK_C76457B6F66468CA FOREIGN KEY (couple_id) REFERENCES couple (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE couple_proposal ADD CONSTRAINT FK_C76457B6DAB5A938 FOREIGN KEY (proposed_by_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE couple_proposal DROP FOREIGN KEY FK_C76457B6F66468CA');
        $this->addSql('ALTER TABLE couple_proposal DROP FOREIGN KEY FK_C76457B6DAB5A938');
        $this->addSql('DROP TABLE couple_proposal');
    }
}
