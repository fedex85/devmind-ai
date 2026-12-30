# Fase 7b · Recepción de errores — plan

**Objetivo:** que una aplicación externa envíe errores con una clave de su proyecto y acaben en una incidencia.

## Decisiones
- Una clave activa por proyecto. Generar otra sustituye a la anterior; revocarla deja de aceptar errores.
- La clave (`dmk_` y 64 caracteres hexadecimales) se muestra una vez. Se guarda su SHA-256: con 256 bits aleatorios no
  hace falta un hash lento.
- Permiso nuevo `ingest_keys.manage`, solo admin.
- `POST /api/errors` con `Authorization: Bearer <clave>`: 202, 401, 413 (más de 64 KB), 422, 429 y 503.
- Límite por clave con `symfony/rate-limiter` sobre Redis: 120 por minuto (3 en pruebas, sin Redis).
- El error se limpia de datos sensibles antes de entrar en RabbitMQ.
- La respuesta que muestra la clave no redirige: pasarla por la sesión la dejaría escrita en disco.

## Interfaces (`App\Incident`)
- Dominio: `IngestKey`, `IngestKeyId`, `IngestKeySecret`; puertos `IngestKeyRepository`, `IngestLimiter`, `ErrorQueue`;
  `InvalidIngestKey`, `IngestLimitExceeded`, `ErrorNotQueued`.
- Aplicación: `IssueIngestKeyHandler`, `RevokeIngestKeyHandler`, `GetIngestKeyHandler`, `ReceiveErrorHandler`.
- Infraestructura: tabla `ingest_keys`, `RecordErrorMessage`, `ReceiveErrorController`, página `/ingest-key` del proyecto.
