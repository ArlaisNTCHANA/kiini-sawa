<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Espace couple : les signaux envoyés au conjoint sont gardés pour le fil « Entre nous » (08/12/2026, choix C2).
 * Nouvelle table seulement : rien d'existant n'est modifié.
 */
final class Version20261208211329 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Espace couple : table couple_signal';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE couple_signal (id INT AUTO_INCREMENT NOT NULL, preset VARCHAR(40) NOT NULL, message LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, couple_id INT NOT NULL, sender_id INT DEFAULT NULL, INDEX IDX_ADB80925F66468CA (couple_id), INDEX IDX_ADB80925F624B39D (sender_id), INDEX idx_couple_signal_couple (couple_id, created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE couple_signal ADD CONSTRAINT FK_ADB80925F66468CA FOREIGN KEY (couple_id) REFERENCES couple (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE couple_signal ADD CONSTRAINT FK_ADB80925F624B39D FOREIGN KEY (sender_id) REFERENCES `user` (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE couple_signal DROP FOREIGN KEY FK_ADB80925F66468CA');
        $this->addSql('ALTER TABLE couple_signal DROP FOREIGN KEY FK_ADB80925F624B39D');
        $this->addSql('DROP TABLE couple_signal');
    }
}
