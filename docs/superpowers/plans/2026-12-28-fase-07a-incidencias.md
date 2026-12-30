# Fase 7a · Incidencias — plan

**Objetivo:** registrar un error, agruparlo en una incidencia y poder resolverla. La API es 7b y la pantalla 7c.

## Interfaces (`App\Incident`)
- Dominio: `Incident`, `IncidentId`, `IncidentStatus`, `Severity`, `ErrorLevel`, `ErrorReport`, `EventId`, `Fingerprint`,
  `SensitiveData`; puertos `IncidentRepository` y `ErrorOccurrences`; `IncidentNotFound`, `IncidentAlreadyExists`.
- Aplicación: `RecordErrorHandler` (sin permiso: lo autoriza la clave de envío, 7b) y `ResolveIncidentHandler`
  (permiso nuevo `incidents.manage`: admin y developer).
- Infraestructura: tabla `incidents` y colección `error_occurrences`.

## Casos a vigilar
Mensaje repetido por el worker; dos errores nuevos iguales a la vez; reloj adelantado del emisor; caracteres nulos, que
PostgreSQL rechaza; error antiguo que llega después de resolver.
