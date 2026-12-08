<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * « Mes livres » (08/12/2026, accord du fondateur) : bibliothèque personnelle, étiquettes, notes et citations,
 * actions tirées d'une lecture et reliées aux six plans, fiches ISBN gardées (bases ouvertes, sans donnée personnelle).
 * Nouvelles tables seulement : rien d'existant n'est modifié.
 */
final class Version20261208160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mes livres : tables book, book_tag, book_tag_link, book_note, book_action, book_reference';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE book_reference (isbn VARCHAR(13) NOT NULL, found TINYINT NOT NULL, title VARCHAR(255) DEFAULT NULL, author VARCHAR(255) DEFAULT NULL, publisher VARCHAR(255) DEFAULT NULL, pub_year INT DEFAULT NULL, cover VARCHAR(40) DEFAULT NULL, source VARCHAR(15) DEFAULT NULL, fetched_at DATETIME NOT NULL, PRIMARY KEY (isbn)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE book (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, author VARCHAR(255) DEFAULT NULL, isbn VARCHAR(13) DEFAULT NULL, publisher VARCHAR(255) DEFAULT NULL, pub_year SMALLINT DEFAULT NULL, cover VARCHAR(40) DEFAULT NULL, summary LONGTEXT DEFAULT NULL, status VARCHAR(12) NOT NULL, rating SMALLINT DEFAULT NULL, started_at DATETIME DEFAULT NULL, finished_at DATETIME DEFAULT NULL, learned LONGTEXT DEFAULT NULL, will_do LONGTEXT DEFAULT NULL, pass_on LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, user_id INT NOT NULL, INDEX IDX_CBE5A331A76ED395 (user_id), INDEX idx_book_user_status (user_id, status), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE book_tag (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(60) NOT NULL, user_id INT NOT NULL, INDEX IDX_F2F4CE15A76ED395 (user_id), UNIQUE INDEX uniq_book_tag_user_name (user_id, name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE book_tag_link (book_id INT NOT NULL, book_tag_id INT NOT NULL, INDEX IDX_C15C301E16A2B381 (book_id), INDEX IDX_C15C301E9305689C (book_tag_id), PRIMARY KEY (book_id, book_tag_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE book_note (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(8) NOT NULL, content LONGTEXT NOT NULL, page VARCHAR(20) DEFAULT NULL, comment LONGTEXT DEFAULT NULL, bible_ref VARCHAR(40) DEFAULT NULL, created_at DATETIME NOT NULL, book_id INT NOT NULL, INDEX IDX_D620B11C16A2B381 (book_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE book_action (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(255) NOT NULL, plan VARCHAR(15) NOT NULL, goal_link VARCHAR(30) DEFAULT NULL, goal_label VARCHAR(255) DEFAULT NULL, done_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, book_id INT NOT NULL, source_id INT DEFAULT NULL, habit_id INT DEFAULT NULL, planner_task_id INT DEFAULT NULL, INDEX IDX_6E1B871F16A2B381 (book_id), INDEX IDX_6E1B871F953C1C61 (source_id), INDEX IDX_6E1B871FE7AEB3B2 (habit_id), INDEX IDX_6E1B871F1244DD49 (planner_task_id), INDEX idx_book_action_plan (plan), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE book ADD CONSTRAINT FK_CBE5A331A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE book_tag ADD CONSTRAINT FK_F2F4CE15A76ED395 FOREIGN KEY (user_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE book_tag_link ADD CONSTRAINT FK_C15C301E16A2B381 FOREIGN KEY (book_id) REFERENCES book (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE book_tag_link ADD CONSTRAINT FK_C15C301E9305689C FOREIGN KEY (book_tag_id) REFERENCES book_tag (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE book_note ADD CONSTRAINT FK_D620B11C16A2B381 FOREIGN KEY (book_id) REFERENCES book (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE book_action ADD CONSTRAINT FK_6E1B871F16A2B381 FOREIGN KEY (book_id) REFERENCES book (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE book_action ADD CONSTRAINT FK_6E1B871F953C1C61 FOREIGN KEY (source_id) REFERENCES book_note (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE book_action ADD CONSTRAINT FK_6E1B871FE7AEB3B2 FOREIGN KEY (habit_id) REFERENCES habit (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE book_action ADD CONSTRAINT FK_6E1B871F1244DD49 FOREIGN KEY (planner_task_id) REFERENCES planner_task (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE book_action');
        $this->addSql('DROP TABLE book_note');
        $this->addSql('DROP TABLE book_tag_link');
        $this->addSql('DROP TABLE book_tag');
        $this->addSql('DROP TABLE book');
        $this->addSql('DROP TABLE book_reference');
    }
}
