# Fase 4 · Dashboard con Twig — Plan de implementación

> **Para agentes:** SUB-SKILL REQUERIDA: usar superpowers:subagent-driven-development o superpowers:executing-plans para implementar este plan tarea a tarea. Los pasos usan casillas `- [ ]`.

**Objetivo:** que un usuario con sesión vea y opere sus organizaciones, proyectos y miembros desde el navegador, con Twig + Tailwind + Symfony UX.

**Arquitectura:** controladores web finos en `Infrastructure/Http/Web` que llaman a handlers de Application ya existentes (o a consultas nuevas de solo lectura). La autorización sigue teniendo un único punto de verdad, `OrganizationAccess::assertCan`, aplicado en Application. El `OrganizationVoter` solo sirve a las plantillas (`is_granted`) para ocultar controles; nunca sustituye la comprobación del handler.

**Tech Stack:** Symfony 7.4, Twig, AssetMapper, `symfonycasts/tailwind-bundle` (sin Node), Symfony UX Turbo + Stimulus, PHPUnit 11, PHPStan 2, PHP CS Fixer.

**Spec:** diseño aprobado en la conversación del 2026-12-18 («Fase 4: dashboard con Twig»); su resumen queda en el ADR 0007 (Tarea 10).

## Restricciones globales

- Entrega en dos PR contra **`develop`**: **4a** (Tareas 1–5) y **4b** (Tareas 6–10), cada uno en su rama `feature/fase-04a-...` y `feature/fase-04b-...`.
- Dependencias Symfony fijadas a `7.4.*`; respetar el bloque `conflict` de `composer.json` (nada `>=8.0`).
- Regla de dependencias hexagonal (`tests/Architecture/HexagonalDependencyRuleTest.php`): Application no usa `Symfony\`, `Doctrine\` ni `Infrastructure`; los DTO de lectura viven en Application.
- Multitenancy: toda lectura exige la organización. Organización ajena e inexistente dan **la misma** respuesta 403.
- Rutas web bajo el prefijo `/app` (las rutas JSON `/organizations/...` ya existen y no se tocan). Las rutas web **no** llevan `_api`.
- Las tarjetas de calidad, cobertura y alertas de seguridad se muestran como **estado vacío** etiquetado «Disponible con la Fase 5». Nada de datos inventados.
- Formularios HTML con token CSRF propio por acción (`organization_create`, `project_register`, `member_add`, `member_role`, `member_remove`). Sin `symfony/form` (YAGNI).
- **Diseño visual: propuesta B «Consola oscura compacta»** (lienzo «DevMind AI · Propuestas de dashboard», página B). Fondo `#0E1217`, paneles `#121820` con borde `#232B36`, texto `#E6EAF0`, secundario `#9AA5B4`, acento `#7DD3C0`; tipografías IBM Plex Sans y IBM Plex Mono. Es provisional: el dashboard se rediseñará más adelante, así que los colores y fuentes viven como tokens en el tema de Tailwind y las piezas repetidas (tarjeta de cifra, tarjeta vacía, panel) son componentes Twig reutilizables, para cambiar el aspecto sin tocar las pantallas.
- Textos de interfaz en español; sin JavaScript propio salvo controladores Stimulus que hagan falta.
- Comandos siempre vía `docker compose exec php ...` (PowerShell, sin make). Validación final de cada PR: `composer cs:fix` y `composer qa` en verde.
- El sandbox de Claude no puede ejecutar PHPUnit/PHPStan: el usuario ejecuta los pasos «Ejecutar» y pega los fallos.

## Foco de revisión

Entradas o condiciones que la spec implica pero que ninguna tarea cubriría por sí sola; cada una tiene su prueba en la tarea indicada.

1. **Organización ajena frente a inexistente en la web** → mismo 403 con el mismo cuerpo (Tarea 7).
2. **POST sin token CSRF o con token inválido** → 403 y ningún efecto (Tarea 8).
3. **XSS en nombre de proyecto** (`<script>alert(1)</script>`) → se muestra escapado en lista y dashboard (Tarea 8).
4. **Quitar o degradar al último admin desde la interfaz** → mensaje de error en la página, no 500 (Tarea 9).
5. **Viewer que fuerza un POST de gestión de miembros** → 403 aunque los botones estén ocultos; y usuario sin organizaciones ve estado vacío con formulario de alta, no error (Tareas 9 y 4).

