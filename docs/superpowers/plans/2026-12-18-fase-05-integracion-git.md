# Fase 5 · Integración con repositorios Git — Plan de implementación

> **Para agentes:** SUB-SKILL REQUERIDA: usar superpowers:subagent-driven-development o superpowers:executing-plans para implementar este plan tarea a tarea. Los pasos usan casillas `- [ ]`.

**Objetivo:** que cada proyecto pueda sincronizar desde GitHub sus ramas (clasificadas Git Flow), tags y últimos commits, guardarlos en MongoDB y verlos en una página de detalle del proyecto.

**Arquitectura:** módulo nuevo `Git` (`Domain`, `Application`, `Infrastructure`) que depende de `Project` y este de `Organization`; nunca al revés (así no hay ciclos y el dashboard de Project no lee datos de Git). El dominio define el puerto `RepositoryReader`; el único adaptador es GitHub por API REST (solo lectura de metadatos, sin clonar). La sincronización es asíncrona: la web autoriza y encola un mensaje (Messenger + RabbitMQ) y un worker lo ejecuta y guarda una foto por proyecto en MongoDB.

**Tech Stack:** Symfony 7.4, `symfony/http-client` (ya instalado), `symfony/messenger` + `symfony/amqp-messenger` (nuevos), Doctrine MongoDB ODM, PHPUnit 11 (`MockHttpClient`), PHPStan 2, PHP CS Fixer.

**Spec:** diseño aprobado en la conversación del 2026-12-18 («Fase 5: integración con repositorios Git»); su resumen queda en el ADR 0008 (Tarea 8).

## Restricciones globales

