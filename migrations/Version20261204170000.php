<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261204170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Admin › Utilisation : totaux par jour des rubriques ouvertes et des membres venus (sans donnée personnelle)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE daily_active (day DATE NOT NULL, members INT DEFAULT 0 NOT NULL, PRIMARY KEY (day)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE usage_count (day DATE NOT NULL, section VARCHAR(60) NOT NULL, hits INT DEFAULT 0 NOT NULL, PRIMARY KEY (day, section)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE daily_active');
        $this->addSql('DROP TABLE usage_count');
    }
}
