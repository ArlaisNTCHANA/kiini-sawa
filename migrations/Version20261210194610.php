<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210194610 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Paiement en ligne (SasPay) : identifiant de la session de paiement sur chaque transaction';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE transaction ADD provider_reference VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_723705D1773D51A1 ON transaction (provider_reference)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_723705D1773D51A1 ON transaction');
        $this->addSql('ALTER TABLE transaction DROP provider_reference');
    }
}
