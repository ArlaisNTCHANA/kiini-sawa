<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261128093227 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Les e-mails : réglages, traces d\'envoi, e-mails automatiques de l\'administrateur';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE email_automation (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(120) NOT NULL, trigger_type VARCHAR(20) NOT NULL, days INT DEFAULT 1 NOT NULL, audience VARCHAR(20) NOT NULL, subject VARCHAR(255) NOT NULL, body LONGTEXT NOT NULL, button VARCHAR(80) DEFAULT NULL, button_path VARCHAR(255) DEFAULT NULL, enabled TINYINT DEFAULT 0 NOT NULL, activated_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE email_send (id INT AUTO_INCREMENT NOT NULL, email_key VARCHAR(60) NOT NULL, recipient VARCHAR(180) NOT NULL, automatic TINYINT DEFAULT 0 NOT NULL, sent_at DATETIME NOT NULL, INDEX idx_email_send_key_date (email_key, sent_at), INDEX idx_email_send_recipient_date (recipient, sent_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE email_setting (email_key VARCHAR(60) NOT NULL, enabled TINYINT DEFAULT 1 NOT NULL, subject VARCHAR(255) DEFAULT NULL, body LONGTEXT DEFAULT NULL, button VARCHAR(80) DEFAULT NULL, draft_subject VARCHAR(255) DEFAULT NULL, draft_body LONGTEXT DEFAULT NULL, draft_button VARCHAR(80) DEFAULT NULL, params JSON DEFAULT NULL, updated_at DATETIME NOT NULL, updated_by VARCHAR(180) DEFAULT NULL, PRIMARY KEY (email_key)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE email_automation');
        $this->addSql('DROP TABLE email_send');
        $this->addSql('DROP TABLE email_setting');
    }
}
