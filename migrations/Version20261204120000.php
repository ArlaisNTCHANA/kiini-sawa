<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lettres d'Arlais (04/12/2026, décision du fondateur : « Corriger les lettres du fondateur ; et publier »).
 *
 * 1. Textes : lettre « 30 jours de rituels » (trente jours distincts, pas trente coches), lettres « 45 jours sans
 *    visite » et « Un an » justes aussi pour qui n'a encore rien écrit. Seuls les textes laissés intacts changent.
 * 2. Publication : les lettres en pause sont activées, sauf celles qui gardent un passage « [À ÉCRIRE… » (la lettre
 *    d'anniversaire attend le vœu d'Arlais). L'activation repart d'aujourd'hui : rien n'est envoyé pour le passé.
 *    Pas d'activation sur la base de test (suffixe « _test ») : les tests gardent des brouillons en pause.
 */
final class Version20261204120000 extends AbstractMigration
{
    private const END = "\n\nDonnez du poids à ce qui compte vraiment,";

    private const RITUALS_OLD = 'Vous venez de cocher vos rituels pour la trentième fois.';
    private const RITUALS_NEW = 'Cela fait maintenant trente jours que vous cochez vos rituels.';

    private const AWAY_OLD = "Bonjour {prénom},\n\nJe ne vous écrirai plus après ce message, promis. Je voulais simplement vous dire que tout ce que vous avez écrit est toujours là : votre raison d'être, vos valeurs, vos plans.\n\nLe jour où vous voudrez reprendre, vous ne repartirez pas de zéro.".self::END;
    private const AWAY_NEW = "Bonjour {prénom},\n\nJe ne vous écrirai plus après ce message, promis.\n\nSi vous avez commencé à écrire votre raison d'être, vos valeurs ou vos plans, tout est toujours là : le jour où vous voudrez reprendre, vous ne repartirez pas de zéro.\n\nEt si vous n'avez pas encore commencé, il n'est pas trop tard. Quelques phrases sur votre raison d'être suffisent pour poser la première pierre.".self::END;

    private const YEAR_OLD = "Bonjour {prénom},\n\nIl y a un an, vous ouvriez votre compte KIINI SAWA. Merci de m'avoir fait confiance.\n\nPrenez un moment pour regarder le chemin : relisez votre raison d'être, vos plans, quelques pages de votre journal. Qu'est-ce qui a changé ? Qu'est-ce que vous voulez pour l'année qui vient ?\n\nSi vous avez envie de me le raconter, répondez à ce message.\n\nDans vos prières, si vous rendez grâce à Dieu pour KIINI SAWA, ne manquez pas de bénir le Seigneur pour mon épouse également, Laprincesse.".self::END;
    private const YEAR_NEW = "Bonjour {prénom},\n\nIl y a un an, vous ouvriez votre compte KIINI SAWA. Merci de m'avoir fait confiance.\n\nQue vous ayez beaucoup avancé ou seulement fait quelques pas, prenez un moment pour regarder le chemin. Qu'est-ce qui a changé en vous cette année ? Qu'est-ce que vous voulez pour l'année qui vient ?\n\nSi vous avez envie de me le raconter, répondez à ce message.\n\nDans vos prières, si vous rendez grâce à Dieu pour KIINI SAWA, ne manquez pas de bénir le Seigneur pour mon épouse également, Laprincesse.".self::END;

    public function getDescription(): string
    {
        return "Lettres d'Arlais : textes 30 jours, 45 jours et Un an corrigés ; lettres prêtes activées";
    }

    public function up(Schema $schema): void
    {
        $now = date('Y-m-d H:i:s');
        $this->addSql("UPDATE email_automation SET body = REPLACE(body, ?, ?), updated_at = ? WHERE sender = 'fondateur' AND trigger_type = 'RITUALS_30' AND body LIKE ?", [self::RITUALS_OLD, self::RITUALS_NEW, $now, '%'.self::RITUALS_OLD.'%']);
        $this->addSql("UPDATE email_automation SET body = ?, updated_at = ? WHERE sender = 'fondateur' AND trigger_type = 'INACTIVE' AND days = 45 AND body = ?", [self::AWAY_NEW, $now, self::AWAY_OLD]);
        $this->addSql("UPDATE email_automation SET body = ?, updated_at = ? WHERE sender = 'fondateur' AND trigger_type = 'SIGNUP' AND days = 365 AND body = ?", [self::YEAR_NEW, $now, self::YEAR_OLD]);

        if (!str_ends_with((string) $this->connection->getDatabase(), '_test')) {
            $this->addSql("UPDATE email_automation SET enabled = 1, activated_at = ?, updated_at = ? WHERE sender = 'fondateur' AND enabled = 0 AND body NOT LIKE ? AND subject NOT LIKE ?", [$now, $now, '%[À ÉCRIRE%', '%[À ÉCRIRE%']);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE email_automation SET body = REPLACE(body, ?, ?) WHERE sender = 'fondateur' AND trigger_type = 'RITUALS_30'", [self::RITUALS_NEW, self::RITUALS_OLD]);
        $this->addSql("UPDATE email_automation SET body = ? WHERE sender = 'fondateur' AND trigger_type = 'INACTIVE' AND days = 45 AND body = ?", [self::AWAY_OLD, self::AWAY_NEW]);
        $this->addSql("UPDATE email_automation SET body = ? WHERE sender = 'fondateur' AND trigger_type = 'SIGNUP' AND days = 365 AND body = ?", [self::YEAR_OLD, self::YEAR_NEW]);
    }
}
