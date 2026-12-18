<?php

declare(strict_types=1);

namespace App\Health\Domain;

enum Status: string
{
    case Up = 'up';
    case Down = 'down';
}
