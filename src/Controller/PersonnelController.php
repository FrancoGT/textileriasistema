<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\PersonnelData;
use App\Http\MaintenanceInput;
use App\Http\MaintenanceInputResolver;
use App\Service\PersonnelService;
use App\Session\ErpSession;
use App\View\ErpView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class PersonnelController extends AbstractScreenController
{
    public function __construct(
        private readonly PersonnelService $people,
        ErpSession $session,
        ErpView $views,
    ) {
        parent::__construct($session, $views);
    }

    #[Route('/ERP1000.php', name: 'app_personnel', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, #[MapRequestPayload(resolver: MaintenanceInputResolver::class)] MaintenanceInput $input): Response
    {
        $user = $this->session->user();
        if ('' === $user) {
            return $this->redirectToLogin();
        }
        $choices = $this->people->choices($user);
        $form = $this->openForm($request, $input, 'personnel');
        $action = $input->action;
        if ('Salir' === $action) {
            return new RedirectResponse(self::MODULE_MENU);
        }
        $options = $this->people->options($user);
        $data = ['scBehavior' => '0', 'saCodPer' => $choices,
            'saSexo' => $options['sexes'], 'saEstCiv' => $options['civilStatuses'],
            'saEstado' => $options['statuses'], 'maintenanceToken' => $form->token(),
            'scCodPer' => '', 'scNombre' => '', 'scDirecc' => '', 'scEmail' => '', 'scNroDni' => '',
            'scSexo' => '', 'scEstCiv' => '', 'scEstado' => '',
            'maintenanceMessage' => $form->takeFlash()];
        $status = 200;
        try {
            if ('Nuevo' === $action) {
                $form->open(null);
                $data['scBehavior'] = '2';
            } elseif ('Aplicar' === $action || 'Aceptar' === $request->query->get('Id')) {
                $form->close();
                $code = 'Aceptar' === $request->query->get('Id') ? (string) $this->session->get('pcCodPer') : $input->value('pcCodPer');
                $row = $this->people->find($user, $code);
                $form->open($code);
                $this->session->set('pcCodPer', $code);
                $data = array_replace($data, ['scBehavior' => '1', 'scCodPer' => $code,
                    'scNombre' => $row['name'], 'scDirecc' => $row['address'], 'scEmail' => $row['email'],
                    'scNroDni' => $row['dni'], 'scSexo' => $row['sex'], 'scEstCiv' => $row['civil_status'], 'scEstado' => $row['status']]);
            } elseif ('Grabar' === $action) {
                $code = $form->openedCode($input->value('pcCodPer'), 'Seleccione un empleado o pulse Nuevo antes de grabar.');
                $data = array_replace($data, ['scBehavior' => null === $code ? '2' : '1',
                    'scCodPer' => $code ?? '', 'scNombre' => $input->value('pcNombre'), 'scDirecc' => $input->value('pcDirecc'),
                    'scEmail' => $input->value('pcEmail'), 'scNroDni' => $input->value('pcNroDni'), 'scSexo' => $input->value('pcSexo'),
                    'scEstCiv' => $input->value('pcEstCiv'), 'scEstado' => $input->value('pcEstado')]);
                $this->people->save($user, $code, new PersonnelData(
                    $input->value('pcNombre'), $input->value('pcDirecc'), $input->value('pcEmail'), $input->value('pcNroDni'),
                    $input->value('pcSexo'), $input->value('pcEstCiv'), $input->value('pcEstado'),
                ));
                $form->close();
                $form->flash('Grabación conforme.');

                return new RedirectResponse('/ERP1000.php', 303);
            } else {
                $form->close();
            }
        } catch (\DomainException $exception) {
            $data['maintenanceMessage'] = $exception->getMessage();
            $status = 422;
        }

        return $this->views->render('ERP1000', $data, $status);
    }
}
