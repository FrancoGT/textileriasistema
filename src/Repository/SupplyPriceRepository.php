<?php

declare(strict_types=1);

namespace App\Repository;

interface SupplyPriceRepository
{
    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> code => code, description, unit, price */
    public function supplies(): array;
}
