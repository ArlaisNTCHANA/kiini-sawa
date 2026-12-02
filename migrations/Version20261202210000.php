<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Formule de fin des e-mails (02/12/2026, décision du fondateur) : « Avec vous sur le chemin, » devient « Donnez du
 * poids à ce qui compte vraiment, » partout (lettres d'Arlais, e-mails automatiques de l'équipe, signature de
 * l'Académie modifiable dans Admin › Textes du site). Seule la formule est remplacée : le reste d'un texte retouché
 * dans l'administration ne bouge pas.
 */
final class Version20261202210000 extends AbstractMigration
{
    private const OLD = 'Avec vous sur le chemin,';
    private const NEW = 'Donnez du poids à ce qui compte vraiment,';

    public function getDescription(): string
    {
        return 'Formule de fin des e-mails : « Donnez du poids à ce qui compte vraiment, »';
    }

    public function up(Schema $schema): void
    {
        $this->swap(self::OLD, self::NEW);
    }

    public function down(Schema $schema): void
    {
        $this->swap(self::NEW, self::OLD);
    }

    private function swap(string $from, string $to): void
    {
        $this->addSql('UPDATE email_automation SET body = REPLACE(body, ?, ?) WHERE body LIKE ?', [$from, $to, '%'.$from.'%']);
        $this->addSql('UPDATE site_text SET published = REPLACE(published, ?, ?), draft = REPLACE(draft, ?, ?) WHERE published LIKE ? OR draft LIKE ?', [$from, $to, $from, $to, '%'.$from.'%', '%'.$from.'%']);
    }
}