---

## 4a · Base visual y permisos

### Tarea 1: Assets, Tailwind, UX y layout base

**Archivos:**
- Modificar: `composer.json` (require y script), `config/bundles.php`, `config/packages/security.yaml`, `templates/security/login.html.twig`, `tests/Functional/Security/LoginTest.php`
- Crear: `templates/base.html.twig`, `assets/app.js`, `assets/styles/app.css`, `assets/controllers/` (+ `.gitkeep`), `importmap.php`, `config/packages/asset_mapper.yaml`, `config/packages/symfonycasts_tailwind.yaml` (los genera la receta o a mano), `tailwind.config.js` si el bundle lo requiere
- Prueba: `tests/Functional/Security/LoginTest.php`

**Interfaces:**
- Produce: bloques Twig `title`, `body` en `base.html.twig`; navegación con enlace «Salir» (`path('app_logout')`) cuando hay usuario (`app.user`); ruta de aterrizaje tras login `app_home` (definida en la Tarea 4).

- [ ] **Paso 1: prueba que falla.** En `LoginTest` añadir `loginPageLoadsCompiledStylesheet`: `GET /login` → 200 y el HTML contiene `<link rel="stylesheet"`.
- [ ] **Paso 2: ejecutar** `docker compose exec php vendor/bin/phpunit --filter loginPageLoadsCompiledStylesheet` → FALLA.
- [ ] **Paso 3: instalar.** `docker compose exec php composer require symfony/asset symfony/asset-mapper:7.4.* symfony/stimulus-bundle symfony/ux-turbo symfonycasts/tailwind-bundle` (si Composer arrastra 8.x, repetir con `-W` y revisar el bloque `conflict`). Registrar los bundles en `config/bundles.php` (`['all' => true]`).
- [ ] **Paso 4: Tailwind.** `php bin/console tailwind:init`, y `importmap:install` para dejar Turbo/Stimulus en `assets/vendor`. Añadir el script de Composer `assets:build` = `tailwind:build` + `importmap:install`, y enlazarlo como primer paso de `test` (en `test` y `qa` el CSS debe existir antes de renderizar).
- [ ] **Paso 5: layout (propuesta B).** Tokens de color y fuentes en la configuración de Tailwind; cabecera oscura con marca `devmind.ai` en monoespaciada, navegación Resumen / Proyectos / Miembros, selector de organización, email del usuario y «Salir». `base.html.twig` con `{% block title %}`, `{% block body %}`, `importmap('app')`, `asset('styles/app.css')`, cabecera con nombre «DevMind AI», enlace «Salir» si `app.user`. Reescribir `login.html.twig` extendiendo `base`, **conservando** `data-login-error`, `_csrf_token` y el botón «Entrar».
- [ ] **Paso 6: ejecutar** `docker compose exec php composer assets:build` y luego `composer qa` → todo verde (incluye `LoginTest` previo).
- [ ] **Paso 7: commit** `feat: assets con Tailwind y Symfony UX y layout base (fase 4a)`.

### Tarea 2: Consulta «mis organizaciones»

**Archivos:**
- Modificar: `src/Organization/Domain/MembershipRepository.php`, `src/Organization/Infrastructure/Persistence/Doctrine/DoctrineMembershipRepository.php`, `tests/Support/InMemoryMembershipRepository.php`
- Crear: `src/Organization/Application/ListMyOrganizationsQuery.php`, `ListMyOrganizationsHandler.php`, `OrganizationSummary.php`
- Prueba: `tests/Unit/Organization/Application/ListMyOrganizationsHandlerTest.php`, `tests/Integration/Organization/DoctrineMembershipRepositoryForUserTest.php`

