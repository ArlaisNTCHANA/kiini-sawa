<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202070927 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'La Bible : surlignages, titre des notes';
    }

    public function up(Schema $schema): void
    {
        // La Bible, design lot 1 (02/12/2026) : versets surlignés, titre des notes du journal
        $this->addSql('CREATE TABLE bible_highlight (id INT AUTO_INCREMENT NOT NULL, book VARCHAR(3) NOT NULL, chapter SMALLINT NOT NULL, verse SMALLINT NOT NULL, color VARCHAR(10) NOT NULL, updated_at DATETIME NOT NULL, user_id INT NOT NULL, INDEX IDX_1A1AE245A76ED395 (user_id), INDEX idx_bible_highlight_chapter (user_id, book, chapter), UNIQUE INDEX uniq_bible_highlight_verse (user_id, book, chapter, verse), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE bible_highlight ADD CONSTRAINT FK_1A1AE245A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reflection_note ADD title VARCHAR(160) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE bible_highlight DROP FOREIGN KEY FK_1A1AE245A76ED395');
        $this->addSql('DROP TABLE bible_highlight');
        $this->addSql('ALTER TABLE reflection_note DROP title');
    }
}
