<?php

declare(strict_types=1);

namespace App\Report;

interface OrderDocument
{
    /**
     * @param array{code: string, name: string, address: string, number: string, phone: string, saleValue: float, tax: float, total: float} $order
     * @param list<array{0: string, 1: string, 2: string, 3: string}> $lines description, unit price, quantity, total
     *
     * @return string file content
     */
    public function render(array $order, array $lines): string;
}
