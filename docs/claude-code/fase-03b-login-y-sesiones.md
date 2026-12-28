# Fase 3b-1: login y sesiones con Claude Code

## Objetivo y entregables

Inicio y cierre de sesión con formulario, CSRF y límite de intentos, y el usuario autenticado disponible como actor. Entregables: `SecurityUser`, proveedor de usuarios, `LoginController`, `LogoutController`, `MeController`, plantilla de login y configuración de Security/Twig. Los endpoints con voters llegan en la 3b-2.

## Cómo se usó Claude Code (herramienta de desarrollo)

- **Diseño:** se decidió mantener el dominio libre de Symfony con un adaptador (`SecurityUser`) y registrar la decisión en el ADR 0005.
- **TDD:** primero las pruebas unitarias del adaptador y del proveedor, y las funcionales del flujo completo (CSRF ausente, credenciales incorrectas, usuario inexistente, bloqueo por intentos, logout).
- **Seguridad:** las pruebas fijan las propiedades que importan (no se filtra qué emails existen, el hash no se guarda en la sesión, la contraseña correcta no entra durante el bloqueo).
- **Límite:** Claude Code no pudo ejecutar la suite en su entorno; la validación real es en Docker.

> La **API de Claude** (funcionalidad inteligente dentro de la aplicación) no interviene aquí; llega en la Fase 6.

## Validación

```powershell
docker compose exec php composer require symfony/security-bundle:"7.4.*" symfony/twig-bundle:"7.4.*" symfony/rate-limiter:"7.4.*"
docker compose exec php composer cs:fix
docker compose exec php composer qa
```
