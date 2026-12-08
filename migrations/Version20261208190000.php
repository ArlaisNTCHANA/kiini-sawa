<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Demandes de partage à une adresse sans compte, gardées jusqu'à l'inscription (08/12/2026, demande du fondateur).
 * Nouvelle table seulement : rien d'existant n'est modifié.
 */
final class Version20261208190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Partenaire de Redevabilité : table connection_invitation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE connection_invitation (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, created_at DATETIME NOT NULL, requester_id INT NOT NULL, INDEX IDX_23E72414ED442CF4 (requester_id), INDEX idx_connection_invitation_email (email), UNIQUE INDEX uniq_connection_invitation (requester_id, email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE connection_invitation ADD CONSTRAINT FK_CI_REQUESTER FOREIGN KEY (requester_id) REFERENCES `user` (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE connection_invitation DROP FOREIGN KEY FK_CI_REQUESTER');
        $this->addSql('DROP TABLE connection_invitation');
    }
}
