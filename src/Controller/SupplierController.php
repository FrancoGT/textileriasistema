<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\SupplierData;
use App\Http\MaintenanceInput;
use App\Http\MaintenanceInputResolver;
use App\Service\SupplierService;
use App\Session\ErpSession;
use App\View\ErpView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class SupplierController extends AbstractScreenController
{
    public function __construct(
        private readonly SupplierService $suppliers,
        ErpSession $session,
        ErpView $views,
    ) {
        parent::__construct($session, $views);
    }

    #[Route('/ERP1060.php', name: 'app_suppliers', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, #[MapRequestPayload(resolver: MaintenanceInputResolver::class)] MaintenanceInput $input): Response
    {
        $user = $this->session->user();
        if ('' === $user) {
            return $this->redirectToLogin();
        }
        $rows = $this->suppliers->all($user);
        $form = $this->openForm($request, $input, 'suppliers');
        if ('Salir' === $input->action) {
            return new RedirectResponse(self::MAIN_MENU);
        }
        $options = $this->suppliers->options($user);
        $data = ['scBehavior' => '0', 'saData' => $rows, 'saTipos' => $options['productionLines'],
            'saTipPer' => $options['personTypes'], 'saArsTip' => [], 'flag' => 'nuevo',
            'maintenanceToken' => $form->token(),
            'scCodPrv' => '', 'scNombre' => '', 'scDirecc' => '', 'scNroDni' => '', 'scNroRuc' => '',
            'scTipPer' => '', 'sdFecNac' => '', 'scTexCon' => '',
            'maintenanceMessage' => $form->takeFlash()];
        $status = 200;
        try {
            if ('Nuevo' === $input->action) {
                $form->open(null);
                $data['scBehavior'] = '1';
            } elseif ('Editar' === $input->action) {
                $form->close();
                $code = $input->value('pcCodPrv');
                $row = $this->suppliers->find($user, $code);
                $form->open($code);
                $data = array_replace($data, ['scBehavior' => '1', 'flag' => 'editar', 'scCodPrv' => $code,
                    'scNombre' => $row['name'], 'scDirecc' => $row['address'], 'scNroDni' => $row['dni'],
                    'scNroRuc' => $row['ruc'], 'scTipPer' => $row['person_type'], 'sdFecNac' => $row['date'], 'scTexCon' => $row['notes'],
                    'saArsTip' => array_map(static fn (string $line): array => [$line], $row['production_lines'])]);
            } elseif ('Grabar' === $input->action) {
                $code = $form->openedCode($input->value('pcCodPrv'), 'Seleccione un proveedor o pulse Nuevo antes de grabar.');
                $data = array_replace($data, ['scBehavior' => '1', 'flag' => null === $code ? 'nuevo' : 'editar',
                    'scCodPrv' => $code ?? '', 'scNombre' => $input->value('pcNombre'), 'scDirecc' => $input->value('pcDirecc'),
                    'scNroDni' => $input->value('pcNroDni'), 'scNroRuc' => $input->value('pcNroRuc'), 'scTipPer' => $input->value('pcTipPer'),
                    'sdFecNac' => $input->value('pdFecNac'), 'scTexCon' => $input->value('pcTexCon'),
                    'saArsTip' => array_map(static fn (string $line): array => [$line], $input->productionLines)]);
                if (null !== $code) {
                    $row = $this->suppliers->find($user, $code);
                    $data = array_replace($data, ['scNombre' => $row['name'], 'scNroDni' => $row['dni'], 'scNroRuc' => $row['ruc'], 'scTipPer' => $row['person_type'], 'sdFecNac' => $row['date']]);
                }
                $this->suppliers->save($user, $code, new SupplierData(
                    $data['scNombre'], $data['scDirecc'], $data['scNroDni'], $data['scNroRuc'], $data['scTipPer'],
                    $data['sdFecNac'], $data['scTexCon'], $input->productionLines,
                ));
                $form->close();
                $form->flash('Proveedor grabado.');

                return new RedirectResponse('/ERP1060.php', 303);
            } else {
                $form->close();
            }
        } catch (\DomainException $exception) {
            $data['maintenanceMessage'] = $exception->getMessage();
            $status = 422;
        }

        return $this->views->render('ERP1060', $data, $status);
    }
}
