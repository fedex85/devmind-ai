# ADR 0006: API JSON de organizaciones y proyectos

- **Estado:** aceptada
- **Fase:** 3b-2

## Contexto

Con la sesión autenticada (ADR 0005) y los permisos por organización (ADR 0004), hace falta exponerlos por HTTP sin abrir agujeros: que el actor no lo decida el cliente, que no se filtre qué organizaciones existen y que las peticiones no se puedan falsificar desde otro sitio.

## Decisión

1. **Endpoints:** `POST /organizations`, `GET` y `POST /organizations/{organizationId}/projects`. Respuestas JSON.
2. **El actor sale de la sesión** (`CurrentActor`), nunca del cuerpo ni de la URL.
3. **La autorización sigue en los casos de uso** (`OrganizationAccess`). Los controladores no repiten la regla: solo traducen HTTP a comandos. Así hay una única fuente de verdad, probada sin HTTP.
4. **No se añaden *voters* todavía.** Duplicarían la regla sin que nadie los consuma; se introducirán en la Fase 4, cuando las plantillas Twig necesiten `is_granted`, y delegarán en `Role::can`.
5. **Sin filtración de existencia:** una organización inexistente y una ajena devuelven el mismo 403 con el mismo cuerpo. Un identificador que no es UUID es un 404 (patrón de ruta).
6. **CSRF en endpoints con sesión:** cookie `SameSite=Lax` más exigir `Content-Type: application/json` (415 si no). Un formulario HTML de otro sitio no puede enviar ese tipo de contenido sin una comprobación previa CORS, que el servidor no autoriza.
7. **Códigos de error:** 401 sin sesión (JSON, no redirección, solo en rutas marcadas `_api`), 403 sin permiso, 404 ruta no válida, 409 duplicados, 415 tipo de contenido, 422 validación del dominio, 400 JSON mal formado.

## Consecuencias

- Los mensajes de `InvalidArgumentException` del dominio se devuelven tal cual en el 422. Están escritos para el usuario; cualquier validación nueva debe mantener esa regla.
- El mapeo de excepciones vive en `Shared/Infrastructure/Http` y conoce excepciones de dos módulos; si crece, se moverá a un puerto por módulo.
- Pendiente: gestión de miembros por API (`AddMember`, `ChangeMemberRole`, `RemoveMember` ya existen en la capa de aplicación), listado de las organizaciones del usuario, tokens de API y OpenAPI (Fase 10).
