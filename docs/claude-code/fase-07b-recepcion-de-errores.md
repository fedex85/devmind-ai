# Claude Code en la fase 7b (recepción de errores)

Claude Code es la herramienta de desarrollo; esta entrega no usa IA dentro de la aplicación.

- TDD: claves, API de recepción, límite de envíos y página con pruebas en rojo antes del código.
- Doble revisión antes de entregar, a petición del usuario: comprobación automática (PHPStan, PHP CS Fixer y pruebas)
  y una segunda lectura del código.
- La limpieza de datos sensibles se hace antes de encolar: no pasan por RabbitMQ.
