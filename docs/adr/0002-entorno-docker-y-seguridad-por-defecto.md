# ADR 0002: Entorno Docker reproducible y seguridad por defecto

- **Estado:** aceptada
- **Fase:** 1

## Contexto
El proyecto necesita seis servicios en local (PHP-FPM, Nginx, PostgreSQL, MongoDB, Redis, RabbitMQ) y debe poder
levantarlo cualquier revisor con un comando.

## Decisión
- Docker Compose con imagen PHP 8.4 multi-stage (`base`, `dev` con pcov, `prod` sin dependencias de desarrollo).
- Healthchecks en todos los servicios y `up --wait` para que el entorno esté listo de verdad.
- Puertos publicados solo en `127.0.0.1`; credenciales de desarrollo parametrizables por variables de entorno.
- Nginx sin `server_tokens`, con cabeceras básicas y ejecución restringida a `index.php`.
- El endpoint `/health` no revela versiones ni mensajes de excepción (OWASP A05/A09).
- Secretos reales fuera del repositorio (`.env.local`, ignorado por Git).

## Consecuencias
- El entorno de desarrollo es idéntico para todos y para el CI (PHP 8.4).
- La imagen `prod` es un punto de partida: el endurecimiento completo (usuario no root, TLS, escaneo de imagen) se aborda en la Fase 10.
