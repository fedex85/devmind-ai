<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

enum AnalysisStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';
}