- Entrega en dos PR contra **`develop`**: **5a** (Tareas 1–4, dominio + adaptador + persistencia + casos de uso) y **5b** (Tareas 5–8, Messenger y worker + web + docs), en ramas `feature/fase-05a-...` y `feature/fase-05b-...`.
- Dependencias Symfony fijadas a `7.4.*`; ampliar el bloque `conflict` de `composer.json` con `symfony/messenger` y `symfony/amqp-messenger` (`>=8.0`).
- Regla hexagonal (`tests/Architecture/HexagonalDependencyRuleTest.php`): Domain sin `Symfony\`/`Doctrine\`; Application sin `Doctrine\`, `HttpFoundation`, `HttpKernel` ni `Infrastructure`. Las colas se abstraen con un puerto del dominio; Messenger solo vive en Infrastructure.
- **Solo GitHub, solo lectura de metadatos** (ramas, tags, commits). Sin clonar, sin ejecutar código del repositorio (eso llega en las Fases 6 y 8). Sin token por ahora: repositorios públicos (≈60 peticiones/hora sin autenticar). El token por organización queda fuera de este plan.
- Multitenancy: toda lectura y escritura de datos de Git lleva la organización. Organización ajena e inexistente dan **la misma** respuesta 403; un proyecto que no es de la organización da 404.
- Autorización en Application (`OrganizationAccess::assertCan`). Permiso nuevo **`repositories.sync`** (`Permission::SyncRepositories`) para admin y developer; el viewer solo consulta con `projects.view`. Se actualiza `RoleTest` y el ADR 0004.
- Los errores de GitHub nunca llegan al usuario en bruto: se traducen a mensajes del dominio escritos para el usuario. Nada de trazas ni de cabeceras.
- Todo texto que viene de GitHub (nombres de rama, mensajes de commit, autores) se escapa en las plantillas.
- Rutas web bajo `/app`, formularios con CSRF propio (`repository_sync`), errores de formulario con 422 y éxito con 303, como en la Fase 4.
- Las tarjetas Calidad, Cobertura y Seguridad del dashboard siguen vacías y se corrige su etiqueta a su fase real: **Calidad → Fase 6, Cobertura → Fase 8, Seguridad → Fase 9**.
- Comandos siempre vía `docker compose exec php ...` (PowerShell, sin make). Validación final de cada PR: `composer cs:fix` y `composer qa` en verde.
- El sandbox de Claude no puede ejecutar PHPUnit/PHPStan ni `composer require`: el usuario ejecuta esos pasos y pega los fallos.

## Foco de revisión

Entradas o condiciones que la spec implica pero que ninguna tarea cubriría por sí sola; cada una tiene su prueba en la tarea indicada.

1. **URL que no es de GitHub** (GitLab, `ssh`, un `https` ajeno): la solicitud se rechaza en línea con 422 y no se encola nada (Tareas 1 y 6).
2. **Fallos de GitHub** (repositorio inexistente o privado, límite de peticiones, red caída): la foto queda `failed` con un mensaje apto para el usuario, sin 500 ni datos internos (Tareas 2 y 4).
3. **Repositorio vacío** (GitHub responde 409 en `/commits`): se trata como lista vacía, no como error (Tarea 2).
4. **Un viewer que fuerza el POST de sincronizar**: 403 y no se encola nada; un proyecto de otra organización: 404 (Tarea 6).
5. **Contenido remoto malicioso** (`<script>` en un nombre de rama o en un mensaje de commit): sale escapado en la página (Tarea 6).

## Estructura de carpetas

```
src/Git/
├── Domain/          RepositoryRef, BranchKind, Branch, Tag, CommitSummary, SyncStatus,
│                    RepositorySnapshot, RepositoryReader (puerto), RepositorySnapshots (puerto),
│                    RepositorySyncQueue (puerto), UnsupportedRepository, RepositoryNotFound,
│                    RepositoryUnavailable
├── Application/     RequestRepositorySyncCommand/Handler, SyncRepositoryCommand/Handler,
│                    GetRepositoryOverviewQuery/Handler, RepositoryOverview
└── Infrastructure/
    ├── GitHub/      GitHubRepositoryReader
    ├── Persistence/Mongo/ MongoRepositorySnapshots, Document/RepositorySnapshotDocument, Mapping/*.mongodb.xml
    ├── Messaging/   SyncRepositoryMessage, SyncRepositoryMessageHandler, MessengerRepositorySyncQueue
    └── Http/Web/    ProjectDetailController, SyncRepositoryFormController
```

---

# Parte 5a · Dominio, adaptador GitHub, persistencia y casos de uso

### Tarea 1: Dominio Git y permiso de sincronizar

**Archivos:**
- Crear: `src/Git/Domain/{RepositoryRef,BranchKind,Branch,Tag,CommitSummary,SyncStatus,UnsupportedRepository}.php`
- Modificar: `src/Organization/Domain/Permission.php`, `src/Organization/Domain/Role.php`
- Pruebas: `tests/Unit/Git/Domain/{RepositoryRefTest,BranchKindTest}.php`; modificar `tests/Unit/Organization/Domain/RoleTest.php`

**Interfaces:**
- Produce: `RepositoryRef::fromUrl(string $url): self` con propiedades públicas `owner` y `name`, y `__toString(): string` = `owner/name`; lanza `UnsupportedRepository` (extiende `\InvalidArgumentException`, mensaje para el usuario).
- Produce: `enum BranchKind: string { Main='main'; Develop='develop'; Feature='feature'; Release='release'; Hotfix='hotfix'; Other='other' }` con `static classify(string $branchName): self`.
- Produce: `final readonly Branch(string $name, BranchKind $kind, string $headSha)`, `Tag(string $name, string $sha)`, `CommitSummary(string $sha, string $authorName, string $message, \DateTimeImmutable $committedAt)`; `enum SyncStatus: string { Pending='pending'; Synced='synced'; Failed='failed' }`.
- Produce: `Permission::SyncRepositories = 'repositories.sync'`, concedido a `Role::Admin` (ya recibe `Permission::cases()`) y a `Role::Developer`.

- [ ] **Paso 1: pruebas.** `RepositoryRefTest`: `https://github.com/acme/billing-api`, con `.git`, con `/` final y con espacios alrededor dan `acme` / `billing-api`; son `UnsupportedRepository`: `https://gitlab.com/acme/x`, `http://github.com/acme/x`, `git@github.com:acme/x.git`, `https://github.com/acme` (sin repo), `https://github.com/acme/x/tree/main`, `https://evil.com/github.com/acme/x` y la cadena vacía. `BranchKindTest` (proveedor de datos): `main`/`master` → Main; `develop` → Develop; `feature/login` → Feature; `release/1.2.0` → Release; `hotfix/urgente` → Hotfix; `featurex`, `feature` (sin barra), `dependabot/npm/x` → Other; mayúsculas no cuentan (`Feature/X` → Other). `RoleTest`: añadir `developer sincroniza repositorios` = true, `viewer NO sincroniza` = false, `admin sincroniza` = true.
- [ ] **Paso 2: ejecutar** `docker compose exec php vendor/bin/phpunit tests/Unit/Git tests/Unit/Organization/Domain` → falla (clases inexistentes).
- [ ] **Paso 3: implementar** las clases con las firmas de arriba. `fromUrl` usa una expresión regular anclada `^https://github\.com/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?/?$` sobre la URL recortada; el nombre no puede ser `.` ni `..`.
- [ ] **Paso 4: ejecutar** de nuevo → verde.
- [ ] **Paso 5: commit** `test:` y `feat: dominio Git y permiso de sincronizar repositorios (fase 5a)`.

### Tarea 2: Adaptador de GitHub

**Archivos:**
- Crear: `src/Git/Domain/{RepositoryReader,RepositoryNotFound,RepositoryUnavailable}.php`, `src/Git/Infrastructure/GitHub/GitHubRepositoryReader.php`
- Pruebas: `tests/Unit/Git/Infrastructure/GitHubRepositoryReaderTest.php` (con `MockHttpClient` y `MockResponse`)

**Interfaces:**
- Produce: `interface RepositoryReader { /** @return list<Branch> */ public function branches(RepositoryRef $ref): array; /** @return list<Tag> */ public function tags(RepositoryRef $ref): array; /** @return list<CommitSummary> más recientes primero */ public function recentCommits(RepositoryRef $ref, int $limit): array; }`.
- Produce: `RepositoryNotFound` y `RepositoryUnavailable`, ambas `\DomainException` con mensaje apto para el usuario (`RepositoryNotFound`: «El repositorio no existe o no es público.»; `RepositoryUnavailable`: «GitHub no está disponible ahora mismo. Inténtalo más tarde.»; variante `RepositoryUnavailable::rateLimited()`: «Se alcanzó el límite de peticiones a GitHub. Inténtalo más tarde.»).
- Consume: `RepositoryRef`, `Branch`, `BranchKind::classify`, `Tag`, `CommitSummary`.

- [ ] **Paso 1: pruebas.** Con respuestas JSON de ejemplo de la API de GitHub: `branches` devuelve nombre, `BranchKind` y `commit.sha`; `tags` devuelve nombre y `commit.sha`; `recentCommits` devuelve sha, `commit.author.name`, **solo la primera línea** de `commit.message` y `commit.committer.date` como fecha. Se comprueba que la petición va a `https://api.github.com/repos/acme/billing-api/branches?per_page=100` (y `/tags`, `/commits?per_page=N`) con las cabeceras `Accept: application/vnd.github+json`, `X-GitHub-Api-Version: 2022-11-28` y un `User-Agent`. Errores: 404 → `RepositoryNotFound`; 403 con `x-ratelimit-remaining: 0` y 429 → `RepositoryUnavailable::rateLimited()`; 500 y un fallo de transporte → `RepositoryUnavailable`; **409 en `/commits` (repositorio vacío) → lista vacía**; un JSON que no es una lista → `RepositoryUnavailable`; el mensaje de ninguna excepción contiene la URL ni el cuerpo de la respuesta.
- [ ] **Paso 2: ejecutar** → falla.
- [ ] **Paso 3: implementar** `GitHubRepositoryReader(HttpClientInterface $http)` (constructor sin más dependencias, tiempo máximo 10 s). Un método privado `get(string $path): list<array>` centraliza cabeceras, traducción de errores y validación de forma; los tres métodos públicos solo mapean. Registrar el cliente en `services.yaml` y el alias `RepositoryReader` → `GitHubRepositoryReader`.
- [ ] **Paso 4: ejecutar** → verde.
- [ ] **Paso 5: commit** `test:` y `feat: lector de repositorios de GitHub por API REST (fase 5a)`.

