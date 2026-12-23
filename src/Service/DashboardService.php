<?php

declare(strict_types=1);

namespace App\Service;

use App\Enum\ProductionStage;
use App\Repository\DashboardRepository;
use App\Repository\ModulePermissionRepository;

/** Reports of the start page. A user sees a report only with permission for a screen that shows the same data. */
final class DashboardService
{
    private const ORDER_SCREENS = ['ERP2010', 'ERP3020', 'ERP4070', 'ERP6010'];
    private const AMOUNT_SCREENS = ['ERP2010', 'ERP6010'];
    private const PRODUCT_SCREENS = ['ERP2010', 'ERP3020', 'ERP4070'];
    private const PRODUCTION_SCREENS = ['ERP4000', 'ERP4070'];
    private const PAYABLE_SCREENS = ['ERP7010'];
    private const MONTHS = 12;
    private const RANKING_SIZE = 5;
    private const MONTH_NAMES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Set', 'Oct', 'Nov', 'Dic'];

    public function __construct(private readonly DashboardRepository $dashboard, private readonly ModulePermissionRepository $permissions)
    {
    }

    /**
     * @return array{
     *     tiles: list<array{label: string, value: float|int, money: bool, note: string}>,
     *     months: array{columns: list<array{label: string, orders: int, amount: float}>, ticks: list<float>}|null,
     *     rankings: list<array{title: string, note: string, money: bool, rows: list<array{label: string, value: float|int}>}>
     * }
     */
    public function reports(string $user, \DateTimeImmutable $today): array
    {
        $tiles = $rankings = [];
        $months = null;
        $showsAmounts = $this->allowsAny($user, self::AMOUNT_SCREENS);

        if ($this->allowsAny($user, self::ORDER_SCREENS)) {
            $statuses = $this->dashboard->ordersByStatus();
            $open = array_diff_key($statuses, ['delivered' => true]);
            $tiles[] = ['label' => 'Pedidos por entregar', 'value' => array_sum(array_column($open, 'orders')), 'money' => false, 'note' => 'Pedidos sin despachar'];
            $tiles[] = ['label' => 'Pedidos vencidos', 'value' => $this->dashboard->overdueOrders($today->format('Y-m-d')), 'money' => false, 'note' => 'Por entregar con fecha de entrega pasada'];
            if ($showsAmounts) {
                $tiles[] = ['label' => 'Monto por entregar', 'value' => array_sum(array_column($open, 'amount')), 'money' => true, 'note' => 'Total de los pedidos sin despachar'];
            }
            $rows = [];
            foreach (['planning' => 'Por planificar', 'production' => 'En producción', 'dispatch' => 'Por despachar', 'delivered' => 'Entregados'] as $status => $label) {
                $rows[] = ['label' => $label, 'value' => $statuses[$status]['orders'] ?? 0];
            }
            $rankings[] = ['title' => 'Estado de los pedidos', 'note' => 'Cantidad de pedidos en cada etapa', 'money' => false, 'rows' => $rows];
        }
        if ($showsAmounts) {
            $months = $this->months();
        }
        if ($this->allowsAny($user, self::PRODUCTION_SCREENS)) {
            $units = $this->dashboard->pendingUnitsByStage();
            $rows = array_map(static fn (ProductionStage $stage): array => ['label' => match ($stage) {
                ProductionStage::Pending => 'Sin iniciar',
                ProductionStage::Dyeing => 'Teñido',
                ProductionStage::Preparation => 'Preparación',
                ProductionStage::Weaving => 'Tejido',
                ProductionStage::Assembly => 'Ensamblaje',
                ProductionStage::Finishing => 'Acabado',
            }, 'value' => $units[$stage->value] ?? 0], ProductionStage::cases());
            $rankings[] = ['title' => 'Producción por proceso', 'note' => 'Unidades pendientes según su proceso actual', 'money' => false, 'rows' => $rows];
        }
        if ($this->allowsAny($user, self::PRODUCT_SCREENS)) {
            $rankings[] = ['title' => 'Productos más pedidos', 'note' => 'Los '.self::RANKING_SIZE.' productos con más unidades, en todos los pedidos', 'money' => false,
                'rows' => $this->dashboard->topProducts(self::RANKING_SIZE)];
        }
        if ($this->allowsAny($user, self::PAYABLE_SCREENS)) {
            $suppliers = $this->dashboard->payablesBySupplier();
            $tiles[] = ['label' => 'Facturas por pagar', 'value' => array_sum(array_column($suppliers, 'value')), 'money' => true, 'note' => 'Deuda pendiente con proveedores'];
            $rankings[] = ['title' => 'Deuda por proveedor', 'note' => 'Los '.self::RANKING_SIZE.' proveedores con mayor monto pendiente', 'money' => true,
                'rows' => \array_slice($suppliers, 0, self::RANKING_SIZE)];
        }

        return ['tiles' => $tiles, 'months' => $months, 'rankings' => $rankings];
    }

    /**
     * The period ends in the last month with orders, because delivery dates can be in the future.
     *
     * @return array{columns: list<array{label: string, orders: int, amount: float}>, ticks: list<float>}
     */
    private function months(): array
    {
        $totals = $this->dashboard->ordersByMonth(self::MONTHS);
        if ([] === $totals) {
            return ['columns' => [], 'ticks' => []];
        }
        $last = new \DateTimeImmutable(max(array_keys($totals)).'-01');
        $columns = [];
        for ($offset = self::MONTHS - 1; $offset >= 0; --$offset) {
            $month = $last->modify("-$offset months");
            $columns[] = ['label' => self::MONTH_NAMES[(int) $month->format('n') - 1].' '.$month->format('Y')]
                + ($totals[$month->format('Y-m')] ?? ['orders' => 0, 'amount' => 0.0]);
        }

        return ['columns' => $columns, 'ticks' => $this->ticks(max(array_column($columns, 'amount')))];
    }

    /** @return list<float> axis values from 0 to a round number that is not lower than the maximum */
    private function ticks(float $maximum): array
    {
        $rough = max($maximum, 4) / 4;
        $magnitude = 10 ** floor(log10($rough));
        $step = $magnitude * 10;
        foreach ([1, 2, 5] as $factor) {
            if ($factor * $magnitude >= $rough) {
                $step = $factor * $magnitude;
                break;
            }
        }

        return array_map(floatval(...), range(0, ceil(max($maximum, 4) / $step) * $step, $step));
    }

    /** @param list<string> $screens */
    private function allowsAny(string $user, array $screens): bool
    {
        return array_any($screens, fn (string $screen): bool => $this->permissions->allows($user, $screen));
    }
}
