<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Le livre, source unique, étape 3 (04/12/2026, accord du fondateur : « A, B et C OK ») : trois phrases du parcours
 * « Mon Plan de Vie » reprennent la version du livre relu. Seul un texte encore intact change.
 */
final class Version20261204210000 extends AbstractMigration
{
    private const CHANGES = [
        'Quand tu y es plongé, tu perds la notion du temps.' => 'Quand tu t\'y plonges, tu perds la notion du temps.',
        'Ce que tu as appris à faire et ce pour quoi tu es fait sont deux choses différentes.' => 'Ce que tu as appris à faire et ce pour quoi tu existes sont deux choses différentes.',
        'Une précision : ne cherche pas à t\'étiqueter seul.' => 'Une précision : ne cherche pas à t\'étiqueter sans l\'avis des autres.',
    ];

    public function getDescription(): string
    {
        return 'Parcours « Mon Plan de Vie » : trois phrases alignées sur le livre relu';
    }

    public function up(Schema $schema): void
    {
        foreach (self::CHANGES as $old => $new) {
            $this->addSql('UPDATE academy_lesson SET content_markdown = REPLACE(content_markdown, ?, ?) WHERE content_markdown LIKE ?', [$old, $new, '%'.addcslashes($old, '%_\\').'%']);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::CHANGES as $old => $new) {
            $this->addSql('UPDATE academy_lesson SET content_markdown = REPLACE(content_markdown, ?, ?) WHERE content_markdown LIKE ?', [$new, $old, '%'.addcslashes($new, '%_\\').'%']);
        }
    }
}
