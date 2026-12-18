<?php

declare(strict_types=1);

namespace App\Identity\Domain;

/**
 * Agregado raíz de identidad. El usuario es global (no pertenece a una organización): su relación
 * con las organizaciones y su rol viven en `Membership` (módulo Organization).
 *
 * Solo guarda el hash de la contraseña, nunca la contraseña en claro.
 * No es `final`: Doctrine genera proxies que extienden la entidad.
 */
class User
{
    private const EMAIL_MAX_LENGTH = 254;

    private function __construct(
        private UserId $id,
        private string $email,
        private string $passwordHash,
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public static function register(UserId $id, string $email, string $passwordHash, \DateTimeImmutable $createdAt): self
    {
        return new self($id, self::normalizeEmail($email), $passwordHash, $createdAt);
    }

    /**
     * Normaliza (recorta y pasa a minúsculas) y valida el email. Se expone para que los casos de uso
     * busquen duplicados con la misma forma canónica que se guarda.
     */
    public static function normalizeEmail(string $email): string
    {
        $email = mb_strtolower(trim($email));

        if (\strlen($email) > self::EMAIL_MAX_LENGTH || false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('El email no es válido.');
        }

        return $email;
    }

    public function id(): UserId
    {
        return $this->id;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function passwordHash(): string
    {
        return $this->passwordHash;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
