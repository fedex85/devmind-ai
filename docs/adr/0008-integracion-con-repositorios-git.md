# ADR 0008: Integración con repositorios Git

- **Estado:** aceptada
- **Fase:** 5 (5a dominio, adaptador de GitHub, persistencia y casos de uso; 5b Messenger, página de detalle y documentación)

## Contexto

Las fases siguientes (calidad con IA, pruebas, seguridad) necesitan conocer el repositorio de cada proyecto: sus ramas, sus tags y su actividad reciente. Hay que obtener esos datos sin ejecutar ni descargar código ajeno, sin bloquear la web mientras se espera a un servicio externo, y sin romper el aislamiento entre organizaciones (ADR 0003).

## Decisión

1. **Solo GitHub, solo metadatos, por su API REST y sin clonar.** Se leen ramas, tags y commits recientes (sha, autor, primera línea del mensaje y fecha). Nunca se descarga ni se ejecuta código del repositorio: eso queda para las Fases 6 y 8, con sus propias garantías.
2. **Puerto `RepositoryReader` y un único adaptador** (`GitHubRepositoryReader`, con `symfony/http-client`). Qué es una URL de GitHub se define una sola vez, en `Shared/Domain/GitHubRepositoryUrl`: `Project` la exige al registrar y `RepositoryRef::fromUrl` al sincronizar. Los proyectos guardados antes con otro proveedor se siguen viendo, pero no se sincronizan. Ampliar a GitLab o Bitbucket es añadir un adaptador y relajar esa regla.
3. **Módulo nuevo `Git`** (`Domain`, `Application`, `Infrastructure`) que depende de `Project`, y este de `Organization`; nunca al revés. Así no hay ciclos y el dashboard de Project no lee datos de Git.
4. **Una foto por proyecto en MongoDB** (`repository_snapshots`, ver ADR 0003), con ramas, tags y los últimos 30 commits embebidos. Es un dato documental que se reemplaza en cada sincronización; el modelo de persistencia (`RepositorySnapshotDocument`) es distinto del objeto de dominio (`RepositorySnapshot`). Las ramas se clasifican con Git Flow (`BranchKind`: main, develop, feature, release, hotfix, other).
5. **Sincronización asíncrona.** La web solo autoriza, valida y encola: `RequestRepositorySyncHandler` guarda la foto `pending` **antes** de encolar (así el trabajador nunca puede ser pisado por ella) y publica un `SyncRepositoryMessage` con solo identificadores en RabbitMQ (Symfony Messenger). El servicio `worker` de `compose.yaml` consume la cola `async` y ejecuta `SyncRepositoryHandler`.
6. **Fallos esperados guardados como `failed`.** Repositorio inexistente o privado, GitHub caído, límite de peticiones o URL no admitida dejan la foto en `failed` con un mensaje del dominio escrito para el usuario y se registra `repository.sync_failed`; no se relanzan, porque reintentarlos no los arreglaría. Un error inesperado sí se propaga y Messenger lo reintenta 3 veces con espera creciente (1, 2 y 4 s) antes de pasarlo al transporte `failed`. Una foto `failed` o `pending` conserva los datos de la última sincronización correcta (`withPreviousData`), y la página los sigue mostrando con un aviso.
7. **Permiso nuevo `repositories.sync`** para admin y developer (ADR 0004). El viewer solo consulta, con `projects.view`. Como siempre, la comprobación vive en Application (`OrganizationAccess::assertCan`); el *voter* solo oculta el botón.
8. **Sin token por ahora.** Solo repositorios públicos, con el límite de GitHub para peticiones sin autenticar (unas 60 por hora y por IP). Cada sincronización hace tres peticiones.
9. **Superficie web.** `GET /app/organizations/{org}/projects/{proyecto}` y `POST .../sync` con CSRF propio (`repository_sync`). Un proyecto de otra organización es un 404; una organización ajena y una inexistente dan el mismo 403. Todo texto procedente de GitHub se escapa en la plantilla.

## Alternativas descartadas

- *Clonar el repositorio*: más lento, ocupa disco y obliga a aislar la ejecución de código ajeno. Los metadatos bastan para esta fase.
- *Sincronizar dentro de la petición web*: la página dependería de la latencia y la disponibilidad de GitHub, y un fallo sería un 500.
- *Guardar la foto en PostgreSQL*: es un dato documental, de forma variable y que se reemplaza entero; encaja mejor en MongoDB (ADR 0003).
- *Registrar GitHub como proveedor genérico desde el principio*: se añade cuando haya un segundo proveedor real; el puerto ya lo permite.

## Consecuencias

- **Sin webhooks:** la sincronización es manual (botón «Sincronizar»). La foto puede quedar desactualizada hasta la siguiente.
- **Límite de peticiones:** con el uso sin token, varios usuarios detrás de la misma IP comparten las 60 peticiones por hora. Al agotarlo, la foto queda `failed` con un mensaje claro. El token cifrado por organización (que sube el límite y permite repositorios privados) queda para más adelante.
- **Datos truncados:** solo se lee la primera página de ramas y tags (100 elementos), y los 30 commits más recientes del historial.
- **`syncedAt` es la fecha del último intento terminado**, correcto o fallido. Tras un fallo ya no se sabe cuándo fue la última sincronización buena.
- **Broker caído:** si RabbitMQ no responde, el adaptador de la cola lanza `RepositorySyncNotQueued` (y deja el detalle en el log) y la foto queda `failed` conservando los datos anteriores. `/health` comprueba también RabbitMQ.
- **Una sincronización a la vez:** la foto `pending` guarda `requestedAt`; durante 5 minutos pedir otra no encola nada y el botón se desactiva. Pasado ese tiempo se considera atascada y puede relanzarse.
- **Sin índice único** por `(organizationId, projectId)`: el índice existe, pero no es único. Dos peticiones exactamente simultáneas aún podrían encolar dos veces y crear dos documentos; la consulta devuelve uno.
- **MongoDB no se limpia en las pruebas web** (ver ADR 0007); las pruebas de esta fase usan identificadores únicos y vacían su propia colección.
- **Eventos en el histórico:** `repository.synced` (con nombre, número de ramas, tags y commits, y quién lo pidió) y `repository.sync_failed` (con el mensaje para el usuario). Aparecen en la actividad reciente del dashboard.
- **Mensajes con solo identificadores:** nada del repositorio viaja por la cola; el trabajador vuelve a leer lo que necesita. El patrón *outbox* para eventos sigue siendo trabajo de la Fase 7 (ADR 0003).
