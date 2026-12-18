<?php

declare(strict_types=1);

namespace App\Identity\Infrastructure\Security;

use App\Identity\Domain\User;
use App\Identity\Domain\UserId;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Adaptador entre el usuario del dominio y Symfony Security. El dominio no conoce el framework,
 * así que `User` no implementa `UserInterface`: este objeto es lo único que vive en la sesión.
 */
final class SecurityUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        private readonly UserId $id,
        private readonly string $email,
        private readonly string $passwordHash,
    ) {
    }

    public static function fromDomain(User $user): self
    {
        return new self($user->id(), $user->email(), $user->passwordHash());
    }

    public function id(): UserId
    {
        return $this->id;
    }

    /**
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        return $this->email ?: throw new \LogicException('El usuario autenticado no tiene email.');
    }

    /**
     * Rol global mínimo. Los permisos de negocio dependen de la organización (`Membership`).
     *
     * @return list<string>
     */
    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function eraseCredentials(): void
    {
    }

    /**
     * La sesión no guarda el hash real, solo una huella (crc32c): Symfony la usa para cerrar la sesión
     * si el usuario cambia de contraseña y así el hash no queda en el almacén de sesiones.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0passwordHash"] = hash('crc32c', $this->passwordHash);

        return $data;
    }
}
