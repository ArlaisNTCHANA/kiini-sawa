<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Consignes Orange Money (04/12/2026, demande du fondateur : « Tu peux coller »). Écrites seulement si le champ
 * Mobile Money d'Admin › Réglages de l'application est vide : un texte déjà saisi par le fondateur n'est jamais remplacé.
 * Pas sur la base de test (suffixe « _test ») : les tests règlent eux-mêmes les consignes.
 */
final class Version20261204160000 extends AbstractMigration
{
    private const TEXT = "Orange Money : +237 699 44 46 15, au nom de OUNTCHA.\nEnvoyez le montant de votre formule, puis gardez le SMS de confirmation : son numéro de transaction et une capture vous seront demandés à l'étape suivante.";

    public function getDescription(): string
    {
        return 'Paiement manuel : consignes Orange Money (si le champ est vide)';
    }

    public function up(Schema $schema): void
    {
        if (str_ends_with((string) $this->connection->getDatabase(), '_test')) {
            return;
        }
        $this->addSql("UPDATE app_config SET mobile_money_instructions = ? WHERE id = 'default' AND (mobile_money_instructions IS NULL OR TRIM(mobile_money_instructions) = '')", [self::TEXT]);
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE app_config SET mobile_money_instructions = NULL WHERE id = 'default' AND mobile_money_instructions = ?", [self::TEXT]);
    }
}
