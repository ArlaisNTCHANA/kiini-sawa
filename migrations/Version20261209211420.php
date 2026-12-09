<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261209211420 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Page de suivi du Partenaire de Redevabilité sans compte (lot D0) : un lien permanent par personne et par partenaire.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE partner_follow_page (id INT AUTO_INCREMENT NOT NULL, partner_email VARCHAR(180) NOT NULL, token VARCHAR(48) NOT NULL, created_at DATETIME NOT NULL, renewed_at DATETIME DEFAULT NULL, owner_id INT NOT NULL, UNIQUE INDEX UNIQ_63BEF3335F37A13B (token), INDEX IDX_63BEF3337E3C61F9 (owner_id), UNIQUE INDEX uniq_partner_follow_owner_email (owner_id, partner_email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE partner_follow_page ADD CONSTRAINT FK_63BEF3337E3C61F9 FOREIGN KEY (owner_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE partner_follow_page DROP FOREIGN KEY FK_63BEF3337E3C61F9');
        $this->addSql('DROP TABLE partner_follow_page');
    }
}
