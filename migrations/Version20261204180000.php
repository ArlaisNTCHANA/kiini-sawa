<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lettres d'Arlais (04/12/2026, choix du fondateur : « 1A, 2 et 4 OK »).
 *
 * 1. Anniversaire : le vœu d'Arlais remplace le passage « [À ÉCRIRE… » (Philippiens 1.6, Segond mot pour mot), puis la
 *    lettre est activée à partir d'aujourd'hui. Seul un texte encore intact change ; pas d'activation sur la base de
 *    test (suffixe « _test »).
 * 2. Bienvenue : une phrase sur l'offre PRO après la liste des fonctionnalités (vraie quels que soient les réglages : le
 *    Plan de Vie n'est jamais réservé à l'offre PRO).
 */
final class Version20261204180000 extends AbstractMigration
{
    private const BIRTHDAY_OLD = 'Joyeux anniversaire ! [À ÉCRIRE PAR ARLAIS : un vœu personnel, une bénédiction ou un verset que vous aimez offrir.]';
    private const BIRTHDAY_NEW = 'Joyeux anniversaire ! Une année de plus, c\'est une année de plus pour découvrir ce que Dieu a déposé en vous. « Je suis persuadé que celui qui a commencé en vous cette bonne œuvre la rendra parfaite pour le jour de Jésus-Christ » (Philippiens 1.6).';

    private const WELCOME_OLD = "– et bien d'autres choses encore.\n\nNe cherchez pas";
    private const WELCOME_NEW = "– et bien d'autres choses encore.\n\nLe Plan de Vie est gratuit. D'autres outils font partie de l'offre PRO : l'application vous le signale quand vous y arrivez.\n\nNe cherchez pas";

    public function getDescription(): string
    {
        return "Lettres d'Arlais : vœu d'anniversaire (et activation), phrase sur l'offre PRO dans la bienvenue";
    }

    public function up(Schema $schema): void
    {
        $now = date('Y-m-d H:i:s');
        $this->addSql("UPDATE email_automation SET body = REPLACE(body, ?, ?), updated_at = ? WHERE sender = 'fondateur' AND trigger_type = 'BIRTHDAY' AND body LIKE ?",
            [self::BIRTHDAY_OLD, self::BIRTHDAY_NEW, $now, '%'.self::BIRTHDAY_OLD.'%']);
        $this->addSql("UPDATE email_automation SET body = REPLACE(body, ?, ?), updated_at = ? WHERE sender = 'fondateur' AND trigger_type = 'SIGNUP' AND days = 1 AND body LIKE ? AND body NOT LIKE ?",
            [self::WELCOME_OLD, self::WELCOME_NEW, $now, '%'.self::WELCOME_OLD.'%', '%offre PRO%']);

        if (!str_ends_with((string) $this->connection->getDatabase(), '_test')) {
            $this->addSql("UPDATE email_automation SET enabled = 1, activated_at = ?, updated_at = ? WHERE sender = 'fondateur' AND trigger_type = 'BIRTHDAY' AND body NOT LIKE ? AND subject NOT LIKE ?",
                [$now, $now, '%[À ÉCRIRE%', '%[À ÉCRIRE%']);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE email_automation SET body = REPLACE(body, ?, ?) WHERE sender = 'fondateur' AND trigger_type = 'BIRTHDAY'", [self::BIRTHDAY_NEW, self::BIRTHDAY_OLD]);
        $this->addSql("UPDATE email_automation SET body = REPLACE(body, ?, ?) WHERE sender = 'fondateur' AND trigger_type = 'SIGNUP' AND days = 1", [self::WELCOME_NEW, self::WELCOME_OLD]);
    }
}
