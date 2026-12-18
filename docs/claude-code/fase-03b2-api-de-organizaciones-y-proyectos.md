# Fase 3b-2: API de organizaciones y proyectos con Claude Code

## Objetivo y entregables

Exponer por HTTP los casos de uso de organizaciones y proyectos con el actor tomado de la sesión. Entregables: tres endpoints JSON, traducción de excepciones del dominio, entry point que responde 401 JSON a la API y ADR 0006.

## Cómo se usó Claude Code (herramienta de desarrollo)

- **Diseño:** Claude Code propuso dejar la autorización solo en los casos de uso y aplazar los *voters* a la Fase 4 (YAGNI); se registró en el ADR 0006.
- **TDD:** primero las pruebas funcionales de aislamiento entre organizaciones (miembro de otra organización, organización inexistente indistinguible de una ajena, lector que no puede escribir) y de la defensa CSRF (415 con formulario).
- **Revisión de seguridad:** se comprobó a mano que el actor nunca viene del cliente y que ningún mensaje de error revela la existencia de recursos.
- **Límite:** Claude Code no pudo ejecutar la suite en su entorno; la validación real es en Docker.

> La **API de Claude** (funcionalidad inteligente dentro de la aplicación) no interviene aquí; llega en la Fase 6.

## Validación

```powershell
docker compose exec php composer cs:fix
docker compose exec php composer qa
```
