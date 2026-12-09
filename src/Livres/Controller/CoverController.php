<?php

namespace App\Livres\Controller;

use App\Livres\Service\CoverStore;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Couvertures de « Mes livres » (10/12/2026) : servies sans connexion ni base de données. Une page de livres en
 * demande une vingtaine à la fois ; avec la session et l'utilisateur chargés pour chacune, l'hébergeur refusait une
 * partie des connexions à la base (images cassées, et parfois une autre page en erreur au même moment).
 * Pare-feu `livres_couvertures` (security: false) dans config/packages/security.yaml. Les noms sont 32 caractères tirés
 * au hasard, impossibles à deviner ; une couverture n'a rien de personnel (les photos sont redessinées, sans données
 * cachées). Le contenu d'un nom ne change jamais : il est gardé un an par le navigateur.
 */
final class CoverController extends AbstractController
{
    #[Route('/mes-livres/couverture/{name}', name: 'app_livres_cover', methods: ['GET'])] // nom vérifié par CoverStore::path (404 sinon)
    public function cover(string $name, CoverStore $covers): Response
    {
        $path = $covers->path($name);
        if (null === $path) {
            throw $this->createNotFoundException();
        }
        $response = new BinaryFileResponse($path, 200, ['Content-Type' => CoverStore::mimeType($name)], true, null, false, true);
        $response->setPublic();
        $response->setMaxAge(31536000);
        $response->setImmutable();

        return $response;
    }
}
