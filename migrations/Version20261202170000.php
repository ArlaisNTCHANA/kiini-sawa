<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lettres du fondateur (02/12/2026) : dix brouillons d'e-mails automatiques signés Arlais NTCHANA, créés EN PAUSE.
 * Le fondateur les relit, les réécrit avec ses mots (les passages entre crochets sont à écrire par lui), s'envoie un
 * essai, puis les active un par un dans Admin › Réglages › Les e-mails. Rien ne part tant qu'ils sont en pause.
 */
final class Version20261202170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lettres du fondateur : dix brouillons en pause';
    }

    public function up(Schema $schema): void
    {
        $now = date('Y-m-d H:i:s');
        foreach (self::LETTERS as [$name, $trigger, $days, $subject, $body, $button, $path]) {
            $this->addSql(
                'INSERT INTO email_automation (name, sender, trigger_type, days, audience, subject, body, button, button_path, enabled, activated_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NULL, ?, ?)',
                [$name, 'fondateur', $trigger, $days, 'ALL', $subject, $body, $button, $path, $now, $now],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM email_automation WHERE sender = 'fondateur' AND enabled = 0 AND name LIKE 'Lettre d''Arlais%'");
    }

    private const LETTERS = [
        ["Lettre d'Arlais : bienvenue (je me présente)", 'SIGNUP', 1, 'Un mot de ma part, {prénom}',
            "Bonjour {prénom},\n\nJe m'appelle Arlais. Avec KIINI SAWA, j'ai voulu mettre entre vos mains ce que j'ai appris en cherchant moi-même à vivre une vie qui compte.\n\n[À ÉCRIRE PAR ARLAIS : en deux ou trois phrases, qui vous êtes, ce qui vous a mené à écrire le livre KIINI et à créer KIINI SAWA.]\n\nNe cherchez pas à tout faire dès aujourd'hui. Commencez par l'Être : votre raison d'être, vos valeurs. Le reste suivra.\n\nSi vous avez une question, ou simplement envie de me dire où vous en êtes, répondez à ce message. Je lis les réponses.\n\nAvec vous sur le chemin,",
            'Poser mes fondations', '/dashboard'],
        ["Lettre d'Arlais : fondations posées", 'FOUNDATIONS', 0, 'Vous avez posé vos fondations',
            "Bonjour {prénom},\n\nVous avez écrit votre raison d'être, vos valeurs et un premier objectif. Beaucoup de gens passent des années sans prendre ce temps-là.\n\nRelisez-les dans quelques jours, à tête reposée. S'il faut changer un mot, changez-le : ce sont vos fondations, elles peuvent mûrir.\n\nAvec vous sur le chemin,",
            'Voir mon Plan de Vie', '/plan-de-vie'],
        ["Lettre d'Arlais : 30 jours de rituels", 'RITUALS_30', 0, 'Trente jours, {prénom}',
            "Bonjour {prénom},\n\nVous venez de cocher vos rituels pour la trentième fois. Ce n'est pas un détail : c'est comme ça qu'une habitude prend racine.\n\nLes jours où vous n'y arriverez pas viendront. Ce jour-là, ne recommencez pas à zéro dans votre tête : reprenez simplement le lendemain.\n\nAvec vous sur le chemin,",
            'Mes rituels', '/mes-plans/rituels'],
        ["Lettre d'Arlais : parcours de 90 jours terminé", 'JOURNEY_DONE', 0, 'Les 90 jours sont derrière vous',
            "Bonjour {prénom},\n\nTreize semaines. Vous avez lu, écrit, revu vos plans, semaine après semaine. Je voulais vous le dire moi-même : bravo.\n\nPrenez une heure cette semaine pour relire votre Plan de Vie depuis le début et noter ce qui a changé en vous. C'est souvent là qu'on mesure le chemin.\n\nAvec vous sur le chemin,",
            'Relire mon Plan de Vie', '/plan-de-vie'],
        ["Lettre d'Arlais : trois regards reçus", 'FEEDBACK_3', 0, 'Vos proches vous ont répondu',
            "Bonjour {prénom},\n\nTrois personnes ont pris le temps de vous dire ce qu'elles voient en vous. C'est précieux.\n\nLisez leurs réponses lentement. Gardez ce qui vous encourage, et regardez avec douceur ce qui vous surprend : c'est souvent là que se cache un pas à faire.\n\nAvec vous sur le chemin,",
            'Lire leurs réponses', '/mes-tests/feedback'],
        ["Lettre d'Arlais : plan de lecture terminé", 'READING_PLAN_DONE', 0, 'Votre plan de lecture est terminé',
            "Bonjour {prénom},\n\nVotre plan de lecture est terminé. Jour après jour, vous avez laissé la Parole vous parler.\n\nQuel passage vous a le plus marqué ? Notez-le dans votre journal, ou répondez-moi : j'aime savoir ce que la Bible dit à ceux qui la lisent avec KIINI SAWA.\n\nAvec vous sur le chemin,",
            'Choisir un autre plan', '/bible/plans'],
        ["Lettre d'Arlais : on ne vous a pas vu depuis 14 jours", 'INACTIVE', 14, 'Je pense à vous, {prénom}',
            "Bonjour {prénom},\n\nCela fait deux semaines sans visite sur KIINI SAWA. Ce n'est pas un reproche : la vie a ses saisons, et certaines sont lourdes.\n\nLe jour venu, reprenez par une seule chose : un rituel, une note dans votre journal. Reprendre, c'est déjà avancer.\n\nEt si quelque chose vous a freiné dans l'application, dites-le-moi en répondant à ce message.\n\nAvec vous sur le chemin,",
            'Revenir doucement', '/dashboard'],
        ["Lettre d'Arlais : 45 jours sans visite", 'INACTIVE', 45, 'Votre place est toujours là',
            "Bonjour {prénom},\n\nJe ne vous écrirai plus après ce message, promis. Je voulais simplement vous dire que tout ce que vous avez écrit est toujours là : votre raison d'être, vos valeurs, vos plans.\n\nLe jour où vous voudrez reprendre, vous ne repartirez pas de zéro.\n\nAvec vous sur le chemin,",
            'Retrouver mes plans', '/dashboard'],
        ["Lettre d'Arlais : anniversaire", 'BIRTHDAY', 0, 'Joyeux anniversaire, {prénom}',
            "Bonjour {prénom},\n\nJoyeux anniversaire ! [À ÉCRIRE PAR ARLAIS : un vœu personnel, une bénédiction ou un verset que vous aimez offrir.]\n\nQue cette nouvelle année vous rapproche de ce pour quoi vous avez été créé.\n\nAvec vous sur le chemin,",
            null, null],
        ["Lettre d'Arlais : un an sur KIINI SAWA", 'SIGNUP', 365, 'Un an déjà, {prénom}',
            "Bonjour {prénom},\n\nIl y a un an, vous ouvriez votre compte KIINI SAWA. Merci de m'avoir fait confiance.\n\nPrenez un moment pour regarder le chemin : relisez votre raison d'être, vos plans, quelques pages de votre journal. Qu'est-ce qui a changé ? Qu'est-ce que vous voulez pour l'année qui vient ?\n\nSi vous avez envie de me le raconter, répondez à ce message.\n\nAvec vous sur le chemin,",
            'Relire mon chemin', '/plan-de-vie'],
    ];
}
