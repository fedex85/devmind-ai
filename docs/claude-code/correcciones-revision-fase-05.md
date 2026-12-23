# Correcciones tras la revisión de código (entre la Fase 5 y la 6)

## Objetivo y entregables

Corregir los errores e incongruencias encontrados al revisar todo el código antes de empezar la Fase 6, en tareas pequeñas y con pruebas.

| Tarea | Cambio |
| --- | --- |
| 1 | Las violaciones de índice único se traducen a errores del dominio |
| 2 | Crear una organización (y el primer usuario) es atómico |
| 3 | Con RabbitMQ caído la sincronización queda fallida, no pendiente con un 500 |
| 4 | Horas en `Europe/Madrid` y mismo color de aviso para los fallos |
| 5 | No se encola otra sincronización mientras hay una en curso |
| 6 | Solo se registran repositorios de GitHub |
| 7 | RabbitMQ en `/health`, sin consultas repetidas e índices en MongoDB |

## Cómo se usó Claude Code (herramienta de desarrollo)

- **Revisión:** leyó el código, la configuración, las plantillas, las migraciones y el CI, y ordenó los hallazgos. El usuario eligió cuáles corregir y que de momento solo se admita GitHub.
- **Pruebas y código:** escribió primero las pruebas y después el código en la carpeta del proyecto. Como no puede ejecutar PHP, cada tarea se validó en Docker con la salida real; los commits los hizo el usuario.
- **Fallos detectados al validar, introducidos por Claude Code:**
  - Una prueba de integración seguía construyendo el adaptador de la cola sin el logger nuevo (PHPStan).
  - Los dobles sobre dos interfaces no pasaban el análisis de tipos (PHPStan).
  - `ofIds` pasaba los identificadores como texto a Doctrine, cuando el tipo propio exige el objeto. Lo detectaron las pruebas de integración y funcionales (16 fallos, una sola causa).

> La **API de Claude** (funcionalidad inteligente dentro de la aplicación) no interviene: llega con la Fase 6.

## Validación

```powershell
docker compose exec php composer cs:fix
docker compose exec php composer qa
docker compose exec php php bin/console doctrine:mongodb:schema:create --index
docker compose restart worker
```

Al cerrar: 426 pruebas y 1144 comprobaciones en verde.

## Pendiente de la revisión

- La API responde 422 con el mensaje de cualquier `InvalidArgumentException`.
- Los commits muestran el nombre del autor junto a la fecha del *committer*.
- El dashboard carga los proyectos dos veces y comprueba la pertenencia tres veces por petición.
- La página de detalle pide recargar a mano mientras sincroniza.
- `/health` no comprueba Redis, que todavía no se usa.
