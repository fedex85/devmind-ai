<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Incident\Domain\IngestKeyId;
use App\Incident\Domain\IngestLimiter;
use App\Incident\Domain\IngestLimitExceeded;

final class FakeIngestLimiter implements IngestLimiter
{
    public ?IngestLimitExceeded $failure = null;

    public function consume(IngestKeyId $keyId): void
    {
        if (null !== $this->failure) {
            throw $this->failure;
        }
    }
}
