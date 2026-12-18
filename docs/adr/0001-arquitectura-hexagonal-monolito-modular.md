# ADR 0001: Arquitectura hexagonal en un monolito modular

- **Estado:** aceptada
- **Fase:** 1

## Contexto
DevMind AI integra cuatro productos (auditoría, errores, pruebas, SDLC) y depende de servicios externos
(PostgreSQL, MongoDB, RabbitMQ, Redis, API de Claude). Es un MVP de 47 días desarrollado por una sola persona.

## Decisión
Un único despliegue Symfony (monolito modular) con módulos en `src/<Modulo>/{Domain,Application,Infrastructure}`
y arquitectura hexagonal: el dominio define puertos y la infraestructura los implementa.
La regla `Infrastructure -> Application -> Domain` se verifica con un test automático.

## Alternativas descartadas
- **Microservicios:** sobrecoste operativo (despliegue, trazabilidad, contratos) sin beneficio para un MVP de un solo desarrollador.
- **Capas clásicas de Symfony (Controller/Entity/Repository):** acopla el negocio a Doctrine y dificulta probar sin base de datos.

## Consecuencias
- Positivas: dominio y casos de uso se prueban sin framework ni base de datos; cambiar de proveedor de IA o de almacenamiento solo toca adaptadores; los módulos pueden extraerse a servicios más adelante.
- Negativas: más ficheros y algo de código de mapeo; se compensa con tests rápidos y límites claros.
- La demostración mínima de la fase es el módulo `Health` (puerto `DependencyProbe`, caso de uso `GetHealthReport`, adaptador `PhpRuntimeProbe`).
