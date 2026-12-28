<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Estado del análisis de un archivo: uno por organización, proyecto y ruta.
 *
 * `sha`, `model` y `report` son los del último análisis correcto: se conservan mientras se repite
 * o si la repetición falla.
 */
final readonly class FileAnalysis
{
    /** Pasado este tiempo, un análisis pendiente se considera atascado y puede volver a pedirse. */
    private const IN_PROGRESS_FOR = '+5 minutes';

    public function __construct(
        public OrganizationId $organizationId,
        public ProjectId $projectId,
        public string $path,
        public AnalysisStatus $status,
        public ?string $sha,
        public ?string $model,
        public ?AnalysisReport $report,
        public ?string $error,
        public \DateTimeImmutable $requestedAt,
        public ?\DateTimeImmutable $finishedAt,
    ) {
    }

    public static function pending(
        OrganizationId $organizationId,
        ProjectId $projectId,
        string $path,
        \DateTimeImmutable $requestedAt,
        ?self $previous = null,
    ): self {
        return new self(
            $organizationId,
            $projectId,
            $path,
            AnalysisStatus::Pending,
            $previous?->sha,
            $previous?->model,
            $previous?->report,
            null,
            $requestedAt,
            null,
        );
    }

    public function completed(string $sha, string $model, AnalysisReport $report, \DateTimeImmutable $finishedAt): self
    {
        return new self($this->organizationId, $this->projectId, $this->path, AnalysisStatus::Completed, $sha, $model, $report, null, $this->requestedAt, $finishedAt);
    }

    /**
     * @param string $error mensaje del dominio, escrito para el usuario
     */
    public function failed(string $error, \DateTimeImmutable $finishedAt): self
    {
        return new self($this->organizationId, $this->projectId, $this->path, AnalysisStatus::Failed, $this->sha, $this->model, $this->report, $error, $this->requestedAt, $finishedAt);
    }

    public function isInProgress(\DateTimeImmutable $now): bool
    {
        return AnalysisStatus::Pending === $this->status && $now < $this->requestedAt->modify(self::IN_PROGRESS_FOR);
    }
}
