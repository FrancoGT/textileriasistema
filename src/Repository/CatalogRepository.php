<?php

declare(strict_types=1);

namespace App\Repository;

interface CatalogRepository
{
    /**
     * Entries of a catalog table (E01TTAB), ordered by description.
     *
     * @return list<array{0: string, 1: string}> code, description. $singleCharacter keeps the first character of the code
     */
    public function choices(string $table, bool $singleCharacter = false): array;
}
