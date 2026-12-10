<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210080545 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sujets « À aborder » au Salon du couple (RFC-003, lot R2) : table couple_topic';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE couple_topic (id INT AUTO_INCREMENT NOT NULL, text VARCHAR(300) NOT NULL, source VARCHAR(20) DEFAULT NULL, created_at DATETIME NOT NULL, done_at DATETIME DEFAULT NULL, couple_id INT NOT NULL, added_by_id INT DEFAULT NULL, INDEX IDX_FF86D2F2F66468CA (couple_id), INDEX IDX_FF86D2F255B127A4 (added_by_id), INDEX idx_couple_topic_couple (couple_id, done_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE couple_topic ADD CONSTRAINT FK_FF86D2F2F66468CA FOREIGN KEY (couple_id) REFERENCES couple (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE couple_topic ADD CONSTRAINT FK_FF86D2F255B127A4 FOREIGN KEY (added_by_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE couple_topic DROP FOREIGN KEY FK_FF86D2F2F66468CA');
        $this->addSql('ALTER TABLE couple_topic DROP FOREIGN KEY FK_FF86D2F255B127A4');
        $this->addSql('DROP TABLE couple_topic');
    }
}
