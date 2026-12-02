<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202081316 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'La Bible : plans de lecture';
    }

    public function up(Schema $schema): void
    {
        // La Bible (02/12/2026) : plans de lecture suivis
        $this->addSql('CREATE TABLE bible_reading_plan (id INT AUTO_INCREMENT NOT NULL, plan VARCHAR(40) NOT NULL, started_on DATE NOT NULL, done_days JSON NOT NULL, finished_at DATETIME DEFAULT NULL, stopped_at DATETIME DEFAULT NULL, user_id INT NOT NULL, habit_id INT DEFAULT NULL, INDEX IDX_99200DE8A76ED395 (user_id), INDEX IDX_99200DE8E7AEB3B2 (habit_id), INDEX idx_bible_reading_plan_user (user_id, plan), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE bible_reading_plan ADD CONSTRAINT FK_99200DE8A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bible_reading_plan ADD CONSTRAINT FK_99200DE8E7AEB3B2 FOREIGN KEY (habit_id) REFERENCES habit (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE bible_reading_plan DROP FOREIGN KEY FK_99200DE8A76ED395');
        $this->addSql('ALTER TABLE bible_reading_plan DROP FOREIGN KEY FK_99200DE8E7AEB3B2');
        $this->addSql('DROP TABLE bible_reading_plan');
    }
}
