<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lettres du fondateur (02/12/2026) : texte de la lettre de bienvenue écrit avec Arlais (son histoire, ses mots), et
 * phrase sur son épouse ajoutée à la lettre « Un an ». Ne touche un brouillon que s'il n'a pas été modifié depuis sa
 * création (corps identique) : un texte déjà retouché dans l'administration est laissé tel quel. Restent en pause.
 */
final class Version20261202190000 extends AbstractMigration
{
    private const WELCOME_OLD = "Bonjour {prénom},\n\nJe m'appelle Arlais. Avec KIINI SAWA, j'ai voulu mettre entre vos mains ce que j'ai appris en cherchant moi-même à vivre une vie qui compte.\n\n[À ÉCRIRE PAR ARLAIS : en deux ou trois phrases, qui vous êtes, ce qui vous a mené à écrire le livre KIINI et à créer KIINI SAWA.]\n\nNe cherchez pas à tout faire dès aujourd'hui. Commencez par l'Être : votre raison d'être, vos valeurs. Le reste suivra.\n\nSi vous avez une question, ou simplement envie de me dire où vous en êtes, répondez à ce message. Je lis les réponses.\n\nAvec vous sur le chemin,";

    private const WELCOME_NEW = "Bonjour {prénom},\n\nHier, vous avez créé votre compte sur KIINI SAWA. Je voulais vous écrire moi-même.\n\nJe m'appelle Arlais. Le jour, je fais tourner des systèmes informatiques ; le week-end, je forme et j'accompagne des personnes.\n\nLe jour où j'ai décidé de me mettre à fond sur KIINI SAWA, c'est le jour où mon épouse m'a rappelé que je devais apprendre à donner du poids à ce qui compte vraiment. Ça a été comme un coup de fouet. Je le savais déjà, je le faisais même d'une certaine manière. Mais depuis un certain temps, ce qui comptait pour moi était mis de côté, et je me noyais dans ce qui comptait pour les autres. Ce rappel m'a conduit à lancer la version de KIINI SAWA que vous avez aujourd'hui.\n\nLa Bible dit : « Que chacun de vous mette au service des autres le don qu'il a reçu » (1 Pierre 4.10). Nos talents ne sont pas des acquis à garder, mais des ressources à faire fructifier.\n\nNe cherchez pas à tout faire dès aujourd'hui. Commencez par ce qui compte vraiment pour vous : votre raison d'être. Le reste suivra.\n\nUne question, une seule : qu'est-ce qui vous a donné envie de vous inscrire ? Répondez en une ligne, je lis toutes les réponses.\n\nAvec vous sur le chemin,";

    private const YEAR_OLD = "Bonjour {prénom},\n\nIl y a un an, vous ouvriez votre compte KIINI SAWA. Merci de m'avoir fait confiance.\n\nPrenez un moment pour regarder le chemin : relisez votre raison d'être, vos plans, quelques pages de votre journal. Qu'est-ce qui a changé ? Qu'est-ce que vous voulez pour l'année qui vient ?\n\nSi vous avez envie de me le raconter, répondez à ce message.\n\nAvec vous sur le chemin,";

    private const YEAR_NEW = "Bonjour {prénom},\n\nIl y a un an, vous ouvriez votre compte KIINI SAWA. Merci de m'avoir fait confiance.\n\nPrenez un moment pour regarder le chemin : relisez votre raison d'être, vos plans, quelques pages de votre journal. Qu'est-ce qui a changé ? Qu'est-ce que vous voulez pour l'année qui vient ?\n\nSi vous avez envie de me le raconter, répondez à ce message.\n\nDans vos prières, si vous rendez grâce à Dieu pour KIINI SAWA, ne manquez pas de bénir le Seigneur pour mon épouse également, Laprincesse.\n\nAvec vous sur le chemin,";

    public function getDescription(): string
    {
        return 'Lettres du fondateur : bienvenue écrite avec Arlais, phrase sur son épouse dans la lettre « Un an »';
    }

    public function up(Schema $schema): void
    {
        $sql = "UPDATE email_automation SET body = ?, updated_at = ? WHERE sender = 'fondateur' AND trigger_type = 'SIGNUP' AND days = ? AND body = ?";
        $now = date('Y-m-d H:i:s');
        $this->addSql($sql, [self::WELCOME_NEW, $now, 1, self::WELCOME_OLD]);
        $this->addSql($sql, [self::YEAR_NEW, $now, 365, self::YEAR_OLD]);
    }

    public function down(Schema $schema): void
    {
        $sql = "UPDATE email_automation SET body = ? WHERE sender = 'fondateur' AND trigger_type = 'SIGNUP' AND days = ? AND body = ?";
        $this->addSql($sql, [self::WELCOME_OLD, 1, self::WELCOME_NEW]);
        $this->addSql($sql, [self::YEAR_OLD, 365, self::YEAR_NEW]);
    }
}
