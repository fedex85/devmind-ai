<?php

declare(strict_types=1);

namespace App\Health\Domain;

final readonly class HealthReport
{
    /**
     * @param list<ProbeResult> $results
     */
    public function __construct(public array $results)
    {
    }

    public function status(): Status
    {
        foreach ($this->results as $result) {
            if (Status::Down === $result->status) {
                return Status::Down;
            }
        }

        return Status::Up;
    }

    public function isHealthy(): bool
    {
        return Status::Up === $this->status();
    }

    /**
     * @return array{status: string, checks: array<string, array{status: string, detail: string}>}
     */
    public function toArray(): array
    {
        $checks = [];
        foreach ($this->results as $result) {
            $checks[$result->name] = [
                'status' => $result->status->value,
                'detail' => $result->detail,
            ];
        }

        return [
            'status' => $this->status()->value,
            'checks' => $checks,
        ];
    }
}
