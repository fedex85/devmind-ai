<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure\Persistence\Mongo\Document;

/**
 * Modelo de persistencia de MongoDB (mapeado por XML). El informe va embebido como un objeto.
 */
class FileAnalysisDocument
{
    public ?string $id = null;

    public string $status = 'pending';

    public ?string $sha = null;

    public ?string $model = null;

    /** @var array{score: int, summary: string, findings: list<array{line: ?int, severity: string, title: string, explanation: string, suggestion: string}>}|null */
    public ?array $report = null;

    public ?string $error = null;

    public ?\DateTimeImmutable $requestedAt = null;

    public ?\DateTimeImmutable $finishedAt = null;

    public function __construct(
        public string $organizationId,
        public string $projectId,
        public string $path,
    ) {
    }
}
