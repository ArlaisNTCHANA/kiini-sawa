<?php

namespace App\Notification\Service;

use App\Contenu\Service\EditableTextProvider;
use App\Contenu\Service\SiteTexts;

/**
 * Messages « Saviez-vous que… » : une fonctionnalité que le membre n'a jamais utilisée, présentée dans un e-mail court
 * avec un seul bouton (envoi : TipSender). L'ordre suit la méthode : faire le point, se connaître, demander le regard
 * des autres, avancer accompagné, puis les outils pour aller plus loin.
 *
 * Textes modifiables dans Admin › Textes du site ; chaque message s'active ou se désactive dans Admin › Réglages › Réglages de l'application.
 */
final class TipCatalog implements EditableTextProvider
{
    /**
     * Code => [adresse du bouton, fonction de l'offre à vérifier (null = toujours gratuite), libellé pour l'administration].
     *
     * @var array<string, array{0: string, 1: string|null, 2: string}>
     */
    public const TIPS = [
        'revue' => ['/bilan/revue-hebdomadaire', null, 'Revue de la semaine'],
        'test' => ['/mes-tests/', null, 'Tests de personnalité'],
        'boussole' => ['/boussole', null, 'Ma Boussole 360'],
        'bible' => ['/bible/plans', null, 'La Bible et les plans de lecture'],
        'feedback' => ['/mes-tests/feedback', null, 'Feedback nourricier'],
        'partenaire' => ['/social', 'social', 'Partenaire de Redevabilité'],
        'journal' => ['/journal', 'journal', 'Journal'],
        'academie' => ['/academie', null, 'Académie'],
        'defis' => ['/defis', null, 'Défis collectifs'],
        // Ajoutés le 08/12/2026 : fonctions récentes ou encore peu connues
        'intendance' => ['/plan-d-intendance', 'intendance', 'Plan d\'Intendance'],
        'agenda' => ['/planner', 'planner', 'Agenda'],
        'livres' => ['/mes-livres', 'livres', 'Mes livres'],
        'couple' => ['/couple', null, 'Espace couple'],
        'installer' => ['/installer', null, 'Installer l\'application'],
    ];