### Tarea 3: Foto del repositorio en MongoDB

**Archivos:**
- Crear: `src/Git/Domain/{RepositorySnapshot,RepositorySnapshots}.php`, `src/Git/Infrastructure/Persistence/Mongo/{MongoRepositorySnapshots.php,Document/RepositorySnapshotDocument.php,Mapping/RepositorySnapshotDocument.mongodb.xml}`, `tests/Support/InMemoryRepositorySnapshots.php`
- Modificar: `config/packages/doctrine_mongodb.yaml` (mapping `Git`), `config/services.yaml` (excluir `Document/`, alias del puerto)
- Pruebas: `tests/Integration/Git/MongoRepositorySnapshotsTest.php`

**Interfaces:**
- Produce: `final readonly RepositorySnapshot(OrganizationId $organizationId, ProjectId $projectId, SyncStatus $status, array $branches, array $tags, array $commits, ?\DateTimeImmutable $syncedAt, ?string $error)` con fábricas `pending(OrganizationId, ProjectId)`, `synced(OrganizationId, ProjectId, list<Branch>, list<Tag>, list<CommitSummary>, \DateTimeImmutable)` y `failed(OrganizationId, ProjectId, string $error, \DateTimeImmutable)`. `failed` y `pending` **conservan** los datos de la última sincronización correcta si se les pasa la foto previa (`->withPreviousData(?self)`), para no vaciar la página por un fallo pasajero.
- Produce: `interface RepositorySnapshots { public function save(RepositorySnapshot $snapshot): void; public function ofProject(OrganizationId $organizationId, ProjectId $projectId): ?RepositorySnapshot; }`. `save` reemplaza la foto existente del mismo proyecto (una por proyecto y organización).

