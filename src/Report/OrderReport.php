<?php

declare(strict_types=1);

namespace App\Report;

interface OrderReport
{
    /**
     * @param list<list<string>> $lines order, product, description, quantity, date
     *
     * @return string file content
     */
    public function render(array $lines): string;
}
