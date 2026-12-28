<?php

declare(strict_types=1);

namespace App\Incident\Domain;

enum IncidentStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
}