- [ ] **Paso 1: pruebas** de integración (estilo de `MongoProjectEventLogTest`, identificadores únicos por prueba): guardar y leer devuelve ramas con su `BranchKind`, tags y commits con fechas; guardar dos veces el mismo proyecto deja **una** sola foto; una foto de otra organización con el mismo `projectId` no se devuelve; `ofProject` de un proyecto sin foto es `null`; una foto `failed` con datos previos conserva las ramas.
- [ ] **Paso 2: ejecutar** → falla.
- [ ] **Paso 3: implementar** el documento con campos `organizationId`, `projectId`, `status`, `branches`, `tags`, `commits` (tipo `hash`/colección de hashes), `syncedAt` (`date_immutable`, opcional) y `error` (opcional). `save` hace upsert por `(organizationId, projectId)`. Añadir el *fake* en memoria.
- [ ] **Paso 4: ejecutar** → verde.
- [ ] **Paso 5: commit** `test:` y `feat: foto de repositorio en MongoDB (fase 5a)`.

### Tarea 4: Casos de uso de sincronización y consulta

**Archivos:**
- Crear: `src/Git/Domain/RepositorySyncQueue.php`, `src/Project/Domain/ProjectNotFound.php`, `src/Git/Application/{RequestRepositorySyncCommand,RequestRepositorySyncHandler,SyncRepositoryCommand,SyncRepositoryHandler,GetRepositoryOverviewQuery,GetRepositoryOverviewHandler,RepositoryOverview}.php`, `tests/Support/InMemoryRepositorySyncQueue.php`, `tests/Support/FakeRepositoryReader.php`
- Modificar: `src/Project/Domain/ProjectEvent.php` (tipos `repository.synced` y `repository.sync_failed`), `config/services.yaml` (añadir la exclusión `'../src/*/Application/*Overview.php'`), `src/Shared/Infrastructure/Http/WebExceptionSubscriber.php` (`ProjectNotFound` → 404)
- Pruebas: `tests/Unit/Git/Application/{RequestRepositorySyncHandlerTest,SyncRepositoryHandlerTest,GetRepositoryOverviewHandlerTest}.php`, `tests/Unit/Shared/Infrastructure/WebExceptionSubscriberTest.php`

**Interfaces:**
- Produce: `RepositorySyncQueue::enqueue(OrganizationId $organizationId, ProjectId $projectId, UserId $requestedBy): void`.
- Produce: `RequestRepositorySyncCommand(string $actorId, string $organizationId, string $projectId)` + handler (`__invoke(...): void`): comprueba `Permission::SyncRepositories`, carga el proyecto (`ProjectRepository::ofId`, si no existe `ProjectNotFound`), valida la URL con `RepositoryRef::fromUrl` (`UnsupportedRepository` sale al llamador), guarda la foto `pending` conservando los datos previos y encola.
- Produce: `SyncRepositoryCommand(string $organizationId, string $projectId, string $requestedBy)` + handler (ejecutado por el worker, **sin** comprobar permisos: ya se comprobaron al solicitar): lee ramas, tags y los últimos 30 commits; guarda `synced` y registra `repository.synced` (payload `name`, `branches`, `tags`, `commits`, `requestedBy`); si el lector lanza `RepositoryNotFound`/`RepositoryUnavailable`/`UnsupportedRepository`, guarda `failed` con el mensaje del dominio y registra `repository.sync_failed`; **no relanza** (un fallo esperado no debe reintentarse en bucle).
- Produce: `GetRepositoryOverviewQuery(string $actorId, string $organizationId, string $projectId)` → `RepositoryOverview(Project $project, ?RepositorySnapshot $snapshot, bool $canSync)`; exige `ViewProjects`; `canSync` según el rol del actor.
- Consume: `OrganizationAccess`, `ProjectRepository`, `ProjectEventLog`, `Clock`, `RepositoryReader`, `RepositorySnapshots`.

