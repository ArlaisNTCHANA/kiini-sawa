<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209220643 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lot D : « Mes lectures » montrées à un Partenaire de Redevabilité (éteint au départ).';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE partner_follow_page ADD show_readings TINYINT DEFAULT 0 NOT NULL, ADD readings_shared_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE partner_follow_page DROP show_readings, DROP readings_shared_at');
    }
}
