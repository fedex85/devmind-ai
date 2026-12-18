<?php

declare(strict_types=1);

namespace App\Health\Infrastructure\Http;

use App\Health\Application\GetHealthReport;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/health', name: 'health', methods: ['GET'])]
final readonly class HealthController
{
    public function __construct(private GetHealthReport $getHealthReport)
    {
    }

    public function __invoke(): JsonResponse
    {
        $report = ($this->getHealthReport)();

        return new JsonResponse(
            $report->toArray(),
            $report->isHealthy() ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE,
        );
    }
}