    public static function defaults(): array
    {
        return [
            'astuce.revue.titre' => 'Saviez-vous que vous pouvez faire le point chaque semaine ?',
            'astuce.revue.texte' => "La revue de la semaine prend une quinzaine de minutes : vous regardez vos victoires, vous évaluez vos plans et vous choisissez vos trois priorités pour la semaine suivante.\nC'est elle qui relie votre vision à votre agenda.",
            'astuce.revue.bouton' => 'Faire ma revue de la semaine',

            'astuce.test.titre' => 'Saviez-vous que vous pouvez découvrir comment Dieu vous a fait ?',
            'astuce.test.texte' => "Les tests de personnalité vous aident à mieux comprendre vos forces, vos points de vigilance et votre manière de fonctionner.\nChaque test donne un rapport détaillé, avec des pistes concrètes pour votre Plan de Vie.",
            'astuce.test.bouton' => 'Voir les tests',

            'astuce.boussole.titre' => 'Saviez-vous qu\'en cinq minutes, vous pouvez voir où vous en êtes sur vos six plans ?',
            'astuce.boussole.texte' => "Ma Boussole 360 : 24 affirmations, et vous voyez d'un coup d'œil vos plans forts, ceux qui demandent de l'attention, et trois pistes pour la semaine.\nRefaites-la de temps en temps : votre historique montre le chemin parcouru.",
            'astuce.boussole.bouton' => 'Faire ma Boussole 360',

            'astuce.bible.titre' => 'Saviez-vous que vous pouvez lire la Bible chaque jour dans KIINI SAWA ?',
            'astuce.bible.texte' => "Choisissez un plan de lecture : chaque jour, son passage. Le plan devient un rituel, et vous reprenez toujours là où vous en étiez.\nEn lisant, vous pouvez surligner un verset, écrire une note et choisir comment le mettre en pratique.",
            'astuce.bible.bouton' => 'Choisir un plan de lecture',

            'astuce.feedback.titre' => 'Saviez-vous que vous pouvez demander à vos proches ce qu\'ils voient en vous ?',
            'astuce.feedback.texte' => "Avec le feedback nourricier, vous envoyez un lien à quelques personnes qui vous connaissent bien. Elles répondent sans créer de compte, et peuvent rester anonymes.\nVous recevez une synthèse : un regard extérieur qui confirme, ou nuance, ce que vous pensez de vous-même.",
            'astuce.feedback.bouton' => 'Demander un feedback',

            'astuce.partenaire.titre' => 'Saviez-vous que vous pouvez avancer avec un Partenaire de Redevabilité ?',
            'astuce.partenaire.texte' => "Un Partenaire de Redevabilité est une personne de confiance qui vous encourage et vous demande, avec bienveillance, où vous en êtes.\nVous l'invitez depuis KIINI SAWA, et vous avancez à deux vers ce qui compte pour vous.",
            'astuce.partenaire.bouton' => 'Inviter un Partenaire de Redevabilité',

            'astuce.journal.titre' => 'Saviez-vous que vous pouvez tenir votre journal dans KIINI SAWA ?',
            'astuce.journal.texte' => "Le journal garde vos réflexions et ce que vous apprenez en chemin.\nVous pouvez relier une note à un objectif de votre Plan de Vie, et la retrouver au moment de vos revues.",
            'astuce.journal.bouton' => 'Ouvrir mon journal',

            'astuce.academie.titre' => 'Saviez-vous que l\'Académie vous propose des parcours à votre rythme ?',
            'astuce.academie.texte' => "Des leçons courtes, une à la fois, au rythme que vous choisissez.\nVous pouvez même recevoir la leçon du jour par e-mail.",
            'astuce.academie.bouton' => 'Découvrir l\'Académie',

            'astuce.defis.titre' => 'Saviez-vous que vous pouvez relever un défi avec d\'autres membres ?',
            'astuce.defis.texte' => "Un défi collectif, c'est une action par jour pendant quelques jours, avec d'autres membres.\nAvancer ensemble aide à tenir.",
            'astuce.defis.bouton' => 'Voir les défis',

            'astuce.intendance.titre' => 'Saviez-vous que le Plan d\'Intendance vous aide à gérer ce qui vous est confié ?',
            'astuce.intendance.texte' => "Vous faites l'inventaire de ce que vous avez déjà reçu, vous donnez à chaque élément son état, puis vous choisissez trois à cinq éléments : pour chacun, une décision et une action pour les 30 prochains jours.\nAucune ligne ne demande d'avoir davantage. Toutes demandent de mieux gérer ce qui est déjà là.",
            'astuce.intendance.bouton' => 'Ouvrir mon Plan d\'Intendance',

            'astuce.agenda.titre' => 'Saviez-vous que vos objectifs peuvent trouver leur place dans votre semaine ?',
            'astuce.agenda.texte' => "Dans l'Agenda, vous donnez un jour et une heure aux actions de vos plans.\nUn objectif qui a sa place dans la semaine a bien plus de chances d'avancer.",
            'astuce.agenda.bouton' => 'Ouvrir mon Agenda',

            'astuce.livres.titre' => 'Saviez-vous que vous pouvez garder ce que vos lectures vous apprennent ?',
            'astuce.livres.texte' => "Dans « Mes livres », vous rangez les livres que vous lisez, vous notez les passages qui vous parlent, et vous transformez une idée en action reliée à l'un de vos plans.\nÀ la fin d'un livre, trois questions : ce que j'ai appris, ce que je vais faire, ce que je vais transmettre.",
            'astuce.livres.bouton' => 'Ouvrir Mes livres',

            'astuce.couple.titre' => 'Saviez-vous que KIINI SAWA a un espace pour les couples ?',
            'astuce.couple.texte' => "Avec votre conjoint, vous posez une vision commune, vos projets à deux et vos thèmes de croissance, puis vous faites le point chaque mois.\nVos espaces personnels, vos plans et votre journal, restent privés.",
            'astuce.couple.bouton' => 'Découvrir l\'espace couple',

            'astuce.installer.titre' => 'Saviez-vous que KIINI SAWA s\'installe sur votre téléphone ?',
            'astuce.installer.texte' => "Installée, l'application s'ouvre d'un geste, comme les autres, et peut vous rappeler vos rituels et vos revues.\nVous pouvez aussi garder sur l'appareil une copie du livre KIINI, de vos plans et de votre agenda, pour les relire sans connexion.",
            'astuce.installer.bouton' => 'Installer l\'application',

            'astuce.pro' => 'Cette fonction fait partie de la formule PRO.',
            'astuce.pied' => 'Vous recevez de temps en temps un message « Saviez-vous que… » pour découvrir une fonction de KIINI SAWA que vous n\'avez pas encore utilisée.',
            'astuce.desabonnement' => 'Ne plus recevoir ces messages',
        ];
    }

    /** Le texte à afficher (modifié dans l'administration, sinon d'origine). */
    public static function text(SiteTexts $texts, string $code): string
    {
        return $texts->get($code, self::defaults()[$code] ?? $code);
    }

    /** @return array<string, string> libellé => code, pour les cases de l'administration */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::TIPS as $code => [, , $label]) {
            $choices[$label] = $code;
        }

        return $choices;
    }

    public function editableTexts(): array
    {
        return self::defaults();
    }

    public function editableTextsSource(): string
    {
        return 'src/Notification/Service/TipCatalog.php';
    }
}
