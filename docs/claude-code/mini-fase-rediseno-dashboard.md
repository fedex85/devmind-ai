# Mini-fase: rediseño del dashboard con Claude Code

## Objetivo y entregables

Sustituir el estilo provisional del dashboard por una identidad propia y mostrar en él los datos de repositorios de la Fase 5, sin inventar cifras. Entregables: el puerto `RepositorySnapshots::ofOrganization`, el caso de uso `GetRepositoryActivityHandler`, el layout de organización con barra lateral, la plantilla del dashboard rediseñada, los tokens nuevos y el ADR 0009.

## Cómo se usó Claude Code (herramienta de desarrollo)

- **Diseño antes que código:** a partir de una captura de referencia de otro producto, Claude Code propuso tres direcciones distintas (no una copia) usando una skill de diseño frontend, primero solo en texto. Como el usuario pidió verlas, las maquetó en un canvas de diseño (tres pantallas con datos de ejemplo) y, a petición suya, hizo una cuarta que combina la primera y la tercera. Esa es la que se implementó.
- **Restricciones del proyecto aplicadas al diseño:** solo datos reales (las etapas futuras dicen su fase), sin selector de periodo que no filtra nada y con el texto «commits recientes» porque cada foto guarda solo 30 commits.
- **Arquitectura:** antes de programar se detectó que el diseño necesitaba datos de `Git` en un caso de uso de `Project`; se resolvió componiendo en el controlador (ADR 0009).
- **TDD por tareas:** puerto y fake (con una prueba que comprueba que el fake también aísla organizaciones), caso de uso (ventana de 30 días en UTC, ramas por tipo, fotos fallidas, aislamiento, permisos) y pruebas funcionales del dashboard que conservan los atributos `data-*` de la Fase 4.
- **Errores detectados al validar:** PHPStan señaló dos comprobaciones redundantes (`array_values` sobre una lista y `array_is_list` en una prueba). Se corrigieron con la salida real de `composer qa`.
- **Verificación visual:** las propuestas del canvas se revisaron con capturas antes de enseñarlas.
- **Límite:** Claude Code no puede ejecutar PHP en su entorno; la suite se valida en Docker. Al cerrar la Tarea 3 había 393 pruebas en verde.

> La **API de Claude** (funcionalidad inteligente dentro de la aplicación) sigue sin intervenir: llega con la Fase 6, que llenará la etapa Calidad.

## Validación

```powershell
docker compose exec php composer cs:fix
docker compose exec php composer qa
docker compose exec php php bin/console tailwind:build
```
