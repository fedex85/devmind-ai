# ADR 0009: Dashboard con datos de repositorios y nueva identidad visual

- **Estado:** aceptada
- **Fase:** mini-fase entre la 5 y la 6 (rediseño del dashboard)

## Contexto

El dashboard de la Fase 4 tenía un estilo provisional (ADR 0007) y solo mostraba proyectos, miembros y actividad. Desde la Fase 5 cada proyecto puede tener una foto de su repositorio en MongoDB (ADR 0008), pero el dashboard no la usaba. Además, el ADR 0008 fija que `Project` no depende de `Git`, y el dashboard es un caso de uso de `Project`.

El diseño elegido combina dos propuestas del canvas de diseño: una «sala de control» con barra lateral y un «recorrido del SDLC» que muestra las etapas del producto (Código, Calidad, Pruebas, Seguridad) y cuáles están ya activas.

## Decisión

1. **Composición en la capa web.** `OrganizationDashboardController` llama a tres casos de uso independientes: `GetOrganizationDashboardHandler` (`Project`), `ListProjectsHandler` (`Project`) y el nuevo `GetRepositoryActivityHandler` (`Git`). Así ningún módulo de Application depende de otro; la regla la sigue vigilando `HexagonalDependencyRuleTest`. El dashboard se pide primero, para que la autorización y el 403 idéntico para organización ajena o inexistente no cambien.
2. **Nueva lectura en `Git`.** `RepositorySnapshots::ofOrganization` devuelve todas las fotos de la organización, y `GetRepositoryActivityHandler` (permiso `projects.view`) calcula: repositorios sincronizados y fallidos, commits por día de los últimos 30 días, ramas por tipo de Git Flow y el estado de cada proyecto. Los días se cuentan en UTC.
3. **Las fotos fallidas o pendientes con datos anteriores suman sus ramas y commits** (son los datos que la página de detalle también muestra), pero no cuentan como sincronizadas.
4. **Solo datos reales.** Las etapas Calidad, Pruebas y Seguridad aparecen vacías y dicen qué fase las llenará (6, 8 y 9). Sin datos de repositorios, la etapa Código invita a sincronizar uno en lugar de mostrar ceros. No hay selector de periodo porque no habría nada que filtrar.
5. **Identidad visual.** Los tokens de `@theme` pasan a una base grafito con ámbar como acento (acción principal y lo que pide atención), verde agua para la etapa Código y un color por etapa; los títulos usan IBM Plex Sans Condensed. El acento cambia en toda la interfaz porque las pantallas solo usan tokens.
6. **Layout de organización.** `templates/layout/organization.html.twig` aporta la barra lateral (secciones y etapas del ciclo). `base.html.twig` gana un bloque `page` para poder sustituir la cabecera sin duplicar el `<head>`.

## Alternativas descartadas

- *Que `GetOrganizationDashboardHandler` lea las fotos de `Git`*: rompe la dirección de dependencias del ADR 0008.
- *Un módulo nuevo de «informes» que dependa de todos*: más estructura de la que hace falta para una pantalla; se puede extraer si aparecen más vistas agregadas.
- *Guardar contadores ya calculados al sincronizar*: más rápido de leer, pero duplica datos y obliga a mantenerlos coherentes; con decenas de proyectos por organización la agregación en memoria es suficiente.

## Consecuencias

- **«Commits recientes», no «commits en 30 días».** Cada foto guarda solo los 30 últimos commits del repositorio, así que en un repositorio muy activo el gráfico se queda corto. El texto de la pantalla lo dice así para no prometer una cifra que no tenemos.
- **Coste de la consulta:** el dashboard carga todas las fotos de la organización (con sus ramas y commits embebidos), apoyándose en el índice por `organizationId`. Si crece, se añadirá una proyección con solo los campos necesarios.
- **Tres lecturas por petición:** cada caso de uso comprueba la pertenencia por su cuenta. Es redundante pero barato, y mantiene cada caso de uso seguro por sí solo.
- **Proyectos, Miembros y el detalle de proyecto** usan el mismo layout de organización.
- **Horas:** las plantillas muestran `Europe/Madrid`, pero el gráfico de commits sigue agrupando por día UTC.
- **Google Fonts por CDN** suma una familia más; la decisión sobre CSP sigue pendiente de la Fase 9.
- **Actualización (fase 6e):** la etapa Calidad ya está activa. Muestra la nota media, los archivos analizados y los problemas graves con una cuarta lectura, `GetQualitySummaryHandler` (`Analysis`), compuesta también en el controlador.
