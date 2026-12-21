<?php

declare(strict_types=1);

namespace App\Git\Domain;

final readonly class Branch
{
    public function __construct(
        public string $name,
        public BranchKind $kind,
        public string $headSha,
    ) {
    }
}
