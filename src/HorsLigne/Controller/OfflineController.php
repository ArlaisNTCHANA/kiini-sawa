<?php

namespace App\HorsLigne\Controller;

use App\Compte\Entity\User;
use App\HorsLigne\Service\OfflineCopy;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lecture hors ligne (lot 1, docs/ETUDE-hors-ligne.md), sur le modèle du mode rapide :
 *  - /hors-ligne/lecture : la coquille de lecture, identique pour tout le monde (aucune donnée personnelle) : l'appareil la
 *    garde et l'affiche sans réseau ;
 *  - /api/hors-ligne/copie : la copie à garder (JSON, réservée à la personne connectée, jamais mise en cache par le réseau).
 *
 * L'appareil ne demande la copie que si la personne a coché « Garder mes données sur cet appareil » (page Installer
 * l'application).
 */
final class OfflineController extends AbstractController
{
    #[Route('/hors-ligne/lecture', name: 'app_offline_reading', methods: ['GET'])]
    public function reading(): Response
    {
        $response = $this->render('hors_ligne/lecture.html.twig', ['maxAgeDays' => OfflineCopy::MAX_AGE_DAYS]);
        $response->setPublic();
        $response->setMaxAge(0);

        return $response;
    }

    #[Route('/api/hors-ligne/copie', name: 'api_offline_copy', methods: ['GET'])]
    public function copy(OfflineCopy $copy): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Connexion requise.'], Response::HTTP_UNAUTHORIZED);
        }
        $response = new JsonResponse($copy->build($user));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
