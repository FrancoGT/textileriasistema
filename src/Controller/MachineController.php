<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\MachineData;
use App\Http\MaintenanceInput;
use App\Http\MaintenanceInputResolver;
use App\Service\MachineService;
use App\Session\ErpSession;
use App\View\ErpView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class MachineController extends AbstractScreenController
{
    public function __construct(
        private readonly MachineService $machines,
        ErpSession $session,
        ErpView $views,
    ) {
        parent::__construct($session, $views);
    }

    #[Route('/ERP1040.php', name: 'app_machines', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, #[MapRequestPayload(resolver: MaintenanceInputResolver::class)] MaintenanceInput $input): Response
    {
        $user = $this->session->user();
        if ('' === $user) {
            return $this->redirectToLogin();
        }
        $options = $this->machines->options($user);
        $form = $this->openForm($request, $input, 'machines');
        if ('Salir' === $input->action) {
            return new RedirectResponse(self::MODULE_MENU);
        }
        $data = ['scBehavior' => '0', 'saCodMaq' => $this->machines->choices($user),
            'saEstado' => $options['statuses'], 'saTipo' => $options['types'],
            'scCodMaq' => '', 'scNomMaq' => '', 'scEstado' => '', 'scTipo' => '',
            'maintenanceToken' => $form->token(), 'maintenanceMessage' => $form->takeFlash()];
        $status = 200;
        try {
            if ('Nuevo' === $input->action) {
                $form->open(null);
                $data['scBehavior'] = '2';
            } elseif ('Aplicar' === $input->action) {
                $form->close();
                $row = $this->machines->find($user, $input->value('pcCodMaq'));
                $form->open($row['code']);
                $data = array_replace($data, ['scBehavior' => '1', 'scCodMaq' => $row['code'], 'scNomMaq' => $row['description'],
                    'scEstado' => $row['status'], 'scTipo' => $row['type']]);
            } elseif ('Grabar' === $input->action) {
                $code = $form->openedCode($input->value('pcCodMaq'));
                $data = array_replace($data, ['scBehavior' => null === $code ? '2' : '1', 'scCodMaq' => $code ?? '',
                    'scNomMaq' => $input->value('pcNomMaq'), 'scEstado' => $input->value('pcEstado'), 'scTipo' => $input->value('pcTipo')]);
                $this->machines->save($user, $code, new MachineData($data['scNomMaq'], $data['scEstado'], $data['scTipo']));
                $form->close();
                $form->flash('Grabación conforme.');

                return new RedirectResponse('/ERP1040.php', 303);
            } else {
                $form->close();
            }
        } catch (\DomainException $exception) {
            $data['maintenanceMessage'] = $exception->getMessage();
            $status = 422;
        }

        return $this->views->render('ERP1040', $data, $status);
    }
}
