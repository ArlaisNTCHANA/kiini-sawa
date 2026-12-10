<?php

namespace App\Admin\Form;

use App\Admin\Entity\AppConfig;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class AppConfigType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('defaultPurposeStatement', TextareaType::class, [
                'label' => 'But d\'attente proposé',
                'help' => 'Proposé au choix à qui ne discerne pas encore clairement le But de Dieu pour sa vie (bouton « Partir de cette phrase »). Il n\'est jamais écrit à la place du membre. Gardez le début « En attendant de discerner » : c\'est à lui que l\'application reconnaît un but d\'attente.',
                'required' => true,
                'attr' => ['rows' => 4, 'placeholder' => 'En attendant de discerner...'],
            ])
            ->add('trialDurationDays', IntegerType::class, [
                'label' => 'Durée de la période d\'essai (jours)',
                'help' => 'Essai PRO offert à l\'inscription. 0 pour désactiver.',
                'required' => true,
            ])
            // Tarifs (10/12/2026) : un seul prix saisi, en FCFA ; le reste se calcule (remises en %, parité fixe avec l'euro)
            ->add('proMonthlyPriceXaf', IntegerType::class, ['label' => 'Prix mensuel PRO (FCFA)', 'help' => 'Le seul prix à saisir. L\'euro se déduit de la parité fixe : 1 € = 655,957 FCFA.', 'required' => true, 'constraints' => [new Assert\Range(min: 100, max: 1000000)], 'attr' => ['data-tarif' => 'mensuel']])
            ->add('yearlyDiscountPct', NumberType::class, ['label' => 'Remise de l\'abonnement annuel (%)', 'help' => 'Par rapport à 12 mois payés au mois.', 'scale' => 1, 'required' => true, 'constraints' => [new Assert\Range(min: 0, max: 90)], 'attr' => ['data-tarif' => 'annuel']])
            ->add('duoDiscountPct', NumberType::class, ['label' => 'Remise du Duo (%)', 'help' => 'Par rapport à deux abonnements annuels.', 'scale' => 1, 'required' => true, 'constraints' => [new Assert\Range(min: 0, max: 90)], 'attr' => ['data-tarif' => 'duo']])
            ->add('orgSeatDiscountPct', NumberType::class, ['label' => 'Remise d\'une place d\'organisation (%)', 'help' => 'Par rapport à l\'abonnement annuel. S\'applique à toutes les places.', 'scale' => 1, 'required' => true, 'constraints' => [new Assert\Range(min: 0, max: 90)], 'attr' => ['data-tarif' => 'place']])
            ->add('orgPack25Pct', NumberType::class, ['label' => 'Organisation, 25 places : remise en plus (%)', 'help' => 'Ajoutée à la remise d\'une place. 10 places : aucune remise en plus.', 'scale' => 1, 'required' => true, 'constraints' => [new Assert\Range(min: 0, max: 90)], 'attr' => ['data-tarif' => 'p25']])
            ->add('orgPack50Pct', NumberType::class, ['label' => 'Organisation, 50 places : remise en plus (%)', 'help' => '', 'scale' => 1, 'required' => true, 'constraints' => [new Assert\Range(min: 0, max: 90)], 'attr' => ['data-tarif' => 'p50']])
            ->add('orgPack100Pct', NumberType::class, ['label' => 'Organisation, 100 places : remise en plus (%)', 'help' => '', 'scale' => 1, 'required' => true, 'constraints' => [new Assert\Range(min: 0, max: 90)], 'attr' => ['data-tarif' => 'p100']])
            ->add('orgPack250Pct', NumberType::class, ['label' => 'Organisation, 250 places : remise en plus (%)', 'help' => '', 'scale' => 1, 'required' => true, 'constraints' => [new Assert\Range(min: 0, max: 90)], 'attr' => ['data-tarif' => 'p250']])
            ->add('maxHabitsFree', IntegerType::class, ['label' => 'Rituels maximum en gratuit', 'required' => true])
            ->add('maxConnectionsFree', IntegerType::class, ['label' => 'Partenaires maximum en gratuit', 'required' => true])
            ->add('bankTransferInstructions', TextareaType::class, [
                'label' => 'Coordonnées pour un virement',
                'help' => 'Affichées au client. Ex. : titulaire, banque, IBAN / RIB, BIC, et « Indiquez votre e-mail en libellé ». Laisser vide pour masquer ce moyen de paiement.',
                'required' => false,
                'attr' => ['rows' => 5],
            ])
            ->add('mobileMoneyInstructions', TextareaType::class, [
                'label' => 'Consignes Mobile Money',
                'help' => 'Ex. : « Orange Money : 6XX XX XX XX (nom du titulaire) — MTN MoMo : … ». Laisser vide pour masquer.',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
            ->add('paymentNotificationEmail', EmailType::class, [
                'label' => 'Email d\'alerte des paiements à vérifier',
                'help' => 'En plus de la notification aux administrateurs.',
                'required' => false,
            ])
        ;
        // Fonctions accessibles en gratuit (décochées = réservées à PRO)
        foreach ([
            'enableGrowthFree' => 'Plan de Croissance', 'enableDevelopmentFree' => 'Plan de Développement personnel',
            'enableTransmissionFree' => 'Plan de Transmission', 'enableHygieneFree' => 'Plan d\'Hygiène de vie', 'enableStewardshipFree' => 'Plan d\'Intendance',
            'enableMapFree' => 'Carte stratégique', 'enablePrintFree' => 'Export PDF',
            'enableMonthlyReviewsFree' => 'Revue mensuelle', 'enablePlanHistoryFree' => 'Historique des plans',
            'enableCoherenceAnalysisFree' => 'Analyse de cohérence', 'enableMethodFree' => 'Le livre en entier (La Méthode)',
        ] as $field => $label) {
            $builder->add($field, CheckboxType::class, ['label' => $label, 'required' => false]);
        }
        // Tests de personnalité gratuits (les autres sont réservés à PRO ; les résultats déjà obtenus restent consultables)
        $choices = [];
        foreach (\App\Personnalite\Psychometrie\Instruments::GROUPS as $slugs) {
            foreach ($slugs as $slug) {
                $choices[\App\Personnalite\Psychometrie\Instruments::CATALOG[$slug]['name']] = $slug;
            }
        }
        $builder->add('freeTests', ChoiceType::class, ['label' => 'Tests de personnalité gratuits', 'choices' => $choices, 'multiple' => true, 'expanded' => true, 'required' => false,
            'help' => 'Les autres tests sont réservés à PRO. Les résultats déjà obtenus restent consultables par ceux qui les ont passés.']);
        // Messages « Saviez-vous que… » (cochés = envoyés aux membres qui n'ont pas encore utilisé la fonction)
        $builder->add('enabledTips', ChoiceType::class, ['label' => 'Messages « Saviez-vous que… »', 'choices' => \App\Notification\Service\TipCatalog::choices(), 'multiple' => true, 'expanded' => true, 'required' => false,
            'help' => 'Cochés : envoyés, un à la fois et au plus toutes les deux semaines, aux membres qui n\'ont pas encore utilisé la fonction. Les textes se modifient dans Textes du site (codes « astuce. »).']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AppConfig::class,
        ]);
    }
}
