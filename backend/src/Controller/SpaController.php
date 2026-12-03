<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Serves the built Vue app for every non-API page, so links in emails (e.g. /requests/12) work. */
class SpaController extends AbstractController
{
    #[Route('/{path}', name: 'spa', requirements: ['path' => '^(?!api/|api$).*'], defaults: ['path' => ''], methods: ['GET'], priority: -100)]
    public function index(#[Autowire('%kernel.project_dir%')] string $projectDir): Response
    {
        $index = $projectDir.'/public/app/index.html';
        if (!is_file($index)) {
            return new Response('The frontend is not built yet. Run "npm run build" in frontend/.', Response::HTTP_SERVICE_UNAVAILABLE, ['Content-Type' => 'text/plain']);
        }

        return new Response(file_get_contents($index), Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
