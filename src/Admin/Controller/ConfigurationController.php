<?php

namespace App\Admin\Controller;

use App\Abonnement\Service\SubscriptionManager;
use App\Admin\Entity\AppConfig;
use App\Admin\Form\AppConfigType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/config')]
#[IsGranted('ROLE_ADMIN')]
class ConfigurationController extends AbstractController
{
    #[Route('', name: 'admin_config', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $em): Response
    {
        $config = $em->getRepository(AppConfig::class)->find('default');
        
        if (!$config) {
            $config = new AppConfig();
            $config->setId('default');
            $em->persist($config);
            $em->flush();
        }

        $form = $this->createForm(AppConfigType::class, $config);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'La configuration de la plateforme a été mise à jour avec succès.');
            return $this->redirectToRoute('admin_config');
        }

        return $this->render('admin/config/index.html.twig', [
            'config' => $config,
            'form' => $form->createView(),
            'tarifs' => self::tarifs($config),
        ]);
    }

    /**
     * Les prix calculés à partir des réglages, pour les tableaux de la page (10/12/2026) : pour chaque formule, le prix
     * avant remise, la remise, le prix final (FCFA et euros) et un repère (par mois, par personne, par place).
     * Même calcul qu'AppConfig ; le JavaScript de la page refait ce calcul pendant la saisie.
     *
     * @return array{perso: list<array<string, mixed>>, orga: list<array<string, mixed>>}
     */
    public static function tarifs(AppConfig $c): array
    {
        $row = fn (string $key, string $label, ?string $calc, ?int $base, ?float $pct, int $final, ?string $unit) => [
            'key' => $key, 'label' => $label, 'calc' => $calc, 'base' => $base, 'pct' => $pct,
            'XAF' => (float) $final, 'EUR' => AppConfig::toEur($final), 'unit' => $unit,
        ];
        $fcfa = fn (float $v) => SubscriptionManager::formatAmount($v, 'XAF');
        $m = $c->getProMonthlyPriceXaf();
        $y = $c->getProYearlyPriceXaf();
        $duo = $c->getDuoYearlyPriceXaf();
        $place = $c->getOrgSeatYearlyPriceXaf();

        $orga = [$row('place', 'Une place', 'le prix annuel PRO', $y, $c->getOrgSeatDiscountPct(), $place, 'par membre et par an')];
        foreach ($c->orgPackDiscounts() as $seats => $discount) {
            $final = AppConfig::roundXaf($place * $seats * (1 - $discount));
            $orga[] = $row('pack'.$seats, sprintf('Pack de %d places', $seats), sprintf('%d × %s', $seats, $fcfa($place)), $place * $seats,
                round($discount * 100, 1), $final, 'soit '.$fcfa(AppConfig::roundXaf($final / $seats)).' par place');
        }

        return [
            'perso' => [
                $row('mensuel', 'PRO, au mois', null, null, null, $m, 'le prix de référence'),
                $row('annuel', 'PRO, à l\'année', '12 × '.$fcfa($m), 12 * $m, $c->getYearlyDiscountPct(), $y, 'soit '.$fcfa(AppConfig::roundXaf($y / 12)).' par mois'),
                $row('duo', 'Duo (couple), à l\'année', '2 × '.$fcfa($y), 2 * $y, $c->getDuoDiscountPct(), $duo, 'soit '.$fcfa(AppConfig::roundXaf($duo / 2)).' par personne'),
            ],
            'orga' => $orga,
        ];
    }
}
