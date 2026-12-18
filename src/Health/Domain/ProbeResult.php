<?php

declare(strict_types=1);

namespace App\Health\Domain;

final readonly class ProbeResult
{
    private function __construct(
        public string $name,
        public Status $status,
        public string $detail,
    ) {
    }

    public static function up(string $name, string $detail = ''): self
    {
        return new self($name, Status::Up, $detail);
    }

    public static function down(string $name, string $detail = ''): self
    {
        return new self($name, Status::Down, $detail);
    }
}
