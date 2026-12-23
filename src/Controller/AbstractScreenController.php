<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\MaintenanceInput;
use App\Session\ErpSession;
use App\Session\MaintenanceFormState;
use App\View\ErpView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Login redirect, form token check and menu links that every ERP screen needs. */
abstract class AbstractScreenController
{
    protected const MAIN_MENU = '/Mnu0000.php?Id=0000';
    protected const MODULE_MENU = '/Mnu0000.php?Id=1000';

    public function __construct(protected readonly ErpSession $session, protected readonly ErpView $views)
    {
    }

    protected function redirectToLogin(): RedirectResponse
    {
        return new RedirectResponse('/index.php');
    }

    /** Opens the state of one screen. A POST needs the token of that screen. */
    protected function openForm(Request $request, MaintenanceInput $input, string $scope): MaintenanceFormState
    {
        $form = new MaintenanceFormState($this->session, $scope);
        if ($request->isMethod('POST') && !$form->isValidToken($input->value('_token'))) {
            throw new AccessDeniedHttpException('El formulario ha vencido. Recargue la página.');
        }

        return $form;
    }
}
