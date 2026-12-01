<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201233231 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'La Bible, lot 2 : passage d\'origine des notes, tâches, rituels et actions';
    }

    public function up(Schema $schema): void
    {
        // La Bible, lot 2 (01/12/2026) : passage d'origine d'une note du journal, d'une tâche, d'un rituel, d'une action
        $this->addSql('ALTER TABLE growth_action ADD bible_ref VARCHAR(40) DEFAULT NULL');
        $this->addSql('ALTER TABLE habit ADD bible_ref VARCHAR(40) DEFAULT NULL');
        $this->addSql('ALTER TABLE planner_task ADD bible_ref VARCHAR(40) DEFAULT NULL');
        $this->addSql('ALTER TABLE reflection_note ADD bible_ref VARCHAR(40) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE growth_action DROP bible_ref');
        $this->addSql('ALTER TABLE habit DROP bible_ref');
        $this->addSql('ALTER TABLE planner_task DROP bible_ref');
        $this->addSql('ALTER TABLE reflection_note DROP bible_ref');
    }
}
