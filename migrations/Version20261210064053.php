<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210064053 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Couple : date d\'exaucement des intentions, auteur et prochain rendez-vous de la revue hors des réponses';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE couple_item ADD answered_at DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE couple_review ADD next_date DATE DEFAULT NULL, ADD updated_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE couple_review ADD CONSTRAINT FK_A0F71D16896DBBDE FOREIGN KEY (updated_by_id) REFERENCES `user` (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_A0F71D16896DBBDE ON couple_review (updated_by_id)');
        // Mur des grâces : la date affichée jusqu'ici était celle du dernier « Prié aujourd'hui »
        $this->addSql("UPDATE couple_item SET answered_at = lived_at WHERE kind = 'INTENTION' AND category = 'ANSWERED'");
        // Revue : sortir les deux clés techniques rangées dans les réponses (10/12/2026)
        $this->addSql("UPDATE couple_review SET next_date = JSON_UNQUOTE(JSON_EXTRACT(answers, '$.nextDate')) WHERE JSON_UNQUOTE(JSON_EXTRACT(answers, '$.nextDate')) REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$'");
        $this->addSql("UPDATE couple_review SET answers = JSON_REMOVE(answers, '$.nextDate') WHERE JSON_EXTRACT(answers, '$.nextDate') IS NOT NULL");
        $this->addSql("UPDATE couple_review SET answers = JSON_REMOVE(answers, '$.\"_updatedBy\"') WHERE JSON_EXTRACT(answers, '$.\"_updatedBy\"') IS NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE couple_item DROP answered_at');
        $this->addSql('ALTER TABLE couple_review DROP FOREIGN KEY FK_A0F71D16896DBBDE');
        $this->addSql('DROP INDEX IDX_A0F71D16896DBBDE ON couple_review');
        $this->addSql('ALTER TABLE couple_review DROP next_date, DROP updated_by_id');
    }
}
