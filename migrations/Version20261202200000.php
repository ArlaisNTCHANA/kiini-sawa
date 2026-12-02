<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lettre de bienvenue d'Arlais (02/12/2026) : les fonctionnalités présentées une à une (livre et parcours de 90 jours,
 * Plan de Vie et cinq autres plans, rituels, tests et feedback nourricier, Partenaires de Redevabilité, « et bien d'autres
 * choses encore »), texte validé par le fondateur. Ne remplace que le texte laissé intact par Version20261202190000.
 */
final class Version20261202200000 extends AbstractMigration
{
    private const OLD = "Bonjour {prénom},\n\nHier, vous avez créé votre compte sur KIINI SAWA. Avant que vous alliez plus loin, je voulais prendre le temps de vous écrire personnellement et de vous dire quelques mots sur la personne qui se trouve derrière cette application.\n\nJe m'appelle Arlais. Je passe mes journées à faire tourner des systèmes informatiques et une bonne partie de mon temps libre à former, accompagner et aider d'autres personnes à développer leur potentiel. Ce qui me motive particulièrement, c'est de voir une personne prendre conscience de ce qu'elle porte en elle et commencer à lui donner une place dans sa vie.\n\nC'est aussi l'idée derrière KIINI SAWA.\n\nJe crois que les transformations durables commencent à l'intérieur. Pourtant, il m'a fallu un rappel personnel pour décider de donner à cette conviction toute la place qu'elle méritait.\n\nUn jour, mon épouse m'a fait comprendre que je devais apprendre à donner du poids à ce qui compte vraiment. J'étais tellement absorbé par les priorités et les attentes des autres que je laissais progressivement les miennes de côté. Ce rappel m'a poussé à revoir mes priorités et à m'investir pleinement dans KIINI SAWA. L'application que vous découvrez aujourd'hui est le résultat de cette décision.\n\nÀ travers KIINI SAWA, j'aimerais vous encourager à faire ce travail : prendre le temps de découvrir ce qui compte vraiment pour vous, reconnaître les dons que vous avez reçus et leur donner une place dans votre vie.\n\nLa Bible nous rappelle : « Que chacun de vous mette au service des autres le don qu'il a reçu » (1 Pierre 4.10). Je crois profondément que nos talents ne sont pas simplement faits pour être conservés, mais pour être développés et mis au service des autres.\n\nVous trouverez plusieurs fonctionnalités dans l'application : des plans, des rituels, des tests, la Bible, un journal et bien d'autres ressources. Ne cherchez pas à tout découvrir aujourd'hui.\n\nJe vous invite à commencer par une chose : prenez quelques minutes pour écrire votre raison d'être. Quelques phrases suffisent pour commencer. Ce sera un premier repère pour la suite de votre parcours.\n\nEt j'aimerais aussi faire votre connaissance. Qu'est-ce qui vous a donné envie de vous inscrire sur KIINI SAWA ? Répondez simplement à ce message. Une ligne suffit. Je lis personnellement vos réponses.\n\nMerci de faire partie de cette aventure.\n\nAvec vous sur le chemin,";

    private const NEW = "Bonjour {prénom},\n\nHier, vous avez créé votre compte sur KIINI SAWA. Avant que vous alliez plus loin, je voulais prendre le temps de vous écrire personnellement et de vous dire quelques mots sur la personne qui se trouve derrière cette application.\n\nJe m'appelle Arlais. Je passe mes journées à faire tourner des systèmes informatiques et une bonne partie de mon temps libre à former, accompagner et aider d'autres personnes à développer leur potentiel. Ce qui me motive particulièrement, c'est de voir une personne prendre conscience de ce qu'elle porte en elle et commencer à lui donner une place dans sa vie.\n\nC'est aussi l'idée derrière KIINI SAWA.\n\nJe crois que les transformations durables commencent à l'intérieur. Pourtant, il m'a fallu un rappel personnel pour décider de donner à cette conviction toute la place qu'elle méritait.\n\nUn jour, mon épouse m'a fait comprendre que je devais apprendre à donner du poids à ce qui compte vraiment. J'étais tellement absorbé par les priorités et les attentes des autres que je laissais progressivement les miennes de côté. Ce rappel m'a poussé à revoir mes priorités et à m'investir pleinement dans KIINI SAWA. L'application que vous découvrez aujourd'hui est le résultat de cette décision.\n\nÀ travers KIINI SAWA, j'aimerais vous encourager à faire ce travail : prendre le temps de découvrir ce qui compte vraiment pour vous, reconnaître les dons que vous avez reçus et leur donner une place dans votre vie.\n\nLa Bible nous rappelle : « Que chacun de vous mette au service des autres le don qu'il a reçu » (1 Pierre 4.10). Je crois profondément que nos talents ne sont pas simplement faits pour être conservés, mais pour être développés et mis au service des autres.\n\nVous trouverez dans l'application de quoi avancer pas à pas :\n\n– le livre KIINI et son parcours de 90 jours, semaine après semaine, pour donner du poids à ce qui compte vraiment ;\n– votre Plan de Vie : votre raison d'être, vos valeurs, vos objectifs. Viennent ensuite cinq autres plans : votre Plan de Croissance, votre Plan de Développement personnel, votre Plan d'Hygiène de vie, votre Plan d'Intendance et votre Plan de Transmission ;\n– des rituels, ces petites habitudes de chaque jour qui transforment les intentions en actes ;\n– des tests de personnalité, dont le DISC, et le feedback nourricier, pour mieux vous connaître et découvrir ce que vos proches reconnaissent en vous ;\n– des Partenaires de Redevabilité, pour avancer à plusieurs : des personnes de confiance que vous invitez à vous encourager et à vous interpeller sur un objectif ou un rituel, même si elles n'ont pas de compte. Vous choisissez ce que vous leur montrez ;\n– et bien d'autres choses encore.\n\nNe cherchez pas à tout découvrir aujourd'hui.\n\nJe vous invite à commencer par une chose : prenez quelques minutes pour écrire votre raison d'être. Quelques phrases suffisent pour commencer. Ce sera un premier repère pour la suite de votre parcours.\n\nEt j'aimerais aussi faire votre connaissance. Qu'est-ce qui vous a donné envie de vous inscrire sur KIINI SAWA ? Répondez simplement à ce message. Une ligne suffit. Je lis personnellement vos réponses.\n\nMerci de faire partie de cette aventure.\n\nAvec vous sur le chemin,";

    public function getDescription(): string
    {
        return 'Lettre de bienvenue : les fonctionnalités présentées une à une';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE email_automation SET body = ?, updated_at = ? WHERE sender = 'fondateur' AND trigger_type = 'SIGNUP' AND days = 1 AND body = ?", [self::NEW, date('Y-m-d H:i:s'), self::OLD]);
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE email_automation SET body = ? WHERE sender = 'fondateur' AND trigger_type = 'SIGNUP' AND days = 1 AND body = ?", [self::OLD, self::NEW]);
    }
}
