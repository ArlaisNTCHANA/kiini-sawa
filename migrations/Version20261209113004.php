<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209113004 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mes livres : pages, page en cours, rituel de lecture, partage en couple (09/12/2026)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE book ADD page_count SMALLINT DEFAULT NULL, ADD current_page SMALLINT DEFAULT NULL, ADD progress_at DATETIME DEFAULT NULL, ADD shared_with_couple TINYINT DEFAULT 0 NOT NULL, ADD reading_habit_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE book ADD CONSTRAINT FK_CBE5A331B159EE02 FOREIGN KEY (reading_habit_id) REFERENCES habit (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_CBE5A331B159EE02 ON book (reading_habit_id)');
        $this->addSql('ALTER TABLE book_reference ADD page_count SMALLINT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE book DROP FOREIGN KEY FK_CBE5A331B159EE02');
        $this->addSql('DROP INDEX IDX_CBE5A331B159EE02 ON book');
        $this->addSql('ALTER TABLE book DROP page_count, DROP current_page, DROP progress_at, DROP shared_with_couple, DROP reading_habit_id');
        $this->addSql('ALTER TABLE book_reference DROP page_count');
    }
}
