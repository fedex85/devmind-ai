# Claude Code en la fase 7a (incidencias)

Claude Code es la herramienta de desarrollo; esta entrega no usa IA dentro de la aplicación.

- Diseño escrito y aprobado antes del código; TDD con las pruebas en rojo primero.
- Al planificar los reintentos del worker apareció un riesgo: contar un error dos veces si PostgreSQL falla después de
  escribir en MongoDB. Se resolvió recalculando el contador desde MongoDB.
- Ocultar datos sensibles está dentro de `ErrorReport`: no se puede crear uno sin pasar por el filtro.
