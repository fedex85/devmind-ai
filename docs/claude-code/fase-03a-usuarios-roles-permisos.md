# Fase 3a: usuarios, roles y permisos con Claude Code

## Objetivo y entregables

Usuarios con contraseña hasheada, roles por organización, comprobación de permisos en los casos de uso y gestión de miembros. Sin login ni API todavía.

## Cómo se usó Claude Code (herramienta de desarrollo)

- **Diseño:** se pidió proponer la matriz rol → permisos y el modelo `Membership`; se decidió separar usuario global y pertenencia (ADR 0004).
- **TDD:** Claude Code escribió primero las pruebas (matriz de roles, aislamiento entre organizaciones, último admin, denegación igual para no miembro y sin permiso) y después el código.
- **Revisión:** se reescribieron los handlers de la Fase 2 para exigir `actorId` y permisos; las pruebas antiguas se adaptaron y ampliaron.
- **Límite:** Claude Code no ejecutó la suite en su entorno (sin acceso a Packagist); la validación real se hizo en Docker.

> La **API de Claude** (funcionalidad inteligente dentro de la aplicación) no interviene aquí; llega en la Fase 6.

## Validación

```powershell
docker compose exec php composer require symfony/password-hasher:"7.4.*"
docker compose exec php composer cs:fix
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console doctrine:schema:validate
docker compose exec php composer qa
```
