<?php

namespace App\Journal\Controller;

use App\Abonnement\Service\Entitlements;
use App\Compte\Entity\User;
use App\Journal\Entity\JournalCollection;
use App\Journal\Service\JournalExporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Exporter son journal (01/12/2026) : choix de la période, du carnet et du format (PDF ou texte).
 * Le texte est ouvert à tous ; le PDF suit la règle des autres PDF du site (Entitlements « pdf »).
 */
#[Route('/journal/export', name: 'app_journal_export')]
final class JournalExportController extends AbstractController
{
    public function __construct(private readonly JournalExporter $exporter, private readonly EntityManagerInterface $em)
    {
    }

    #[Route('', name: '', methods: ['GET'])]
    public function form(Entitlements $entitlements): Response
    {
        $user = $this->user();

        return $this->render('journal/export.html.twig', [
            'collections' => $this->em->getRepository(JournalCollection::class)->findBy(['user' => $user], ['name' => 'ASC']),
            'periods' => JournalExporter::PERIODS,
            'canPdf' => $entitlements->can($user, 'pdf'),
        ]);
    }

    #[Route('/fichier', name: '_file', methods: ['GET'])]
    public function download(Request $request, Entitlements $entitlements): Response
    {
        $user = $this->user();
        $q = $request->query;
        $format = 'pdf' === $q->getString('format') ? 'pdf' : 'texte';
        if ('pdf' === $format) {
            $entitlements->require($user, 'pdf');
        }
        $collection = $q->getInt('carnet') ? $this->em->getRepository(JournalCollection::class)->findOneBy(['id' => $q->getInt('carnet'), 'user' => $user]) : null;
        [$start, $end, $label] = $this->exporter->period($q->getString('periode'), $q->getString('du'), $q->getString('au'));

        $max = 'pdf' === $format ? JournalExporter::PDF_MAX : JournalExporter::TEXT_MAX;
        $notes = $this->exporter->notes($user, $start, $end, $collection, $max + 1);
        if (\count($notes) > $max) {
            $this->addFlash('error', 'pdf' === $format
                ? 'Plus de '.JournalExporter::PDF_MAX.' notes sur cette période : choisissez une période plus courte, ou le format texte.'
                : 'Plus de '.JournalExporter::TEXT_MAX.' notes sur cette période : choisissez une période plus courte.');

            return $this->redirectToRoute('app_journal_export');
        }
        $months = $this->exporter->grouped($notes);
        $name = 'kiini-sawa-journal-'.date('Y-m-d');
        if ('pdf' === $format) {
            $response = new Response($this->exporter->pdf($user, $months, $label, $collection?->getName(), \count($notes)), 200, ['Content-Type' => 'application/pdf']);
            $file = $name.'.pdf';
        } else {
            $response = new Response($this->exporter->text($user, $months, $label, $collection?->getName(), \count($notes)), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
            $file = $name.'.txt';
        }
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file));
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    private function user(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
