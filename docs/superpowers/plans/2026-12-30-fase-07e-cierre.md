# Fase 7e · Cierre de la fase — plan

**Objetivo:** que el dashboard muestre las incidencias, documentar la API de recepción y dejar escritas las decisiones.

## Decisiones
- **Dashboard**: total de abiertas, cuántas son críticas y las 5 más repetidas. Es otra lectura (`GetIncidentSummaryHandler`)
  compuesta en el controlador, como las del ADR 0009.
- **OpenAPI**: `public/openapi.yaml`, escrito a mano y servido como archivo estático. Una prueba compara el contrato con el
  código (ruta, método, niveles, límites) para que no se separen. Cubre `/api/errors` y `/health`; el resto de la API, en la Fase 10.
- **Sonda de Redis** en `/health`. En pruebas no hay Redis: se le pasa una URL vacía.
- **ADR 0011** con las decisiones de la fase y la nota sobre *outbox* en el ADR 0003.
