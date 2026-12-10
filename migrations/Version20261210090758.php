<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210090758 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE INDEX idx_couple_item_couple_kind ON couple_item (couple_id, kind)');
        $this->addSql('CREATE INDEX idx_habit_log_habit_date ON habit_log (habit_id, date)');
        $this->addSql('CREATE INDEX idx_notification_user_read ON notification (user_id, `read`, created_at)');
        $this->addSql('CREATE INDEX idx_planner_task_user_date ON planner_task (user_id, date)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX idx_couple_item_couple_kind ON couple_item');
        $this->addSql('DROP INDEX idx_habit_log_habit_date ON habit_log');
        $this->addSql('DROP INDEX idx_notification_user_read ON notification');
        $this->addSql('DROP INDEX idx_planner_task_user_date ON planner_task');
    }
}
