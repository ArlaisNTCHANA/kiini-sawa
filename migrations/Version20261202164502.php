<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202164502 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lettres du fondateur : expéditeur, dates de jalons';
    }

    public function up(Schema $schema): void
    {
        // Lettres du fondateur (02/12/2026) : expéditeur d'un e-mail automatique, dates de jalons
        $this->addSql('ALTER TABLE email_automation ADD sender VARCHAR(20) DEFAULT \'equipe\' NOT NULL');
        $this->addSql('ALTER TABLE journey_progress ADD finished_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE `user` ADD foundations_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE email_automation DROP sender');
        $this->addSql('ALTER TABLE journey_progress DROP finished_at');
        $this->addSql('ALTER TABLE `user` DROP foundations_at');
    }
}
