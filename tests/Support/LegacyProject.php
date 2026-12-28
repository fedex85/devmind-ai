<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Organization\Domain\OrganizationId;
use App\Project\Domain\Project;
use App\Project\Domain\ProjectId;

/**
 * Proyecto registrado antes de exigir GitHub: su URL ya no pasaría `Project::register`,
 * pero puede seguir en la base de datos.
 */
final class LegacyProject
{
    public static function withUrl(OrganizationId $organizationId, string $url): Project
    {
        $project = Project::register(ProjectId::generate(), $organizationId, 'API de pagos', 'https://github.com/acme/legacy', new \DateTimeImmutable('2026-12-01T09:00:00+00:00'));
        (new \ReflectionProperty(Project::class, 'repositoryUrl'))->setValue($project, $url);

        return $project;
    }
}
