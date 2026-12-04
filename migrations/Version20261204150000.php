<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lettres d'Arlais, relecture « tout doit être vrai » (04/12/2026, validée par le fondateur : « 1 à 6 OK »).
 * Seule la phrase visée est remplacée (REPLACE) : une lettre retouchée ailleurs dans l'administration garde le reste.
 */
final class Version20261204150000 extends AbstractMigration
{
    /** [déclencheur, ancien, nouveau] */
    private const BODY = [
        ['JOURNEY_DONE', 'Treize semaines. Vous avez lu, écrit, revu vos plans, semaine après semaine. Je voulais vous le dire moi-même : bravo.', 'Treize semaines. Vous avez suivi le parcours jusqu\'au bout. Je voulais vous le dire moi-même : bravo.'],
        ['FEEDBACK_3', 'Trois personnes ont pris le temps de vous dire ce qu\'elles voient en vous. C\'est précieux.', 'Trois réponses sont arrivées. Des personnes ont pris le temps de vous dire ce qu\'elles voient en vous. C\'est précieux.'],
        ['READING_PLAN_DONE', 'Jour après jour, vous avez laissé la Parole vous parler.', 'Passage après passage, vous avez laissé la Parole vous parler.'],
        ['INACTIVE', 'Je ne vous écrirai plus après ce message, promis.', 'Je ne vous écrirai plus après ce message, sauf si vous revenez sur KIINI SAWA.'],
        ['BIRTHDAY', 'ce pour quoi vous avez été créé.', 'ce pour quoi vous existez.'],
        ['SIGNUP', 'Dans vos prières, si vous rendez grâce à Dieu pour KIINI SAWA, ne manquez pas de bénir le Seigneur pour mon épouse également, Laprincesse.', 'Si vous rendez grâce à Dieu pour KIINI SAWA, bénissez-le aussi pour mon épouse, Laprincesse.'],
    ];

    private const SUBJECT = ['FEEDBACK_3', 'Vos proches vous ont répondu', 'Trois réponses à votre demande de feedback'];

    public function getDescription(): string
    {
        return "Lettres d'Arlais : six phrases rendues exactes";
    }

    public function up(Schema $schema): void
    {
        $this->swap(false);
    }

    public function down(Schema $schema): void
    {
        $this->swap(true);
    }

    private function swap(bool $back): void
    {
        $now = date('Y-m-d H:i:s');
        foreach (self::BODY as [$trigger, $old, $new]) {
            [$from, $to] = $back ? [$new, $old] : [$old, $new];
            $this->addSql("UPDATE email_automation SET body = REPLACE(body, ?, ?), updated_at = ? WHERE sender = 'fondateur' AND trigger_type = ? AND body LIKE ?", [$from, $to, $now, $trigger, '%'.$from.'%']);
        }
        [$trigger, $old, $new] = self::SUBJECT;
        [$from, $to] = $back ? [$new, $old] : [$old, $new];
        $this->addSql("UPDATE email_automation SET subject = ?, updated_at = ? WHERE sender = 'fondateur' AND trigger_type = ? AND subject = ?", [$to, $now, $trigger, $from]);
    }
}