**Interfaces:**
- Produce: `MembershipRepository::forUser(UserId $userId): array` (`list<Membership>`; único método que cruza organizaciones, y solo devuelve las membresías del propio usuario).
- Produce: `final readonly class ListMyOrganizationsQuery(public string $userId)`.
- Produce: `final readonly class OrganizationSummary(public OrganizationId $id, public string $name, public string $slug, public Role $role)`.
- Produce: `ListMyOrganizationsHandler::__invoke(ListMyOrganizationsQuery): array` (`list<OrganizationSummary>` ordenada por nombre).

- [ ] **Paso 1: pruebas que fallan.** Unitaria: usuario en dos organizaciones → dos resúmenes con su rol y orden por nombre; usuario sin membresías → lista vacía; no aparecen organizaciones de otros usuarios. Integración: `forUser` devuelve solo las del usuario.
- [ ] **Paso 2: ejecutar** ambas → FALLAN.
- [ ] **Paso 3: implementar** puerto, fake en memoria y Doctrine (consulta por `userId`), query, DTO y handler (carga cada `Organization` con `ofId`).
- [ ] **Paso 4: ejecutar** las dos pruebas y `composer stan` → verdes.
- [ ] **Paso 5: commit** `feat: consulta de organizaciones del usuario (fase 4a)`.

### Tarea 3: `OrganizationVoter`

**Archivos:**
- Crear: `src/Organization/Infrastructure/Security/OrganizationVoter.php`
- Prueba: `tests/Unit/Organization/Infrastructure/OrganizationVoterTest.php`

**Interfaces:**
- Consume: `MembershipRepository::ofUser(OrganizationId, UserId)`, `Role::can(Permission)`, `SecurityUser` (obtener `UserId`; comprobar el accesor real en el archivo).
- Produce: `OrganizationVoter extends Voter`: atributo = valor de `Permission` (`projects.view`, `projects.register`, `members.manage`); sujeto = `OrganizationId`. Resultado: concede si hay membresía cuyo rol puede el permiso; en cualquier otro caso deniega (no abstiene si el atributo es soportado).

- [ ] **Paso 1: pruebas que fallan.** Admin concede `members.manage`; Developer concede `projects.register` y deniega `members.manage`; Viewer solo `projects.view`; no miembro deniega todo; sujeto que no es `OrganizationId` o atributo desconocido → abstiene.
- [ ] **Paso 2: ejecutar** → FALLA.
- [ ] **Paso 3: implementar** `supports()` y `voteOnAttribute()`.
- [ ] **Paso 4: ejecutar** la prueba y `composer stan` → verdes.
- [ ] **Paso 5: commit** `feat: voter de organización para plantillas (fase 4a)`.

### Tarea 4: Inicio `/app` y selector de organización

**Archivos:**
- Modificar: `config/packages/security.yaml` (`default_target_path: app_home`), `tests/Functional/Security/LoginTest.php` (la redirección tras login termina en `/app`, no en `/me`), `tests/Support/WebIntegrationTestCase.php`
- Crear: `src/Organization/Infrastructure/Http/Web/HomeController.php`, `src/Organization/Infrastructure/Http/Web/CreateOrganizationFormController.php`, `src/Shared/Infrastructure/Http/CsrfGuard.php`, `templates/home.html.twig`
- Prueba: `tests/Functional/Web/HomeTest.php`

**Interfaces:**
- Consume: `ListMyOrganizationsHandler`, `CurrentActor::id()`, `CreateOrganizationHandler`.
- Produce: ruta `GET /app` (`app_home`); `POST /app/organizations` (`web_organization_create`, token `organization_create`) que redirige 303 a `/app` (el enlace al dashboard se cablea en la Tarea 7) y, si el dominio rechaza los datos, responde **422** re-renderizando la página (Turbo solo pinta respuestas de formulario que sean error o redirección); `CsrfGuard::assertValid(Request $request, string $tokenId): void` (lanza `AccessDeniedHttpException` si falta o no coincide `_csrf_token`); en `WebIntegrationTestCase`: `csrfToken(string $uri, string $formAction): string` (lee `input[name=_csrf_token]` del formulario con ese `action`).

