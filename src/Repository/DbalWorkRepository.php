<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\DBAL\Connection;

final class DbalWorkRepository implements WorkRepository
{
    public function __construct(private readonly Connection $connection, private readonly TransactionalTables $tables)
    {
    }

    public function activeJob(string $person): ?array
    {
        // The legacy screen showed the first machine of E01MMAQ instead of the machine of the job.
        $row = $this->connection->fetchAssociative(
            "SELECT T.CCODPED, T.CCODPROD, T.CCODMAQ, T.CCODPER, P.CNOMBRE, R.CDESCRI AS PRODUCTO, D.NCANT, C.cDescri AS PROCESO,
                    M.CDESCRI AS MAQUINA, Y.cDescri AS TIPO
             FROM E01TRABAJO T
             LEFT JOIN E01MPER P ON P.CCODPER = T.CCODPER
             LEFT JOIN E01MPROD R ON R.CCODPROD = T.CCODPROD
             LEFT JOIN E01DPED D ON D.CCODPED = T.CCODPED AND D.CCODPROD = T.CCODPROD
             LEFT JOIN V_E01TTAB C ON C.cCodigo = T.CPROCESO AND C.cCodTab = '012'
             LEFT JOIN E01MMAQ M ON M.CCODMAQ = T.CCODMAQ
             LEFT JOIN V_E01TTAB Y ON Y.cCodigo = M.CTIPO AND Y.cCodTab = '005'
             WHERE T.CCODPER = :person AND T.CESTADO = 'A'
             ORDER BY T.TMODIFI LIMIT 1",
            ['person' => $person],
        );
        if (false === $row) {
            return null;
        }

        return ['order' => (string) $row['CCODPED'], 'product' => (string) $row['CCODPROD'], 'machine' => (string) $row['CCODMAQ'],
            'person' => (string) $row['CCODPER'], 'name' => (string) $row['CNOMBRE'], 'description' => (string) $row['PRODUCTO'],
            'quantity' => (string) $row['NCANT'], 'process' => (string) $row['PROCESO'], 'machineDescription' => (string) $row['MAQUINA'],
            'machineType' => (string) $row['TIPO']];
    }

    public function finish(string $order, string $product, string $machine, string $person): void
    {
        $this->tables->requireInnoDb('E01TRABAJO', 'E01MAQ', 'E01PER', 'E01DPED', 'E01CPED', 'E01MMAQ', 'E01MPER');
        $this->connection->transactional(function () use ($order, $product, $machine, $person): void {
            $job = ['CCODPED' => $order, 'CCODPROD' => $product, 'CCODMAQ' => $machine, 'CCODPER' => $person];
            $active = $this->connection->fetchOne(
                "SELECT COUNT(*) FROM E01TRABAJO WHERE CCODPED = :CCODPED AND CCODPROD = :CCODPROD AND CCODMAQ = :CCODMAQ AND CCODPER = :CCODPER AND CESTADO = 'A' FOR UPDATE",
                $job,
            );
            if (0 === (int) $active) {
                throw new \DomainException('El trabajo ya fue terminado.');
            }
            $line = ['CCODPED' => $order, 'CCODPROD' => $product, 'CESTADO' => 'A'];
            $this->connection->update('E01MAQ', ['CESTADOOP' => 'L'], $line + ['CCODMAQ' => $machine]);
            $this->connection->update('E01PER', ['CESTADOOP' => 'L'], $line + ['CCODPER' => $person]);
            $this->connection->update('E01TRABAJO', ['CESTADO' => 'I'], $job);
            $this->connection->update('E01DPED', ['CESTADOPR' => 'E'], ['CCODPED' => $order, 'CCODPROD' => $product]);
            $unfinished = $this->connection->fetchOne(
                "SELECT COUNT(*) FROM E01DPED WHERE CCODPED = :order AND (CESTADOPR <> 'E' OR CPROCESO <> 'E')",
                ['order' => $order],
            );
            if (0 !== (int) $unfinished) {
                return;
            }
            $this->connection->update('E01CPED', ['CESTADOPR' => 'E'], ['CCODPED' => $order]);
            $this->connection->executeStatement(
                "UPDATE E01MPER SET CESTADOOP = 'L' WHERE CCODPER IN (SELECT CCODPER FROM E01PER WHERE CCODPED = :order AND CESTADO = 'A')",
                ['order' => $order],
            );
            $this->connection->executeStatement(
                "UPDATE E01MMAQ SET CESTADOOP = 'L' WHERE CCODMAQ IN (SELECT CCODMAQ FROM E01MAQ WHERE CCODPED = :order AND CESTADO = 'A')",
                ['order' => $order],
            );
            $this->connection->update('E01PER', ['CESTADO' => 'I'], ['CCODPED' => $order]);
            $this->connection->update('E01MAQ', ['CESTADO' => 'I'], ['CCODPED' => $order]);
        });
    }
}
