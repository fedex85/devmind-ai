# Claude Code en la fase 7e (cierre de la fase 7)

Claude Code es la herramienta de desarrollo; en esta entrega no interviene la IA de la aplicación.

- TDD: resumen de incidencias, sonda de Redis y contrato OpenAPI, con las pruebas en rojo antes del código.
- La sonda se probó además contra un Redis real: funcionando, con contraseña, apagado y sin responder.
- El contrato se validó con `openapi-spec-validator`, además de la prueba que lo compara con el código.
- **Error de razonamiento detectado:** se añadió un PING creyendo que hacía falta. La prueba ya pasaba sin él, porque Symfony
  consulta al servidor al conectar. Se quitó.
- *Outbox*: estaba previsto para esta fase y se descartó con motivos (ADR 0011).