- [ ] **Paso 1: pruebas que fallan.** Sin sesión → redirige a `/login`; usuario sin organizaciones → 200 con estado vacío y formulario de alta; usuario con dos → lista ambas con enlace al dashboard y rol; crear organización con token válido → 303 a `/app` con la organización listada; slug duplicado o inválido → 422 con error en línea; con token inválido → 403.
- [ ] **Paso 2: ejecutar** `--filter HomeTest` → FALLA.
- [ ] **Paso 3: implementar** controladores (invocables, `final readonly`) y plantilla. Errores de dominio de formulario (`OrganizationAlreadyExists`, `\InvalidArgumentException`) se re-renderizan con mensaje y estado 422; no se filtran trazas.
- [ ] **Paso 4: ejecutar** `HomeTest` y `LoginTest` → verdes.
- [ ] **Paso 5: commit** `feat: inicio con selector de organización (fase 4a)`.

### Tarea 5: Errores web (403/404) y cierre de 4a

**Archivos:**
- Crear: `src/Shared/Infrastructure/Http/WebExceptionSubscriber.php`, `templates/error/forbidden.html.twig`, `templates/error/not_found.html.twig`
- Prueba: `tests/Functional/Web/ErrorPagesTest.php`

**Interfaces:**
- Consume: `App\Organization\Domain\AccessDenied`; el `ApiExceptionSubscriber` existente (comprobar que solo actúa con `_api`; si actúa en todas las rutas, restringirlo).
- Produce: para rutas **sin** `_api`, `AccessDenied` → 403 HTML con plantilla `forbidden`; `NotFoundHttpException` → 404 HTML.

- [ ] **Paso 1: pruebas que fallan.** `GET /app/organizations/<uuid inexistente>` autenticado → 403 con la plantilla (cuerpo idéntico al de una organización ajena); `GET /app/nada` autenticado → 404 HTML.
- [ ] **Paso 2: ejecutar** → FALLA (el dashboard llega en 4b: usar una ruta de prueba o dejar esta prueba para la Tarea 7 y aquí probar solo el 404 y el subscriber en unitario).
- [ ] **Paso 3: implementar** subscriber (prioridad por debajo del de API) y plantillas.
- [ ] **Paso 4: validar 4a.** `composer cs:fix`, `composer qa` verdes; abrir PR **contra `develop`**.
- [ ] **Paso 5: commit** `feat: páginas de error web (fase 4a)`.

---

## 4b · Pantallas de organización

### Tarea 6: Lectura de actividad reciente

**Archivos:**
- Modificar: `src/Project/Domain/ProjectEventLog.php`, `src/Project/Infrastructure/Persistence/Mongo/MongoProjectEventLog.php`, `tests/Support/InMemoryProjectEventLog.php`
- Prueba: `tests/Integration/Project/MongoProjectEventLogRecentTest.php`, ampliar `tests/Unit/Project/...` si el fake tiene prueba

**Interfaces:**
- Produce: `ProjectEventLog::recentForOrganization(OrganizationId $organizationId, int $limit): array` (`list<ProjectEvent>`, **más recientes primero**, máximo `$limit`, solo de esa organización).

- [ ] **Paso 1: pruebas que fallan.** Tres eventos de una organización y uno de otra: con límite 2 devuelve los dos más recientes de la primera, en orden descendente; sin eventos → lista vacía. Ids únicos (Mongo no se limpia entre pruebas).
- [ ] **Paso 2: ejecutar** → FALLA.
- [ ] **Paso 3: implementar** fake y Mongo (`findBy` con orden `occurredAt` desc y `limit`; mapear a `ProjectEvent` como `forProject`).
- [ ] **Paso 4: ejecutar** y `composer stan` → verdes.
- [ ] **Paso 5: commit** `feat: lectura de actividad reciente por organización (fase 4b)`.

### Tarea 7: Dashboard de organización

