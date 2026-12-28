# ADR 0007: Interfaz web con Twig, Tailwind y Symfony UX

- **Estado:** aceptada
- **Fase:** 4 (4a base visual y permisos; 4b pantallas de organización)

## Contexto

Con la API JSON (ADR 0006) y la sesión (ADR 0005) hace falta una interfaz web para el día a día: ver las organizaciones, su dashboard, sus proyectos y sus miembros. Debe respetar los mismos permisos que la API sin duplicar la regla, no filtrar qué organizaciones existen y poder rediseñarse más adelante sin tocar los casos de uso.

## Decisión

1. **Twig renderizado en servidor, sin SPA.** Symfony UX Stimulus/Turbo da la navegación sin recargas completas; no se escribe JavaScript propio.
2. **Tailwind v4 sin Node.** `symfonycasts/tailwind-bundle` descarga el binario autónomo y AssetMapper sirve los assets sin *bundler*. `composer assets:build` es el primer paso de `composer test`, así que el CI no necesita cambios. Flex no se usa: la configuración de estos paquetes está escrita a mano.
3. **Estilo provisional y reutilizable.** Los tokens de diseño (propuesta B, consola oscura compacta) viven en `@theme` de `assets/styles/app.css`. Las piezas repetidas son componentes Twig (`components/empty_card.html.twig`) para poder rediseñar el dashboard después sin tocar la lógica. El rediseño llegó después de la Fase 5 y sustituye estos tokens (ver ADR 0009).
4. **Rutas web bajo `/app`.** Las rutas JSON siguen en `/organizations/...` con `_api: true`. El prefijo evita colisiones y permite que `ApiExceptionSubscriber` y `WebExceptionSubscriber` decidan por el atributo `_api`: JSON para la API, páginas HTML para la web.
5. **La autorización sigue en la capa Application** (`OrganizationAccess::assertCan`). `OrganizationVoter` existe solo para `is_granted` en las plantillas (ocultar controles) y delega en `Role::can`. Ningún controlador depende del *voter*: ocultar un botón no es autorizar, y los POST forzados reciben 403 igualmente.
6. **CSRF manual por acción** (`CsrfGuard`, campo `_csrf_token`, un identificador de token por formulario: `organization_create`, `project_register`, `member_add`, `member_role`, `member_remove`). No se usa `symfony/form`: los formularios son pocos y simples, y el guard es una sola comprobación fácil de auditar.
7. **Errores de formulario: 422 con la página repintada; éxito: 303.** Turbo solo pinta la respuesta de un formulario si es un error o una redirección.
8. **403 uniforme.** `AccessDenied` y `AccessDeniedHttpException` producen la misma página; una organización ajena y una inexistente devuelven cuerpos idénticos (hay pruebas que lo comparan). Un UUID mal formado es un 404.
9. **Estados vacíos honestos.** Calidad, cobertura y seguridad se muestran como tarjetas vacías que indican la fase que las llenará (calidad, Fase 6; cobertura, Fase 8; seguridad, Fase 9), sin cifras inventadas.
10. **Lecturas del dashboard en el módulo Project.** `GetOrganizationDashboardHandler` necesita proyectos y su histórico; Project ya depende de Organization (autorización), y al revés habría una dependencia circular entre módulos.

## Alternativas descartadas

- *SPA con API JSON*: más superficie (tokens, CORS) y sin beneficio para un panel de gestión.
- *`symfony/form`*: aporta poco con tres campos por formulario y añade una capa más que auditar.
- *Autorizar con `#[IsGranted]` en los controladores*: duplicaría la regla y una nueva entrada podría olvidarla; se mantiene un único punto en Application.
- *Node y un bundler para Tailwind*: una herramienta más en Docker y en el CI sin necesidad.

## Consecuencias

- **Revelación de emails a administradores:** añadir un miembro por email indica al administrador si ese email está registrado. Es el coste de una interfaz usable; quien no es administrador recibe el mismo 403 exista o no el email (la autorización va antes de la búsqueda).
- **Fuentes desde Google Fonts:** la plantilla base carga IBM Plex desde un CDN. En la Fase 9 hay que decidir una *Content-Security-Policy* o servirlas en local.
- **Cerrar sesión es un GET** (`/logout`). Una petición ajena podría cerrar la sesión del usuario; el impacto es bajo, pero conviene pasarlo a POST con CSRF en la Fase 9.
- **Último administrador no atómico:** la comprobación sigue sin bloqueo de fila (ver ADR 0004). La interfaz muestra el error en la página, sin 500.
- **Sesiones en ficheros:** se moverán a Redis cuando haya más de una instancia.
- **MongoDB no se limpia en las pruebas web:** los identificadores únicos de cada prueba evitan colisiones, pero la colección acumula eventos.
- **Índice pendiente en MongoDB:** `recentForOrganization` filtra por `organizationId` y ordena por `occurredAt`; con volumen real pide un índice compuesto. Se decidirá en la Fase 7, cuando entren los logs.
- **`ListProjectsHandler` carga todos los proyectos** para contarlos en el dashboard; con volumen real se sustituirá por un `count` en el repositorio.
- Quedan fuera de esta fase: tokens de API, gestión de miembros por API y el rediseño visual definitivo del dashboard.
