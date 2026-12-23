<?php

declare(strict_types=1);

namespace App\Repository;

interface WorkRepository
{
    /**
     * @return array{order: string, product: string, machine: string, person: string, name: string, description: string,
     *     quantity: string, process: string, machineDescription: string, machineType: string}|null
     */
    public function activeJob(string $person): ?array;

    /**
     * Ends a job, frees its machine and staff member, and completes the order
     * when every line finished the last process.
     */
    public function finish(string $order, string $product, string $machine, string $person): void;
}
