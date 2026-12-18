<?php

declare(strict_types=1);

namespace App\Project\Domain;

final class ProjectAlreadyRegistered extends \DomainException
{
    public static function withName(string $name): self
    {
        return new self(\sprintf('La organización ya tiene un proyecto llamado "%s".', $name));
    }
}
