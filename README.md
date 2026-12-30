# DevMind AI

Plataforma para equipos de desarrollo que **audita código, gestiona errores, genera pruebas y analiza el ciclo de vida del desarrollo (SDLC)** con ayuda de IA. Unifica cuatro ideas de producto:

| Módulo | Qué resuelve |
| --- | --- |
| CodeGuardian AI | Auditoría de repositorios: OWASP Top 10, malas prácticas, refactorizaciones y puntuación de calidad |
| BugHunter AI | Gestión de errores: duplicados, gravedad, soluciones sugeridas y vínculo con incidencias históricas |
| TestForge AI | Generación de pruebas PHPUnit y detección de escenarios sin cubrir |
| SprintIQ | Análisis del SDLC: cuellos de botella, informes de sprint y deuda técnica |

> **Estado:** Fase 7 de 10 completada (gestión de errores y logs). Ver [hoja de ruta](#hoja-de-ruta).

## Claude Code vs. API de Claude

Dos usos distintos de IA, documentados por separado:

- **Claude Code** → herramienta con la que se *construye* el proyecto. Registro por fase en [`docs/claude-code/`](docs/claude-code) y reglas en [`CLAUDE.md`](CLAUDE.md).
- **API de Claude** → funcionalidad *dentro* de la aplicación (análisis de código, clasificación de errores, asistente). El adaptador está preparado, pero el proveedor activo es Groq para no generar gasto: ver el [ADR 0010](docs/adr/0010-proveedor-de-ia-groq-activo-claude-preparado.md).

> **Plan gratuito y plan de pago.** Con Groq gratuito se puede probar todo, pero con límites: archivos pequeños, analizados de uno en uno y pocas peticiones al día. Para sacarle partido en un equipo hace falta una IA de pago, que se activa poniendo su clave (`AI_PROVIDER=claude` y `CLAUDE_API_KEY` en `.env.local`).

## Arquitectura

Hexagonal con DDD ligero. Cada módulo se organiza en tres capas y la dependencia solo apunta hacia dentro; la regla se verifica con un test ([`tests/Architecture`](tests/Architecture)) que falla en el CI si alguien la rompe.

```
src/<Modulo>/
├── Domain/          # reglas de negocio puras y puertos (interfaces). Sin Symfony ni Doctrine
├── Application/     # casos de uso (commands/queries)
└── Infrastructure/  # adaptadores: HTTP, bases de datos, colas, API de Claude
```

Decisiones razonadas en [`docs/adr`](docs/adr).

## Puesta en marcha

Requisitos: Docker y Docker Compose.

```bash
make build      # construye las imágenes
make up         # levanta php, nginx, postgres, mongo, redis y rabbitmq
make install    # composer install
docker compose exec php composer assets:build                                    # estilos y JavaScript
docker compose exec php php bin/console doctrine:migrations:migrate              # tablas de PostgreSQL
docker compose exec php php bin/console doctrine:mongodb:schema:create --index   # índices de MongoDB
curl http://localhost:8081/health
```

Para entrar en la aplicación hace falta un usuario, y la web aún no tiene registro público. El primer usuario se crea desde la terminal (pide la contraseña de forma oculta; de 12 a 128 caracteres) y, si se indica `--organization`, queda como administrador de su primera organización:

```bash
docker compose exec php php bin/console app:user:create tu@correo.com --organization="Mi organización"
```

Después se entra en `http://localhost:8081/login`.

El análisis de código y las soluciones sugeridas necesitan una clave de IA. La de Groq es gratuita: crea `.env.local` con la línea `GROQ_API_KEY=tu_clave` y reinicia el trabajador con `docker compose restart worker`.

La sincronización de repositorios es asíncrona: el servicio `worker` consume la cola de RabbitMQ y se levanta con el resto del entorno. Para arrancarlo o comprobarlo por separado:

```bash
docker compose up -d worker
docker compose logs worker --tail 30
```

Respuesta esperada de `/health`:

```json
{ "status": "up", "checks": { "mongo": { "status": "up", "detail": "" }, "php": …, "postgres": …, "rabbitmq": …, "redis": … } }
```

### Actualizar desde una versión anterior

Repite `make install` y los tres comandos que le siguen, y reinicia el trabajador con `docker compose restart worker`. Desde la 0.7.0 la web se abre en el puerto 8081 en lugar del 8080 (se cambia con `APP_PORT`).

## Recibir errores de otras aplicaciones

Una aplicación envía sus errores a `POST /api/errors` con la clave de envío de su proyecto, que genera un administrador desde la página del proyecto. El contrato está en [`public/openapi.yaml`](public/openapi.yaml) y se sirve en `http://localhost:8081/openapi.yaml`.

## Calidad

```bash
make test   # PHPUnit (unitarias, arquitectura y funcionales)
make stan   # PHPStan nivel 8
make cs     # PHP CS Fixer (comprobación)
make qa     # las tres, igual que el CI
```

El pipeline de [GitHub Actions](.github/workflows/ci.yml) ejecuta lo mismo en cada push y pull request.

## Flujo de trabajo

Git Flow: `main` (producción), `develop` (integración) y `feature/*`, `release/*`, `hotfix/*`. Detalle en [`docs/git-flow.md`](docs/git-flow.md).

## Hoja de ruta

| Fase | Contenido | Días | Estado |
| --- | --- | --- | --- |
| 1 | Configuración de Symfony, Docker y Git Flow | 3 | Hecha |
| 2 | Arquitectura y bases de datos | 4 | Hecha |
| 3 | Autenticación, usuarios y permisos | 4 | Hecha |
| 4 | Dashboard con Twig | 4 | Hecha |
| 5 | Integración con repositorios Git | 5 | Hecha |
| 6 | Integración de inteligencia artificial | 7 | Hecha |
| 7 | Gestión de errores y logs | 5 | Hecha |
| 8 | Generación de pruebas automatizadas | 6 | Pendiente |
| 9 | Seguridad y revisiones OWASP | 4 | Pendiente |
| 10 | Testing, CI/CD y documentación | 5 | Pendiente |

MVP de alcance acotado, estimación orientativa de 47 días de trabajo; no es una plataforma lista para producción.
