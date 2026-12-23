# ADR 0003: Reparto de datos entre PostgreSQL y MongoDB, y multitenancy

- **Estado:** aceptada
- **Fase:** 2

## Contexto
DevMind AI maneja dos tipos de datos con necesidades opuestas: datos de negocio pequeños, relacionales y que exigen
integridad (organizaciones, proyectos, usuarios), y datos de volumen creciente y forma variable (eventos, logs,
resultados de análisis de IA, conversaciones). Además, varias organizaciones comparten la plataforma y no pueden verse entre sí.

## Decisión

### Reparto de datos
| PostgreSQL (Doctrine ORM) | MongoDB (Doctrine ODM) |
| --- | --- |
| Organizaciones, proyectos, usuarios, roles, equipos, incidencias, suscripciones, configuración | Logs, resultados de análisis de IA, conversaciones, informes, eventos, resultados de pruebas, metadatos de commits, historial de seguridad |
| Integridad referencial, restricciones únicas, transacciones | Documentos anidados de forma variable, escrituras masivas, esquema flexible |

Criterio: *si necesita integridad y se consulta por relaciones, va a PostgreSQL; si es un hecho o un resultado que se
acumula y cuya forma cambia, va a MongoDB.* En esta fase se materializa con `Organization` y `Project` (PostgreSQL) y
`ProjectEvent` (MongoDB). Desde la Fase 5 también va a MongoDB la foto del repositorio de cada proyecto (`RepositorySnapshot`: ramas, tags y los últimos commits embebidos, una por proyecto y organización; ver ADR 0008).

### Dominio libre de Doctrine
El mapeo se define en XML dentro de `Infrastructure/Persistence/*/Mapping`. Las entidades de dominio no llevan atributos
de Doctrine y los identificadores son objetos valor (`OrganizationId`, `ProjectId`) convertidos por tipos DBAL propios
(`UuidIdType`) a `UUID` nativo de PostgreSQL. En MongoDB el modelo de persistencia (`ProjectEventDocument`) es distinto
del objeto de dominio (`ProjectEvent`), de modo que el esquema documental evoluciona sin tocar el dominio.

### Multitenancy: base de datos compartida, filtrado por `organization_id`
- Todo agregado de negocio guarda el `OrganizationId` del tenant.
- **El puerto lo hace obligatorio:** `ProjectRepository::ofId()` y `ofOrganization()` reciben la organización; no existe
  una consulta por id sin tenant. Un test de integración comprueba que un proyecto no es visible desde otra organización.
- Los eventos de MongoDB se filtran también por organización.
- Los agregados se referencian por identificador, sin asociaciones ORM ni claves foráneas entre agregados. Es una
  decisión consciente de DDD (cada agregado es su límite de consistencia); la existencia de la organización la valida el
  caso de uso `RegisterProjectHandler`.
- Pendiente para la Fase 3: obtener la organización activa del usuario autenticado (Symfony Security) y añadir un filtro SQL de
  Doctrine como defensa en profundidad.

### Consistencia entre bases de datos
No hay transacción distribuida entre PostgreSQL y MongoDB. `RegisterProjectHandler` escribe primero el dato
transaccional (PostgreSQL) y después el evento (MongoDB). Si MongoDB fallara tras confirmar PostgreSQL, el proyecto existiría
sin su evento de registro. Es aceptable en el MVP porque el evento es histórico y no determina el estado del negocio.
En la Fase 7 se sustituye por eventos publicados con Symfony Messenger sobre RabbitMQ (patrón *outbox*), con reintentos e idempotencia.
Desde la Fase 5 Messenger ya se usa para sincronizar repositorios (ADR 0008), pero el patrón *outbox* de los eventos sigue siendo trabajo de la Fase 7.

### Revisión tras la Fase 5
- **Transacciones en Application** mediante el puerto `TransactionManager`: crear una organización y su administrador es atómico.
- **Índices de MongoDB** que empiezan por `organizationId`, porque todas las consultas filtran por él: `(organizationId, projectId)` en `repository_snapshots` y `(organizationId, occurredAt)` en `project_events`. Se declaran en el mapeo XML y se crean con `doctrine:mongodb:schema:create --index`.

## Alternativas descartadas
- **Todo en PostgreSQL con columnas JSONB:** válido, pero no demuestra el criterio de elección y penaliza las escrituras masivas de logs.
- **Todo en MongoDB:** se pierde la integridad referencial y las restricciones únicas, valiosas para usuarios y organizaciones.
- **Una base de datos por tenant:** aislamiento máximo, pero coste operativo desproporcionado para un MVP.
- **Esquema por tenant en PostgreSQL:** complica las migraciones con Doctrine.

## Consecuencias
- Las pruebas de dominio y de casos de uso no necesitan base de datos (repositorios en memoria).
- Las pruebas de integración usan PostgreSQL y MongoDB reales en bases `*_test`.
- El aislamiento entre tenants depende del diseño de los puertos y se verifica con tests, no solo con disciplina.
