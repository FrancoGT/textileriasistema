<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\AccountOwner;
use App\Http\MaintenanceInput;
use App\Http\MaintenanceInputResolver;
use App\Service\BankAccountService;
use App\Session\ErpSession;
use App\View\ErpView;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class BankAccountController extends AbstractScreenController
{
    public function __construct(
        private readonly BankAccountService $accounts,
        ErpSession $session,
        ErpView $views,
    ) {
        parent::__construct($session, $views);
    }

    #[Route('/ERP1094.php', name: 'app_bank_accounts', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, #[MapRequestPayload(resolver: MaintenanceInputResolver::class)] MaintenanceInput $input): Response
    {
        $user = $this->session->user();
        if ('' === $user) {
            return $this->redirectToLogin();
        }
        $this->accounts->assertGranted($user);
        $form = $this->openForm($request, $input, 'bank_accounts');
        if ('Salir' === $input->action) {
            return new RedirectResponse(self::MODULE_MENU);
        }
        $data = ['scBehavior' => '0', 'scTipo' => '', 'saCodPrv' => [], 'saCodBan' => [], 'scCodPrv' => '', 'scCodBan' => '', 'scNroCta' => '',
            'maintenanceToken' => $form->token(), 'maintenanceMessage' => $form->takeFlash()];
        $status = 200;
        try {
            if ('Nuevo' === $input->action) {
                $owner = AccountOwner::tryFrom($input->value('pcTipo')) ?? throw new \DomainException('Seleccione el tipo de cuenta.');
                $form->remember('owner', $owner->value);
                $data = $this->form($data, $user, $owner);
            } elseif ('Grabar' === $input->action) {
                $owner = AccountOwner::tryFrom((string) $form->recall('owner')) ?? throw new \DomainException('Seleccione el tipo de cuenta.');
                $code = $input->value($owner->field());
                $data = $this->form($data, $user, $owner);
                $data = array_replace($data, ['scCodPrv' => $input->value('pcCodPrv'), 'scCodBan' => $input->value('pcCodBan'), 'scNroCta' => $input->value('pcNroCta')]);
                $this->accounts->add($user, $owner, $code, $input->value('pcNroCta'));
                $form->remember('owner', null);
                $form->flash('Grabación conforme.');

                return new RedirectResponse('/ERP1094.php', 303);
            } else {
                $form->remember('owner', null);
            }
        } catch (\DomainException $exception) {
            $data['maintenanceMessage'] = $exception->getMessage();
            $status = 422;
        }

        return $this->views->render('ERP1094', $data, $status);
    }

    private function form(array $data, string $user, AccountOwner $owner): array
    {
        $key = AccountOwner::Supplier === $owner ? 'saCodPrv' : 'saCodBan';

        return array_replace($data, ['scBehavior' => '1', 'scTipo' => $owner->value, $key => $this->accounts->owners($user, $owner)]);
    }
}
