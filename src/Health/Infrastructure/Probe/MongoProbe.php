<?php

declare(strict_types=1);

namespace App\Health\Infrastructure\Probe;

use App\Health\Domain\DependencyProbe;
use App\Health\Domain\ProbeResult;
use Doctrine\ODM\MongoDB\DocumentManager;

final readonly class MongoProbe implements DependencyProbe
{
    public function __construct(private DocumentManager $documentManager)
    {
    }

    public function name(): string
    {
        return 'mongo';
    }

    public function check(): ProbeResult
    {
        $this->documentManager->getClient()->selectDatabase('admin')->command(['ping' => 1]);

        return ProbeResult::up($this->name());
    }
}
