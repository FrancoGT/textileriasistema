<?php

declare(strict_types=1);

namespace App\Repository;

interface ModulePermissionRepository
{
    public function allows(string $user, string $option): bool;
}
