<?php

declare(strict_types=1);

namespace App\Incident\Domain;

enum SuggestionStatus: string
{
    case Pending = 'pending';
    case Completed = 'completed';
    case Failed = 'failed';
}
