<?php

declare(strict_types=1);

namespace App\Repository;

use App\Enum\ProductionStage;
use Doctrine\DBAL\Connection;

final class DbalProductionRepository implements ProductionRepository
{
    public function __construct(private readonly Connection $connection, private readonly TransactionalTables $tables)
    {
    }

    public function plannedMachines(string $order, string $product): array
    {
        return $this->pairs(
            "SELECT A.CCODMAQ, B.CDESCRI FROM E01MAQ A INNER JOIN E01MMAQ B ON A.CCODMAQ = B.CCODMAQ
             WHERE A.CESTADOOP = 'L' AND A.CESTADO = 'A' AND A.CCODPED = :order AND A.CCODPROD = :product ORDER BY A.CCODMAQ",
            ['order' => $order, 'product' => $product],
        );
    }

    public function plannedStaff(string $order, string $product): array
    {
        return $this->pairs(
            "SELECT A.CCODPER, B.CNOMBRE FROM E01PER A INNER JOIN E01MPER B ON A.CCODPER = B.CCODPER
             WHERE A.CESTADOOP = 'L' AND A.CESTADO = 'A' AND A.CCODPED = :order AND A.CCODPROD = :product ORDER BY A.CCODPER",
            ['order' => $order, 'product' => $product],
        );
    }

    public function assign(string $order, string $product, ProductionStage $from, string $machine, string $person, string $user): void
    {
        $this->tables->requireInnoDb('E01TRABAJO', 'E01MAQ', 'E01PER', 'E01DPED');
        $this->connection->transactional(function () use ($order, $product, $from, $machine, $person, $user): void {
            $line = ['order' => $order, 'product' => $product];
            $stage = $this->connection->fetchOne('SELECT CPROCESO FROM E01DPED WHERE CCODPED = :order AND CCODPROD = :product FOR UPDATE', $line);
            if ($from->value !== $stage) {
                throw new \DomainException('El producto cambió de proceso. Vuelva a abrir el pedido.');
            }
            $this->occupy('E01MAQ', 'CCODMAQ', $machine, $line, 'La máquina ya no está libre para este producto.');
            $this->occupy('E01PER', 'CCODPER', $person, $line, 'La persona ya no está libre para este producto.');
            $next = $from->next();
            $this->connection->insert('E01TRABAJO', ['CCODPED' => $order, 'CCODPROD' => $product, 'CCODMAQ' => $machine,
                'CCODPER' => $person, 'CESTADO' => 'A', 'CPROCESO' => $next->value, 'CCODUSU' => $user]);
            $this->connection->update('E01DPED', ['CPROCESO' => $next->value, 'CESTADOPR' => 'P'], ['CCODPED' => $order, 'CCODPROD' => $product]);
        });
    }

    /** @param array{order: string, product: string} $line */
    private function occupy(string $table, string $column, string $code, array $line, string $message): void
    {
        $free = $this->connection->fetchOne(
            "SELECT $column FROM $table WHERE $column = :code AND CCODPED = :order AND CCODPROD = :product AND CESTADO = 'A' AND CESTADOOP = 'L' LIMIT 1 FOR UPDATE",
            ['code' => $code] + $line,
        );
        if (false === $free) {
            throw new \DomainException($message);
        }
        $this->connection->executeStatement(
            "UPDATE $table SET CESTADOOP = 'O' WHERE $column = :code AND CCODPED = :order AND CCODPROD = :product AND CESTADO = 'A'",
            ['code' => $code] + $line,
        );
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return list<array{0: string, 1: string}>
     */
    private function pairs(string $sql, array $parameters): array
    {
        return array_map(static fn (array $row): array => [(string) $row[0], (string) $row[1]], $this->connection->fetchAllNumeric($sql, $parameters));
    }
}
