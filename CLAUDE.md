# DevMind AI: guía para Claude Code

Plataforma que audita código, gestiona errores, genera pruebas y analiza el SDLC con IA.
**Claude Code** es la herramienta con la que se desarrolla este repositorio. La **API de Claude** es una
funcionalidad de la aplicación (se integra en la Fase 6). No son lo mismo y no se mezclan en el código ni en la documentación.

## Stack (cerrado, no añadir otras tecnologías sin ADR)
PHP 8.4, Symfony 7.4 LTS, Twig, Symfony UX, Tailwind, PostgreSQL (Doctrine ORM), MongoDB (Doctrine ODM),
Messenger + RabbitMQ, Redis, Docker, PHPUnit, PHPStan, PHP CS Fixer, OpenAPI, GitHub Actions.

## Arquitectura
- Hexagonal + DDD ligero. Cada módulo vive en `src/<Modulo>/{Domain,Application,Infrastructure}`.
- Regla de dependencia: `Infrastructure -> Application -> Domain`. Se verifica en `tests/Architecture`.
- `Domain` no importa Symfony ni Doctrine. Los puertos (interfaces) están en `Domain`; los adaptadores en `Infrastructure`.
- CQRS solo donde aporte valor (lecturas pesadas de informes y dashboards); no por defecto.
- PostgreSQL: datos transaccionales (usuarios, organizaciones, proyectos, roles, equipos, incidencias, suscripciones, configuración).
  MongoDB: datos documentales y volumétricos (logs, resultados de análisis de IA, conversaciones, informes, eventos, resultados de pruebas, metadatos de commits, historial de seguridad).
- Multitenancia: toda consulta se filtra por organización (se implementa en la Fase 2).

## Forma de trabajar
1. TDD: primero la prueba (roja), luego el código mínimo, luego refactor.
2. Cambios pequeños y revisables; una rama `feature/*` por tarea (Git Flow, ver `docs/git-flow.md`).
3. Nada se da por terminado sin pasar `composer qa` (PHP CS Fixer + PHPStan nivel 8 + PHPUnit).
4. Seguridad por defecto (OWASP): sin secretos en el repo, sin filtrar detalles internos en respuestas, entrada validada.
5. Cada fase deja un registro en `docs/claude-code/` con qué se pidió, qué se generó y qué se revisó a mano.

## Comandos
`make up` · `make install` · `make test` · `make stan` · `make cs` · `make qa`
