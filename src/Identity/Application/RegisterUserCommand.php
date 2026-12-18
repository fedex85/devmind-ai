<?php

declare(strict_types=1);

namespace App\Identity\Application;

final readonly class RegisterUserCommand
{
    public function __construct(
        public string $email,
        #[\SensitiveParameter] public string $plainPassword,
    ) {
    }
}
