<?php

namespace App\Admin\Controller;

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
     * Les prix calculés à partir des réglages (tableau « Prix obtenus »), dans l'ordre d'affichage.
     *
     * @return list<array{key: string, label: string, XAF: float, EUR: float}>
     */
    public static function tarifs(AppConfig $c): array
    {
        $rows = [
            ['mensuel', 'PRO, au mois', $c->getProMonthlyPriceXaf()],
            ['annuel', 'PRO, à l\'année', $c->getProYearlyPriceXaf()],
            ['duo', 'Duo (couple), à l\'année', $c->getDuoYearlyPriceXaf()],
            ['place', 'Une place d\'organisation, à l\'année', $c->getOrgSeatYearlyPriceXaf()],
        ];
        foreach ($c->orgPackDiscounts() as $seats => $discount) {
            $rows[] = ['pack'.$seats, sprintf('Organisation, %d places', $seats),
                AppConfig::roundXaf($c->getOrgSeatYearlyPriceXaf() * $seats * (1 - $discount))];
        }

        return array_map(fn (array $r) => ['key' => $r[0], 'label' => $r[1], 'XAF' => (float) $r[2], 'EUR' => AppConfig::toEur($r[2])], $rows);
    }
}
