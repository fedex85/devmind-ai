# Fase 4: dashboard con Twig con Claude Code

## Objetivo y entregables

Interfaz web de organizaciones con los mismos permisos que la API. Se entregó en dos partes:

- **4a (base visual y permisos):** Tailwind v4 sin Node con AssetMapper y Symfony UX, plantilla base y login restilizados, `OrganizationVoter` para las plantillas, listado y creación de organizaciones (`/app`) y páginas de error 403 y 404.
- **4b (pantallas de organización):** lectura de actividad reciente desde MongoDB, dashboard de organización, página de proyectos y gestión de miembros, más el ADR 0007.

## Cómo se usó Claude Code (herramienta de desarrollo)

- **Diseño:** se propusieron tres maquetas del dashboard (clásica, consola oscura y centrada en actividad) y se eligió la B; el estilo se dejó provisional y en componentes reutilizables. Las tarjetas sin datos reales se dejaron vacías hasta la Fase 5 en vez de inventar cifras.
- **TDD:** en cada tarea primero las pruebas (`test:`) y después el código (`feat:`). Las funcionales fijan lo que importa: una organización ajena y una inexistente dan el mismo 403, un POST sin CSRF no hace nada, un viewer o developer que fuerza un POST recibe 403, el último administrador no se puede quitar y la página no rompe, y un nombre con `<script>` sale escapado.
- **Revisión de seguridad:** se comprobó que ocultar un control con el *voter* nunca sustituye la comprobación del caso de uso, que la autorización va antes de buscar un email y que los mensajes de error no revelan qué existe.
- **Errores detectados al validar:** una comprobación redundante de PHPStan en el *voter*, un tipo nulo en una prueba, `array_values` innecesario sobre una lista y un fallo de las propias pruebas al cambiar de usuario sin cerrar la sesión. Todos se corrigieron con la salida real de `composer qa`.
- **Límite:** Claude Code no pudo ejecutar la suite en su entorno (sin Packagist ni PHP 8.4); la validación real es en Docker. Al cerrar la fase la suite tiene 253 pruebas y 552 aserciones en verde.

> La **API de Claude** (funcionalidad inteligente dentro de la aplicación) no interviene aquí; llega en la Fase 6.

## Validación

```powershell
docker compose exec php composer assets:build
docker compose exec php composer cs:fix
docker compose exec php composer qa
```
