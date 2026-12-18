<?php

declare(strict_types=1);

namespace App\Health\Infrastructure\Probe;

use App\Health\Domain\DependencyProbe;
use App\Health\Domain\ProbeResult;

final readonly class PhpRuntimeProbe implements DependencyProbe
{
    public function __construct(
        private string $minimumVersion,
        private string $currentVersion = \PHP_VERSION,
    ) {
    }

    public function name(): string
    {
        return 'php';
    }

    public function check(): ProbeResult
    {
        if (version_compare($this->currentVersion, $this->minimumVersion, '>=')) {
            return ProbeResult::up($this->name());
        }

        // No se revelan números de versión: es información útil para un atacante (OWASP A05).
        return ProbeResult::down($this->name(), 'runtime below required version');
    }
}
