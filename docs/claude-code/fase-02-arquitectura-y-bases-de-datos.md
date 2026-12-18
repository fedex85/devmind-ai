# Fase 2: Arquitectura y bases de datos

## Objetivo
Dejar resuelta la persistencia: PostgreSQL con Doctrine ORM y MongoDB con Doctrine ODM, con multitenancia por
organización y con el dominio libre de Doctrine. Primer corte vertical con dos módulos (`Organization` y `Project`).

## Entregables
- Módulos `Organization` y `Project` con dominio, casos de uso (`CreateOrganization`, `RegisterProject`, `ListProjects`) y adaptadores.
- Identificadores tipados (`OrganizationId`, `ProjectId`) persistidos como UUID nativo.
- Mapeo XML en Infrastructure (ORM y ODM) y migración inicial de PostgreSQL.
- Histórico de eventos de proyecto en MongoDB.
- Sondas de salud de PostgreSQL y MongoDB en `/health`.
- ADR 0003: reparto de datos, multitenancy y consistencia entre bases.

## Cómo se usó la IA en esta fase

> Igual que en la Fase 1: sesión de chat con Claude. Si pasas a Claude Code en terminal, anótalo aquí.

| Etapa del SDLC | Qué se pidió | Qué se generó | Revisión humana |
| --- | --- | --- | --- |
| Requisitos | Alcance de la fase y reparto PostgreSQL/MongoDB | Criterio de reparto y límites (sin auth ni HTTP todavía) | [ ] |
| Arquitectura | Multitenancy y dominio sin Doctrine | ADR 0003, puertos con tenant obligatorio, mapeo XML | [ ] |
| Pruebas (TDD) | Pruebas antes que el código | Unitarias con repositorios en memoria e integración con bases reales | [ ] |
| Código | Implementación mínima | Módulos, tipos DBAL, repositorios, migración | [ ] |
| Seguridad | Aislamiento entre tenants y entradas | Puertos que exigen organización, URLs solo https y sin credenciales | [ ] |

## Validación (pendiente de ejecutar en tu máquina)

```powershell
docker compose exec php composer update
docker compose exec php composer cs:fix
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console doctrine:schema:validate
docker compose exec php composer qa
curl.exe -i http://localhost:8080/health
```

Anota aquí el resultado real y los ajustes necesarios.
