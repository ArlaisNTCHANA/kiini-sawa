<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261128211203 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Couple : « Nos rêves à deux » (voyages, expériences, souvenirs)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE couple_item ADD place VARCHAR(255) DEFAULT NULL, ADD dream_period VARCHAR(80) DEFAULT NULL, ADD budget VARCHAR(80) DEFAULT NULL, ADD memory LONGTEXT DEFAULT NULL, ADD lived_at DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE couple_item DROP place, DROP dream_period, DROP budget, DROP memory, DROP lived_at');
    }
}
