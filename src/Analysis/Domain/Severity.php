<?php

declare(strict_types=1);

namespace App\Analysis\Domain;

enum Severity: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';
}