- [ ] **Paso 1: pruebas.** Solicitar: un developer deja la foto `pending` y un mensaje en la cola; un viewer o un extraño reciben `AccessDenied` y no se encola nada; un proyecto de otra organización o inexistente → `ProjectNotFound`; una URL no GitHub → `UnsupportedRepository` sin encolar ni guardar; una solicitud con foto previa conserva sus ramas. Sincronizar: guarda `synced` con ramas clasificadas, tags y commits, y registra `repository.synced`; con `RepositoryNotFound` guarda `failed` con el mensaje y los datos previos y registra `repository.sync_failed`, sin lanzar; con proyecto inexistente no hace nada. Consultar: viewer y developer ven la foto, `canSync` es falso para el viewer; un extraño recibe `AccessDenied`; sin foto devuelve `snapshot` nulo. `WebExceptionSubscriberTest`: `ProjectNotFound` produce la página 404.
- [ ] **Paso 2: ejecutar** → falla.
- [ ] **Paso 3: implementar** los puertos, los handlers y los *fakes*. `ProjectNotFound` extiende `\DomainException`. La API JSON no expone estos casos de uso, así que `ApiExceptionSubscriber` no cambia.
- [ ] **Paso 4: ejecutar** `docker compose exec php composer cs:fix` y `composer qa` → verde.
- [ ] **Paso 5: commit** `test:` y `feat: casos de uso de sincronización y consulta de repositorios (fase 5a)`. Abrir el PR **5a** contra `develop`.

---

# Parte 5b · Messenger, página de detalle y documentación

### Tarea 5: Messenger, RabbitMQ y worker

**Archivos:**
- Crear: `config/packages/messenger.yaml`, `src/Git/Infrastructure/Messaging/{SyncRepositoryMessage,SyncRepositoryMessageHandler,MessengerRepositorySyncQueue}.php`
- Modificar: `composer.json` (`symfony/messenger` y `symfony/amqp-messenger` `7.4.*`, `conflict` ampliado), `config/bundles.php` si hiciera falta, `compose.yaml` (servicio `worker`), `config/services.yaml` (alias `RepositorySyncQueue`)
- Pruebas: `tests/Integration/Git/MessengerRepositorySyncQueueTest.php`

**Interfaces:**
- Produce: `final readonly SyncRepositoryMessage(string $organizationId, string $projectId, string $requestedBy)` (solo identificadores: nada de objetos ni de datos del repositorio en la cola).
- Produce: `#[AsMessageHandler] SyncRepositoryMessageHandler::__invoke(SyncRepositoryMessage)` que delega en `SyncRepositoryHandler`; `MessengerRepositorySyncQueue implements RepositorySyncQueue` que despacha el mensaje en el bus.
- Configuración: transporte `async` con `%env(MESSENGER_TRANSPORT_DSN)%`, reintentos máximos 3 con espera creciente y transporte de fallos; el mensaje se enruta a `async`; en `when@test` el transporte es `in-memory://`.

- [ ] **Paso 1 (usuario):** `docker compose exec php composer require symfony/messenger:"7.4.*" symfony/amqp-messenger:"7.4.*"` y reconstruir si fuera necesario. Claude añade el bloque `conflict` y la configuración.
- [ ] **Paso 2: prueba** de integración: encolar produce **un** mensaje en el transporte en memoria con los identificadores correctos; el manejador del mensaje, ejecutado con un lector falso, deja la foto `synced`.
- [ ] **Paso 3: implementar** lo anterior y el servicio `worker` de `compose.yaml` (`php bin/console messenger:consume async --time-limit=3600`, mismo build y volúmenes que `php`, `restart: unless-stopped`, dependiente de RabbitMQ saludable).
- [ ] **Paso 4: ejecutar** `composer qa` → verde. Comprobación manual: `docker compose up -d worker` y `docker compose logs worker`.
- [ ] **Paso 5: commit** `test:` y `feat: sincronización asíncrona con Messenger y RabbitMQ (fase 5b)`.

### Tarea 6: Página de detalle del proyecto y botón de sincronizar

**Archivos:**
- Crear: `src/Git/Infrastructure/Http/Web/{ProjectDetailController,SyncRepositoryFormController}.php`, `templates/project/detail.html.twig`
- Modificar: `templates/project/index.html.twig` (el nombre del proyecto enlaza al detalle)
- Pruebas: `tests/Functional/Web/ProjectDetailTest.php`

