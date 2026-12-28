<?php

declare(strict_types=1);

namespace App\Analysis\Infrastructure\Persistence\Mongo;

use App\Analysis\Domain\AnalysisReport;
use App\Analysis\Domain\AnalysisStatus;
use App\Analysis\Domain\FileAnalyses;
use App\Analysis\Domain\FileAnalysis;
use App\Analysis\Domain\Finding;
use App\Analysis\Domain\Severity;
use App\Analysis\Infrastructure\Persistence\Mongo\Document\FileAnalysisDocument;
use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;
use Doctrine\ODM\MongoDB\DocumentManager;

final readonly class MongoFileAnalyses implements FileAnalyses
{
    public function __construct(private DocumentManager $documentManager)
    {
    }

    public function save(FileAnalysis $analysis): void
    {
        $document = $this->findDocument($analysis->organizationId, $analysis->projectId, $analysis->path);

        if (null === $document) {
            $document = new FileAnalysisDocument($analysis->organizationId->value, $analysis->projectId->value, $analysis->path);
            $this->documentManager->persist($document);
        }

        $document->status = $analysis->status->value;
        $document->sha = $analysis->sha;
        $document->model = $analysis->model;
        $document->report = null === $analysis->report ? null : [
            'score' => $analysis->report->score,
            'summary' => $analysis->report->summary,
            'findings' => array_map(
                static fn (Finding $finding): array => [
                    'line' => $finding->line,
                    'severity' => $finding->severity->value,
                    'title' => $finding->title,
                    'explanation' => $finding->explanation,
                    'suggestion' => $finding->suggestion,
                ],
                $analysis->report->findings,
            ),
        ];
        $document->error = $analysis->error;
        $document->requestedAt = $analysis->requestedAt;
        $document->finishedAt = $analysis->finishedAt;

        $this->documentManager->flush();
    }

    public function ofPath(OrganizationId $organizationId, ProjectId $projectId, string $path): ?FileAnalysis
    {
        $document = $this->findDocument($organizationId, $projectId, $path);

        return null === $document ? null : $this->toAnalysis($document);
    }

    public function ofProject(OrganizationId $organizationId, ProjectId $projectId): array
    {
        $documents = $this->documentManager->getRepository(FileAnalysisDocument::class)->findBy(
            ['organizationId' => $organizationId->value, 'projectId' => $projectId->value],
            ['path' => 'asc'],
        );

        return array_map($this->toAnalysis(...), $documents);
    }

    public function ofOrganization(OrganizationId $organizationId): array
    {
        $documents = $this->documentManager->getRepository(FileAnalysisDocument::class)->findBy(['organizationId' => $organizationId->value]);

        return array_map($this->toAnalysis(...), $documents);
    }

    private function findDocument(OrganizationId $organizationId, ProjectId $projectId, string $path): ?FileAnalysisDocument
    {
        return $this->documentManager->getRepository(FileAnalysisDocument::class)->findOneBy([
            'organizationId' => $organizationId->value,
            'projectId' => $projectId->value,
            'path' => $path,
        ]);
    }

    private function toAnalysis(FileAnalysisDocument $document): FileAnalysis
    {
        $report = $document->report;

        return new FileAnalysis(
            OrganizationId::fromString($document->organizationId),
            ProjectId::fromString($document->projectId),
            $document->path,
            AnalysisStatus::from($document->status),
            $document->sha,
            $document->model,
            null === $report ? null : new AnalysisReport(
                $report['score'],
                $report['summary'],
                array_map(
                    static fn (array $finding): Finding => new Finding(
                        $finding['line'],
                        Severity::from($finding['severity']),
                        $finding['title'],
                        $finding['explanation'],
                        $finding['suggestion'],
                    ),
                    $report['findings'],
                ),
            ),
            $document->error,
            $document->requestedAt ?? new \DateTimeImmutable('@0'),
            $document->finishedAt,
        );
    }
}