**Archivos:**
- Crear: `src/Organization/Application/GetOrganizationDashboardQuery.php`, `GetOrganizationDashboardHandler.php`, `OrganizationDashboard.php`, `src/Organization/Infrastructure/Http/Web/DashboardController.php`, `templates/organization/dashboard.html.twig`, `templates/components/empty_card.html.twig`
- Prueba: `tests/Unit/Organization/Application/GetOrganizationDashboardHandlerTest.php`, `tests/Functional/Web/DashboardTest.php`

**Interfaces:**
- Consume: `OrganizationAccess::assertCan(..., Permission::ViewProjects)`, `ProjectRepository::ofOrganization`, `MembershipRepository::ofOrganization` / `ofUser`, `ProjectEventLog::recentForOrganization(…, 10)`.
- Produce: `GetOrganizationDashboardQuery(public string $actorId, public string $organizationId)`; `OrganizationDashboard(public OrganizationId $organizationId, public string $organizationName, public Role $actorRole, public int $projectCount, public array $membersByRole /* array<string,int> clave = valor de Role */, public array $recentActivity /* list<ProjectEvent> */)`; ruta `GET /app/organizations/{organizationId}` (`web_organization_dashboard`, requisito `UuidRequirement`).

- [ ] **Paso 1: pruebas que fallan.** Unitaria: cuenta proyectos, agrupa miembros por rol, devuelve actividad; no miembro → `AccessDenied`. Funcional: miembro ve 200 con número de proyectos, miembros por rol y actividad; las tres tarjetas (calidad, cobertura, seguridad) muestran «Disponible con la Fase 5»; **organización ajena e inexistente → mismo 403 con cuerpo idéntico** (Foco 1); UUID mal formado → 404.
- [ ] **Paso 2: ejecutar** → FALLAN.
- [ ] **Paso 3: implementar** handler, controlador y plantilla con la disposición B: encabezado con nombre y rol, cuatro cifras en monoespaciada (proyectos y miembros por rol), tabla de proyectos, columna lateral con tres tarjetas punteadas (`empty_card` ×3, texto «// sin datos · fase 5») y registro de actividad con el tipo de evento (`project.registered`) en monoespaciada.
- [ ] **Paso 4: ejecutar** y `composer stan` → verdes.
- [ ] **Paso 5: commit** `feat: dashboard de organización con estados vacíos (fase 4b)`.

### Tarea 8: Proyectos (lista y alta)

**Archivos:**
- Crear: `src/Project/Infrastructure/Http/Web/ProjectsPageController.php`, `RegisterProjectFormController.php`, `templates/project/index.html.twig`
- Prueba: `tests/Functional/Web/ProjectsPageTest.php`

**Interfaces:**
- Consume: `ListProjectsHandler`, `RegisterProjectHandler`, `CsrfGuard`, voter (`is_granted('projects.register', organizationId)` para mostrar el formulario).
- Produce: `GET /app/organizations/{organizationId}/projects` (`web_projects_index`); `POST` misma ruta (`web_projects_register`, token `project_register`, 303 a la lista).

- [ ] **Paso 1: pruebas que fallan.** Lista los proyectos; Developer ve el formulario y registra; Viewer ve la lista **sin** formulario y su POST forzado → 403; token ausente/ inválido → 403 y no se crea el proyecto (Foco 2); duplicado → error en línea; URL no https → error en línea; nombre `<script>alert(1)</script>` aparece escapado en la lista (Foco 3).
- [ ] **Paso 2: ejecutar** → FALLAN.
- [ ] **Paso 3: implementar.**
- [ ] **Paso 4: ejecutar** y `composer stan` → verdes.
- [ ] **Paso 5: commit** `feat: pantallas de proyectos (fase 4b)`.

### Tarea 9: Miembros (lista, alta por email, rol, baja)

**Archivos:**
- Crear: `src/Organization/Application/ListMembersQuery.php`, `ListMembersHandler.php`, `MemberView.php`, `AddMemberByEmailCommand.php`, `AddMemberByEmailHandler.php`, `src/Organization/Infrastructure/Http/Web/{MembersPageController,AddMemberFormController,ChangeMemberRoleFormController,RemoveMemberFormController}.php`, `templates/member/index.html.twig`
- Prueba: `tests/Unit/Organization/Application/{ListMembersHandlerTest,AddMemberByEmailHandlerTest}.php`, `tests/Functional/Web/MembersPageTest.php`

**Interfaces:**
- Consume: `OrganizationAccess` (`ManageMembers`), `UserRepository::ofId/ofEmail`, `User::normalizeEmail`, `AddMemberHandler`, `ChangeMemberRoleHandler`, `RemoveMemberHandler`.
- Produce: `ListMembersQuery(string $actorId, string $organizationId)` → `list<MemberView>`; `MemberView(public UserId $userId, public string $email, public Role $role, public \DateTimeImmutable $joinedAt)`; `AddMemberByEmailCommand(string $actorId, string $organizationId, string $email, string $role)` que delega en `AddMemberHandler` y lanza `UserNotFound` si el email no existe; rutas `GET /app/organizations/{organizationId}/members`, `POST .../members` (`member_add`), `POST .../members/{userId}/role` (`member_role`), `POST .../members/{userId}/remove` (`member_remove`).

- [ ] **Paso 1: pruebas que fallan.** Admin ve la lista y gestiona; añadir por email existente → aparece; email desconocido → error en línea; ya miembro → error; **Viewer/Developer: página 403 y POST forzado 403** (Foco 5); **quitar o degradar al último admin → mensaje en página, no 500** (Foco 4); tokens CSRF inválidos → 403.
- [ ] **Paso 2: ejecutar** → FALLAN.
- [ ] **Paso 3: implementar.** Los errores `AlreadyMember`, `UserNotFound`, `LastAdminRequired`, `\InvalidArgumentException` se muestran en la propia página (HTTP 422 al re-renderizar, 303 en éxito). Nota de seguridad: el alta por email revela si un email existe, solo a administradores de la organización; queda documentado en el ADR.
- [ ] **Paso 4: ejecutar** y `composer stan` → verdes.
- [ ] **Paso 5: commit** `feat: gestión de miembros desde la interfaz (fase 4b)`.

### Tarea 10: Documentación y cierre de 4b

**Archivos:**
- Crear: `docs/adr/0007-interfaz-web-con-twig-tailwind-y-ux.md`, `docs/claude-code/fase-04-dashboard-twig.md`
- Modificar: `docs/adr/0004-roles-y-permisos.md` (referencia al ADR 0007), `README.md` (estado y hoja de ruta), `.github/workflows/ci.yml` (**a mano por el usuario**: paso `composer assets:build` antes de `composer qa`)

- [ ] **Paso 1: ADR 0007.** Decisiones: Tailwind sin Node (por qué), Turbo/Stimulus, voter solo para plantillas, prefijo `/app`, CSRF manual por acción, estados vacíos honestos, fuga de existencia de email a admins.
- [ ] **Paso 2: documento de Claude Code de la fase** distinguiendo Claude Code (desarrollo) de la API de Claude (Fase 6).
- [ ] **Paso 3: validar 4b.** `composer cs:fix`, `composer qa` verdes; abrir PR **contra `develop`**; CI en verde.
- [ ] **Paso 4: commit** `docs: ADR 0007 y documentación de la fase 4`.

---

## Autorrevisión

- **Cobertura de la spec:** assets/Tailwind/UX (T1), voters (T3), selector (T2, T4), dashboard con vacíos (T6, T7), proyectos (T8), miembros (T9), ADR y docs (T10), lectura de eventos en Mongo (T6). Sin huecos.
- **Consistencia de tipos:** `OrganizationSummary`, `OrganizationDashboard`, `MemberView`, `CsrfGuard::assertValid` y `ProjectEventLog::recentForOrganization` se definen una vez y se citan con el mismo nombre.
- **Riesgos abiertos:** (1) el bundle de Tailwind descarga un binario y `importmap:install` descarga JS: la CI y `composer qa` necesitan red en ese paso; (2) la plantilla `importmap()` falla en test si faltan los assets compilados, de ahí `assets:build` previo; (3) si `ApiExceptionSubscriber` actúa también en rutas sin `_api`, la Tarea 5 lo corrige.