**Interfaces:**
- Produce: `GET /app/organizations/{organizationId}/projects/{projectId}` (`web_project_detail`) y `POST .../sync` (`web_project_sync`, token CSRF `repository_sync`), ambos con `UuidRequirement::PATTERN`.
- La página muestra: nombre y URL del proyecto; estado de la sincronización (`pending`, `synced` con fecha, `failed` con el mensaje); ramas agrupadas por `BranchKind` (data attribute `data-branch-kind`); tags; últimos commits (sha corto, autor, mensaje, fecha). Sin foto: estado vacío con el botón. El botón «Sincronizar» solo se muestra si `is_granted('repositories.sync', organizationId)`. Éxito: 303 de vuelta al detalle; `UnsupportedRepository` → 422 con el error en línea.

- [ ] **Paso 1: pruebas funcionales** (transporte en memoria, foto sembrada en MongoDB con identificadores únicos): un miembro ve la foto con ramas por tipo, tags y commits; sin foto ve el estado vacío; el viewer no ve el botón; un developer solicita y obtiene 303 y la foto queda `pending`; **un viewer que fuerza el POST recibe 403 y no se encola nada** (token CSRF tomado de otra organización donde sí puede, como en la Fase 4); POST sin CSRF o con uno inválido → 403 y nada encolado; proyecto de la propia organización con URL no GitHub → 422 con el error en línea y nada encolado; **proyecto de otra organización → 404** y organización ajena e inexistente → el mismo 403; **un nombre de rama y un mensaje de commit con `<script>` salen escapados**; una foto `failed` muestra el mensaje y no revela nada interno.
- [ ] **Paso 2: ejecutar** → falla.
- [ ] **Paso 3: implementar** los controladores (`final readonly`, invocables, no `_api`) y la plantilla en el estilo de la Fase 4 (tokens `@theme`, mismos componentes).
- [ ] **Paso 4: ejecutar** `composer cs:fix` y `composer qa` → verde.
- [ ] **Paso 5: commit** `test:` y `feat: detalle de proyecto y sincronización de repositorio (fase 5b)`.

### Tarea 7: Dashboard: etiquetas reales y enlace

**Archivos:**
- Modificar: `templates/organization/dashboard.html.twig`, `tests/Functional/Web/OrganizationDashboardTest.php`

- [ ] **Paso 1: prueba:** las tres tarjetas dicen «Disponible con la Fase 6» (Calidad), «Fase 8» (Cobertura) y «Fase 9» (Seguridad); el test actual, que espera «Fase 5» en las tres, se actualiza. La actividad reciente muestra un evento `repository.synced` con el nombre del proyecto.
- [ ] **Paso 2–4:** ejecutar → falla; cambiar `phase:` en los tres `include`; ejecutar `composer qa` → verde.
- [ ] **Paso 5: commit** `test:` y `feat: etiquetas de fase reales en el dashboard (fase 5b)`.

### Tarea 8: ADR 0008 y documentación

**Archivos:**
- Crear: `docs/adr/0008-integracion-con-repositorios-git.md`, `docs/claude-code/fase-05-integracion-git.md`
- Modificar: `docs/adr/0004-roles-y-permisos.md` (permiso `repositories.sync`), `docs/adr/0003-reparto-de-datos-y-multitenancy.md` (foto de repositorio en MongoDB), `README.md` (estado, hoja de ruta, `docker compose up -d worker`)

- [ ] **Paso 1:** ADR 0008: GitHub por API sin clonar; puerto `RepositoryReader` y adaptador único; módulo `Git` dependiente de Project; foto por proyecto en MongoDB con commits embebidos (límite 30); sincronización asíncrona con reintentos y fallos esperados guardados como `failed`; permiso nuevo; sin token (límite de 60 peticiones/hora); consecuencias: sin webhooks (sincronización manual), la foto puede quedar desactualizada, el límite de peticiones, la ampliación a otros proveedores como adaptadores, y que el token cifrado por organización queda para más adelante.
- [ ] **Paso 2:** registro de Claude Code de la fase (distinguiendo la API de Claude, que llega en la Fase 6), con los límites reales de la sesión.
- [ ] **Paso 3:** comprobar los enlaces y `composer qa`; commit `docs: ADR 0008 y registro de la fase 5 (fase 5b)`. Abrir el PR **5b** contra `develop`.
