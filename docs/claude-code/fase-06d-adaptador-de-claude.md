# Claude Code en la fase 6d (adaptador de Claude y ADR)

Claude Code es la herramienta de desarrollo; la API de Claude es un servicio de la aplicación, aquí preparado pero no activo.

- Se consultó la documentación oficial antes de escribir el adaptador. Cambió el diseño: versión `2026-10-21`,
  sin `temperature`, y el razonamiento cuenta dentro de `max_tokens`.
- TDD con HTTP simulado: petición, respuesta con bloque de razonamiento, motivos de parada, límites y errores.
- Limitación: no se ha llamado a la API real (ADR 0010).
