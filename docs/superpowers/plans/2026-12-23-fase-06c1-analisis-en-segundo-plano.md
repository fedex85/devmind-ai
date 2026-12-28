# Fase 6c1 · Análisis en segundo plano — plan

**Objetivo:** pedir el análisis de un archivo, ejecutarlo en el worker y guardar el resultado. La pantalla es 6c2.

## Decisiones
- Un registro por organización, proyecto y ruta, en MongoDB (`file_analyses`). Guarda el último informe.
- Permiso nuevo `analysis.run` (admin y developer).
- Misma `sha` y mismo modelo: no se llama otra vez al proveedor.
- Límite del proveedor con espera de hasta 90 s: se reencola con retardo, 3 intentos en total.
- La cola solo lleva identificadores y la ruta.

## Interfaces (`App\Analysis`)
- `FileAnalysis`, `AnalysisStatus`, `AnalysisJob`, puertos `FileAnalyses` y `AnalysisQueue`, `AnalysisNotQueued`.
- `RequestFileAnalysisHandler`, `RunFileAnalysisHandler`.
- `App\Git\Domain\SourcePath::isAnalyzable()`, compartida con el lector de GitHub.

## Casos a vigilar
Cola caída; archivo borrado entre la petición y la ejecución; límite diario; proyecto de otra organización.
