<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210075314 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Regard du conjoint (RFC-003) : table couple_partner_view';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE couple_partner_view (id INT AUTO_INCREMENT NOT NULL, kind VARCHAR(10) NOT NULL, answers JSON NOT NULL, scores JSON DEFAULT NULL, created_at DATETIME NOT NULL, completed_at DATETIME DEFAULT NULL, couple_id INT NOT NULL, rater_id INT NOT NULL, subject_id INT NOT NULL, INDEX IDX_B84999DAF66468CA (couple_id), INDEX IDX_B84999DA3FC1CD0A (rater_id), INDEX IDX_B84999DA23EDC87 (subject_id), INDEX idx_partner_view_rater (couple_id, rater_id, created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE couple_partner_view ADD CONSTRAINT FK_B84999DAF66468CA FOREIGN KEY (couple_id) REFERENCES couple (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE couple_partner_view ADD CONSTRAINT FK_B84999DA3FC1CD0A FOREIGN KEY (rater_id) REFERENCES `user` (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE couple_partner_view ADD CONSTRAINT FK_B84999DA23EDC87 FOREIGN KEY (subject_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE couple_partner_view DROP FOREIGN KEY FK_B84999DAF66468CA');
        $this->addSql('ALTER TABLE couple_partner_view DROP FOREIGN KEY FK_B84999DA3FC1CD0A');
        $this->addSql('ALTER TABLE couple_partner_view DROP FOREIGN KEY FK_B84999DA23EDC87');
        $this->addSql('DROP TABLE couple_partner_view');
    }
}
