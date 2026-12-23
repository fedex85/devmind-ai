<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\ProjectId;

/**
 * Puerto de salida: guarda y recupera análisis. Toda lectura exige la organización.
 */
interface FileAnalyses
{
    /**
     * Reemplaza el análisis de la misma organización, proyecto y ruta; si no hay, lo crea.
     */
    public function save(FileAnalysis $analysis): void;

    public function ofPath(OrganizationId $organizationId, ProjectId $projectId, string $path): ?FileAnalysis;

    /**
     * @return list<FileAnalysis> ordenados por ruta
     */
    public function ofProject(OrganizationId $organizationId, ProjectId $projectId): array;
}
