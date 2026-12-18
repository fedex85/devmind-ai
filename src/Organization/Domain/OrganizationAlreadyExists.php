<?php

declare(strict_types=1);

namespace App\Organization\Domain;

final class OrganizationAlreadyExists extends \DomainException
{
    public static function withSlug(string $slug): self
    {
        return new self(\sprintf('Ya existe una organización con el slug "%s".', $slug));
    }
}
