<?php

namespace App\Compte\Controller;

use App\Abonnement\Service\SubscriptionManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages légales publiques. Le contenu est dans templates/legal/<page>.html.twig.
 * Les mentions entre crochets [À COMPLÉTER] doivent être remplies avant la mise en ligne.
 */
class LegalController extends AbstractController
{
    public const PAGES = [
        'mentions-legales' => 'Mentions légales',
        'confidentialite' => 'Politique de confidentialité',
        'cgu' => 'Conditions générales d\'utilisation',
        'cgv' => 'Conditions générales de vente',
    ];

    /**
     * Code du texte modifiable de chaque page (Admin › Textes du site). Les codes _v2 (01/12/2026) : textes corrigés
     * (prix tirés des réglages, remboursement, partages, copie hors ligne, feedback des proches) ; un nouveau code pour
     * qu'une ancienne version modifiée dans l'administration ne masque pas la correction.
     */
    public const DOCS = [
        'mentions-legales' => 'legal.mentions_legales_v2',
        'confidentialite' => 'legal.confidentialite_v9', // v9 (10/12/2026) : paiement en ligne SasPay ; v8 (09/12/2026) : pays de résidence ; v7 (09/12/2026) : femme ou homme ; v6 (08/12/2026) : photo du couple ; v5 (08/12/2026) : proches invités ; v4 : mesure de l'utilisation ; v3 : preuves de paiement
        'cgu' => 'legal.cgu_v2',
        'cgv' => 'legal.cgv_v3', // v3 (10/12/2026) : paiement en ligne SasPay
    ];

    /** Date de dernière mise à jour affichée sur chaque page. */
    public const UPDATED_AT = '1er décembre 2026';

    #[Route('/{page}', name: 'app_legal', requirements: ['page' => 'mentions-legales|confidentialite|cgu|cgv'], methods: ['GET'], priority: -10)]
    public function show(string $page, \App\Contenu\Service\SiteTexts $texts, SubscriptionManager $subscriptions): Response
    {
        return $this->render('legal/'.$page.'.html.twig', [
            'page' => $page,
            'title' => self::PAGES[$page],
            'pages' => self::PAGES,
            'todo' => substr_count($texts->document(self::DOCS[$page]), '[À COMPLÉTER'),
            'prices' => 'cgv' === $page ? self::prices($subscriptions) : [],
        ]);
    }

    /** Les prix des CGV : ceux des réglages (Admin › Réglages), pour qu'ils ne soient jamais en retard. */
    public static function prices(SubscriptionManager $s): array
    {
        $out = [];
        foreach (['pro_mensuel' => 'MONTHLY', 'pro_annuel' => 'YEARLY', 'duo' => 'DUO'] as $name => $period) {
            $out[$name.'_eur'] = SubscriptionManager::formatAmount($s->price($period, 'EUR'), 'EUR');
            $out[$name.'_fcfa'] = SubscriptionManager::formatAmount($s->price($period, 'XAF'), 'XAF');
        }

        return $out;
    }
}
