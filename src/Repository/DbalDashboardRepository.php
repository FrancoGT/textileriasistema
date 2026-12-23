<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

final class DbalDashboardRepository implements DashboardRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function ordersByStatus(): array
    {
        return $this->totals("SELECT CASE WHEN CESTADO = 'I' THEN 'delivered' WHEN CESTADOPL = 'I' THEN 'planning'
                WHEN CESTADOPR = 'P' THEN 'production' ELSE 'dispatch' END AS STATUS, COUNT(*), COALESCE(SUM(NTOTAL), 0)
            FROM E01CPED GROUP BY STATUS");
    }

    public function overdueOrders(string $today): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM E01CPED WHERE CESTADO = 'A' AND YEAR(DFECLIS) > 0 AND DFECLIS < :today", ['today' => $today]);
    }

    public function ordersByMonth(int $limit): array
    {
        return $this->totals("SELECT DATE_FORMAT(DFECLIS, '%Y-%m') AS MONTH, COUNT(*), COALESCE(SUM(NTOTAL), 0)
            FROM E01CPED WHERE YEAR(DFECLIS) > 0 GROUP BY MONTH ORDER BY MONTH DESC LIMIT :limit", $limit);
    }

    public function pendingUnitsByStage(): array
    {
        // A line in the last process (E) whose status is also E has no work left.
        return array_map(intval(...), $this->connection->fetchAllKeyValue("SELECT D.CPROCESO, SUM(D.NCANT) FROM E01DPED D
            INNER JOIN E01CPED C ON C.CCODPED = D.CCODPED
            WHERE C.CESTADO = 'A' AND C.CESTADOPR = 'P' AND NOT (D.CPROCESO = 'E' AND D.CESTADOPR = 'E') GROUP BY D.CPROCESO"));
    }

    public function topProducts(int $limit): array
    {
        return $this->ranking('SELECT P.CDESCRI, SUM(D.NCANT) AS TOTAL FROM E01DPED D INNER JOIN E01MPROD P ON P.CCODPROD = D.CCODPROD
            GROUP BY P.CCODPROD, P.CDESCRI HAVING TOTAL > 0 ORDER BY TOTAL DESC, P.CCODPROD LIMIT :limit', ['limit' => $limit]);
    }

    public function payablesBySupplier(): array
    {
        return $this->ranking("SELECT P.cNombre, SUM(D.NCANT * I.nPrecio) AS TOTAL FROM E01CCOM C
            INNER JOIN E01MPRV P ON P.cCodPrv = C.cCodPrv INNER JOIN E02DCOM D ON D.CCODCOM = C.cCodCom
            INNER JOIN E01MINS I ON I.cCodIns = D.CCODINS
            WHERE C.cEstado = 'A' GROUP BY P.cCodPrv, P.cNombre HAVING TOTAL > 0 ORDER BY TOTAL DESC, P.cCodPrv");
    }

    /** @return array<string, array{orders: int, amount: float}> */
    private function totals(string $sql, ?int $limit = null): array
    {
        $totals = [];
        $parameters = null === $limit ? [] : ['limit' => $limit];
        foreach ($this->connection->fetchAllNumeric($sql, $parameters, array_map(static fn (): ParameterType => ParameterType::INTEGER, $parameters)) as [$key, $orders, $amount]) {
            $totals[(string) $key] = ['orders' => (int) $orders, 'amount' => (float) $amount];
        }

        return $totals;
    }

    /**
     * @param array<string, int> $parameters
     *
     * @return list<array{label: string, value: float}>
     */
    private function ranking(string $sql, array $parameters = []): array
    {
        return array_map(static fn (array $row): array => ['label' => (string) $row[0], 'value' => (float) $row[1]],
            $this->connection->fetchAllNumeric($sql, $parameters, array_map(static fn (): ParameterType => ParameterType::INTEGER, $parameters)));
    }
}
