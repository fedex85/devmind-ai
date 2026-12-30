# Fase 7c · Pantallas de incidencias — plan

**Objetivo:** ver las incidencias de una organización, consultar su detalle y resolverlas.

## Decisiones
- Lista por organización, no por proyecto: abiertas primero y, dentro de cada estado, por última aparición. Filtros por
  estado y proyecto en la URL. Un filtro que no se entiende se ignora.
- Máximo 100 incidencias; si hay más, la página lo dice.
- Ver requiere `projects.view`; resolver, `incidents.manage` (admin y developer).
- El detalle muestra las 10 últimas apariciones, con su traza plegada y escapada.
- La aplicación pasa a publicarse en el puerto 8081 por defecto: el 8080 lo usa otro proyecto del equipo local.

## Interfaces (`App\Incident`)
- `IncidentRepository::ofOrganization(org, ?status, ?projectId, limit)`; `Fingerprint::fromHash()`.
- `ListIncidentsHandler` → `IncidentListView`; `GetIncidentHandler` → `IncidentDetailView`.
- Rutas `web_incidents_index`, `web_incident_detail`, `web_incident_resolve`.
