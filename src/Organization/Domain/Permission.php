<?php

declare(strict_types=1);

namespace App\Organization\Domain;

enum Permission: string
{
    case ViewProjects = 'projects.view';
    case RegisterProject = 'projects.register';
    case ManageMembers = 'members.manage';
    case SyncRepositories = 'repositories.sync';
    case RunAnalysis = 'analysis.run';
    case ManageIncidents = 'incidents.manage';
    case ManageIngestKeys = 'ingest_keys.manage';
}
