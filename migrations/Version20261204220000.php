<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * But d'attente (04/12/2026, accord du fondateur : « On suit tes reco ») : la phrase proposée prend sa nouvelle
 * formulation (« But de Dieu », « soutien et valeur », « qu'Il place sur mon chemin »). Seul le texte d'origine change :
 * une phrase réécrite dans Admin › Réglages reste telle quelle.
 */
final class Version20261204220000 extends AbstractMigration
{
    private const OLD = 'En attendant de discerner plus clairement le but de Dieu pour ma vie, je choisis de faire fructifier fidèlement les capacités qu’Il m’a déjà confiées afin d’apporter soutien, valeur et impact positif aux personnes placées sur mon chemin';
    private const NEW = 'En attendant de discerner plus clairement le But de Dieu pour ma vie, je choisis de faire fructifier fidèlement les capacités qu’Il m’a déjà confiées, afin d’apporter soutien et valeur aux personnes qu’Il place sur mon chemin.';

    public function getDescription(): string
    {
        return 'But d\'attente : nouvelle formulation de la phrase proposée (texte d\'origine seulement)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE app_config SET default_purpose_statement = ? WHERE TRIM(TRAILING \'.\' FROM TRIM(default_purpose_statement)) = ?', [self::NEW, self::OLD]);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE app_config SET default_purpose_statement = ? WHERE default_purpose_statement = ?', [self::OLD, self::NEW]);
    }
}
