# Fase 1: Configuración de Symfony, Docker y Git Flow

## Objetivo
Dejar un esqueleto ejecutable, probado y con CI sobre el que construir las fases siguientes, sin añadir todavía lógica de negocio.

## Entregables
- Proyecto Symfony 7.4 sobre PHP 8.4 con estructura hexagonal por módulo.
- Entorno Docker Compose: PHP-FPM, Nginx, PostgreSQL, MongoDB, Redis y RabbitMQ con healthchecks.
- Herramientas de calidad: PHPUnit, PHPStan (nivel 8) y PHP CS Fixer; scripts de Composer y `Makefile`.
- Pipeline de GitHub Actions y modelo de ramas Git Flow.
- Módulo `Health` como primer corte vertical (puerto, caso de uso, adaptador, endpoint `/health`).
- Prueba de arquitectura que hace cumplir la regla de dependencia hexagonal.

## Cómo se usó la IA en esta fase

> **Herramienta:** esta fase se preparó en una sesión de chat con Claude, no con Claude Code en terminal.
> Para las fases siguientes, si quieres que el registro sea de Claude Code, trabaja con `claude` en la raíz del repo
> (leerá `CLAUDE.md` automáticamente) y actualiza esta tabla con lo que realmente hagas.

| Etapa del SDLC | Qué se pidió | Qué se generó | Revisión humana |
| --- | --- | --- | --- |
| Requisitos | Leer el contexto y fijar el alcance de la fase | Lista de entregables y límites (sin BD ni auth todavía) | [ ] |
| Arquitectura | Estructura de carpetas hexagonal | `src/Health/{Domain,Application,Infrastructure}`, ADR 0001 y 0002 | [ ] |
| Pruebas (TDD) | Escribir las pruebas antes que el código | 5 clases de prueba: dominio, aplicación, adaptador, arquitectura y funcional | [ ] |
| Código | Implementar lo mínimo para pasar las pruebas | Módulo `Health`, configuración de Symfony | [ ] |
| Infraestructura | Entorno reproducible | Dockerfile multi-stage, `compose.yaml`, Nginx, CI | [ ] |
| Seguridad | Evitar fugas de información | `/health` sin versiones ni excepciones, puertos en 127.0.0.1 | [ ] |

## Validación (pendiente de ejecutar en tu máquina)

```bash
make build && make up && make install
make qa
curl -i http://localhost:8080/health
```

Anota aquí el resultado real de cada comando y los ajustes que haya hecho falta.
