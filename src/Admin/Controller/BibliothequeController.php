<?php

namespace App\Admin\Controller;

use App\Admin\Service\Bibliotheque;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Bibliothèque des documents KIINI : le livre, les présentations et les manuels, thème par thème (voir Bibliotheque). */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/bibliotheque')]
class BibliothequeController extends AbstractController
{
    public function __construct(private readonly Bibliotheque $library)
    {
    }

    #[Route('', name: 'admin_library', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/bibliotheque/index.html.twig', ['themes' => $this->library->themes()]);
    }

    #[Route('/nouveau-theme', name: 'admin_library_new_theme', methods: ['POST'])]
    public function newTheme(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('library_theme', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $name = $this->library->createTheme($request->request->getString('name'));
            $this->addFlash('success', sprintf('Le thème « %s » est créé, avec ses sept dossiers.', $name));

            return $this->redirectToRoute('admin_library_theme', ['theme' => Bibliotheque::slug($name)]);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('admin_library');
        }
    }

    #[Route('/{theme}', name: 'admin_library_theme', requirements: ['theme' => '[a-z0-9\-]+'], methods: ['GET'])]
    public function theme(string $theme): Response
    {
        $name = $this->library->themeName($theme) ?? throw $this->createNotFoundException();

        return $this->render('admin/bibliotheque/theme.html.twig', [
            'theme' => ['name' => $name, 'slug' => $theme],
            'supports' => $this->library->supports($name),
            'extensions' => Bibliotheque::EXTENSIONS,
            'description_max' => Bibliotheque::DESCRIPTION_MAX,
        ]);
    }

    #[Route('/{theme}/envoyer', name: 'admin_library_upload', requirements: ['theme' => '[a-z0-9\-]+'], methods: ['POST'])]
    public function upload(string $theme, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('library_upload', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            $this->addFlash('error', 'Aucun fichier reçu. Choisissez un fichier, puis recommencez.');
        } else {
            try {
                $name = $this->library->store($theme, $request->request->getString('support'), $file, $request->request->getString('description'));
                $this->addFlash('success', sprintf('« %s » est rangé. C\'est désormais la version en cours.', $name));
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_library_theme', ['theme' => $theme]);
    }

    #[Route('/{theme}/description', name: 'admin_library_description', requirements: ['theme' => '[a-z0-9\-]+'], methods: ['POST'])]
    public function description(string $theme, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('library_description', $request->request->getString('_csrf_token'))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->library->saveDescription($theme, $request->request->getString('support'), $request->request->getString('base'), $request->request->getString('description'));
            $this->addFlash('success', 'La description est enregistrée.');
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('admin_library_theme', ['theme' => $theme]);
    }

    #[Route('/{theme}/kit.zip', name: 'admin_library_kit', requirements: ['theme' => '[a-z0-9\-]+'], methods: ['GET'])]
    public function kit(string $theme): Response
    {
        $name = $this->library->themeName($theme) ?? throw $this->createNotFoundException();
        $zip = $this->library->zip($theme) ?? throw $this->createNotFoundException();
        $response = new BinaryFileResponse($zip);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'Kit '.$name.' '.date('Y-m-d').'.zip', 'kit-'.$theme.'.zip');
        $response->deleteFileAfterSend();

        return $response;
    }

    #[Route('/{theme}/{support}/{file}', name: 'admin_library_file', requirements: ['theme' => '[a-z0-9\-]+', 'support' => '[a-z0-9\-]+', 'file' => '[^/]+'], methods: ['GET'])]
    public function download(string $theme, string $support, string $file): Response
    {
        $path = $this->library->path($theme, $support, $file) ?? throw $this->createNotFoundException();
        $response = new BinaryFileResponse($path);
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $file) ?: 'document';
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file, $ascii);

        return $response;
    }
}
