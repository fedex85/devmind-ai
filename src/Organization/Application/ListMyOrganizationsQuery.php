<?php

declare(strict_types=1);

namespace App\Organization\Application;

final readonly class ListMyOrganizationsQuery
{
    public function __construct(public string $userId)
    {
    }
}
