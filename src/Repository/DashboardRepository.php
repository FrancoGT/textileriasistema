<?php

declare(strict_types=1);

namespace App\Repository;

interface DashboardRepository
{
    /** @return array<string, array{orders: int, amount: float}> keyed by planning, production, dispatch and delivered; a status without orders is missing */
    public function ordersByStatus(): array;

    public function overdueOrders(string $today): int;

    /** @return array<string, array{orders: int, amount: float}> the latest months that have orders, keyed by YYYY-MM of the delivery date */
    public function ordersByMonth(int $limit): array;

    /** @return array<string, int> units that still have work to do, keyed by the value of ProductionStage */
    public function pendingUnitsByStage(): array;

    /** @return list<array{label: string, value: float}> */
    public function topProducts(int $limit): array;

    /** @return list<array{label: string, value: float}> unpaid amount of each supplier, the largest first */
    public function payablesBySupplier(): array;
}
