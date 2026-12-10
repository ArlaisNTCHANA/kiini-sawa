<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210080400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE couple_game (id INT AUTO_INCREMENT NOT NULL, deck_code VARCHAR(60) NOT NULL, status VARCHAR(20) NOT NULL, answers_a JSON DEFAULT NULL, answers_b JSON DEFAULT NULL, guesses_a JSON DEFAULT NULL, guesses_b JSON DEFAULT NULL, verdicts JSON NOT NULL, current_index INT NOT NULL, started_at DATETIME NOT NULL, finished_at DATETIME DEFAULT NULL, couple_id INT NOT NULL, INDEX IDX_383A07D0F66468CA (couple_id), INDEX idx_couple_game_status (couple_id, status), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE couple_game ADD CONSTRAINT FK_383A07D0F66468CA FOREIGN KEY (couple_id) REFERENCES couple (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE couple_game DROP FOREIGN KEY FK_383A07D0F66468CA');
        $this->addSql('DROP TABLE couple_game');
    }
}
