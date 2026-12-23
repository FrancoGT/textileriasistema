<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\DashboardService;
use App\Session\ErpSession;
use App\View\ErpView;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class MenuController extends AbstractScreenController
{
    public function __construct(private readonly DashboardService $dashboard, ErpSession $session, ErpView $views)
    {
        parent::__construct($session, $views);
    }

    #[Route('/Mnu0000.php', name: 'app_menu', methods: ['GET'])]
    public function __invoke(): Response
    {
        $user = $this->session->user();
        if ('' === $user) {
            return $this->redirectToLogin();
        }

        return $this->views->render('Mnu0000', ['scCodigo' => $user, 'scNombre' => (string) $this->session->get('gcNombre'),
            'reports' => $this->dashboard->reports($user, new \DateTimeImmutable('today'))]);
    }
}
