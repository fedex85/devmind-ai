<?php

declare(strict_types=1);

namespace App\Incident\Infrastructure\RateLimit;

use App\Incident\Domain\IngestKeyId;
use App\Incident\Domain\IngestLimiter;
use App\Incident\Domain\IngestLimitExceeded;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Límite por clave con `symfony/rate-limiter`; los contadores viven en Redis (ver framework.yaml).
 */
final readonly class SymfonyIngestLimiter implements IngestLimiter
{
    public function __construct(
        #[Autowire(service: 'limiter.error_ingestion')]
        private RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function consume(IngestKeyId $keyId): void
    {
        $limit = $this->limiter->create($keyId->value)->consume();

        if (!$limit->isAccepted()) {
            throw IngestLimitExceeded::retryAfter($limit->getRetryAfter()->getTimestamp() - time());
        }
    }
}
