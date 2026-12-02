<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lettres du fondateur (02/12/2026) : texte de la lettre de bienvenue écrit par Arlais (version qu'il a lui-même réécrite), et
 * phrase sur son épouse ajoutée à la lettre « Un an ». Ne touche un brouillon que s'il n'a pas été modifié depuis sa
 * création (corps identique) : un texte déjà retouché dans l'administration est laissé tel quel. Restent en pause.
 */
final class Version20261202190000 extends AbstractMigration
{
    private const WELCOME_OLD = "Bonjour {prénom},\n\nJe m'appelle Arlais. Avec KIINI SAWA, j'ai voulu mettre entre vos mains ce que j'ai appris en cherchant moi-même à vivre une vie qui compte.\n\n[À ÉCRIRE PAR ARLAIS : en deux ou trois phrases, qui vous êtes, ce qui vous a mené à écrire le livre KIINI et à créer KIINI SAWA.]\n\nNe cherchez pas à tout faire dès aujourd'hui. Commencez par l'Être : votre raison d'être, vos valeurs. Le reste suivra.\n\nSi vous avez une question, ou simplement envie de me dire où vous en êtes, répondez à ce message. Je lis les réponses.\n\nAvec vous sur le chemin,";

    private const WELCOME_NEW = "Bonjour {prénom},\n\nHier, vous avez créé votre compte sur KIINI SAWA. Avant que vous alliez plus loin, je voulais prendre le temps de vous écrire personnellement et de vous dire quelques mots sur la personne qui se trouve derrière cette application.\n\nJe m'appelle Arlais. Je passe mes journées à faire tourner des systèmes informatiques et une bonne partie de mon temps libre à former, accompagner et aider d'autres personnes à développer leur potentiel. Ce qui me motive particulièrement, c'est de voir une personne prendre conscience de ce qu'elle porte en elle et commencer à lui donner une place dans sa vie.\n\nC'est aussi l'idée derrière KIINI SAWA.\n\nJe crois que les transformations durables commencent à l'intérieur. Pourtant, il m'a fallu un rappel personnel pour décider de donner à cette conviction toute la place qu'elle méritait.\n\nUn jour, mon épouse m'a fait comprendre que je devais apprendre à donner du poids à ce qui compte vraiment. J'étais tellement absorbé par les priorités et les attentes des autres que je laissais progressivement les miennes de côté. Ce rappel m'a poussé à revoir mes priorités et à m'investir pleinement dans KIINI SAWA. L'application que vous découvrez aujourd'hui est le résultat de cette décision.\n\nÀ travers KIINI SAWA, j'aimerais vous encourager à faire ce travail : prendre le temps de découvrir ce qui compte vraiment pour vous, reconnaître les dons que vous avez reçus et leur donner une place dans votre vie.\n\nLa Bible nous rappelle : « Que chacun de vous mette au service des autres le don qu'il a reçu » (1 Pierre 4.10). Je crois profondément que nos talents ne sont pas simplement faits pour être conservés, mais pour être développés et mis au service des autres.\n\nVous trouverez plusieurs fonctionnalités dans l'application : des plans, des rituels, des tests, la Bible, un journal et bien d'autres ressources. Ne cherchez pas à tout découvrir aujourd'hui.\n\nJe vous invite à commencer par une chose : prenez quelques minutes pour écrire votre raison d'être. Quelques phrases suffisent pour commencer. Ce sera un premier repère pour la suite de votre parcours.\n\nEt j'aimerais aussi faire votre connaissance. Qu'est-ce qui vous a donné envie de vous inscrire sur KIINI SAWA ? Répondez simplement à ce message. Une ligne suffit. Je lis personnellement vos réponses.\n\nMerci de faire partie de cette aventure.\n\nAvec vous sur le chemin,";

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
