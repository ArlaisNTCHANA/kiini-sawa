<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261210052531 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tarifs : un prix mensuel en FCFA et des remises en pour cent (les remises de départ reprennent les prix actuels).';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_config ADD yearly_discount_pct DOUBLE PRECISION DEFAULT 32.7 NOT NULL, ADD duo_discount_pct DOUBLE PRECISION DEFAULT 25.2 NOT NULL, ADD org_seat_discount_pct DOUBLE PRECISION DEFAULT 61.9 NOT NULL, ADD org_pack25_pct DOUBLE PRECISION DEFAULT 10 NOT NULL, ADD org_pack50_pct DOUBLE PRECISION DEFAULT 15 NOT NULL, ADD org_pack100_pct DOUBLE PRECISION DEFAULT 25 NOT NULL, ADD org_pack250_pct DOUBLE PRECISION DEFAULT 35 NOT NULL');
        // Les remises de départ reprennent les prix FCFA déjà réglés, pour que les prix affichés changent le moins possible
        $this->addSql('UPDATE app_config SET yearly_discount_pct = ROUND(100 * (1 - pro_yearly_price_xaf / (12 * pro_monthly_price_xaf)), 1) WHERE pro_monthly_price_xaf > 0 AND pro_yearly_price_xaf > 0');
        $this->addSql('UPDATE app_config SET duo_discount_pct = ROUND(100 * (1 - duo_yearly_price_xaf / (2 * pro_yearly_price_xaf)), 1), org_seat_discount_pct = ROUND(100 * (1 - org_seat_yearly_price_xaf / pro_yearly_price_xaf), 1) WHERE pro_yearly_price_xaf > 0 AND duo_yearly_price_xaf > 0 AND org_seat_yearly_price_xaf > 0');
        $this->addSql('UPDATE app_config SET yearly_discount_pct = LEAST(GREATEST(yearly_discount_pct, 0), 90), duo_discount_pct = LEAST(GREATEST(duo_discount_pct, 0), 90), org_seat_discount_pct = LEAST(GREATEST(org_seat_discount_pct, 0), 90)');
        $this->addSql('ALTER TABLE app_config DROP pro_monthly_price, DROP pro_yearly_price, DROP pro_yearly_price_xaf, DROP org_seat_yearly_price_eur, DROP org_seat_yearly_price_xaf, DROP duo_yearly_price_eur, DROP duo_yearly_price_xaf');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE app_config ADD pro_monthly_price DOUBLE PRECISION DEFAULT 9.99 NOT NULL, ADD pro_yearly_price DOUBLE PRECISION DEFAULT 79.99 NOT NULL, ADD pro_yearly_price_xaf INT DEFAULT 52500 NOT NULL, ADD org_seat_yearly_price_eur DOUBLE PRECISION DEFAULT 30 NOT NULL, ADD org_seat_yearly_price_xaf INT DEFAULT 20000 NOT NULL, ADD duo_yearly_price_eur DOUBLE PRECISION DEFAULT 119.99 NOT NULL, ADD duo_yearly_price_xaf INT DEFAULT 78500 NOT NULL, DROP yearly_discount_pct, DROP duo_discount_pct, DROP org_seat_discount_pct, DROP org_pack25_pct, DROP org_pack50_pct, DROP org_pack100_pct, DROP org_pack250_pct');
    }
}
