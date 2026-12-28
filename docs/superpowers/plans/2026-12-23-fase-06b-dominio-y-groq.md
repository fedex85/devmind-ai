# Fase 6b · Dominio de análisis y adaptador de Groq — plan

**Objetivo:** dado un archivo PHP, obtener un informe validado usando Groq.
**Diseño:** `docs/superpowers/specs/2026-12-23-fase-06-analisis-con-ia-design.md`

## Interfaces (`App\Analysis\Domain`)
- `CodeAnalyzer::model(): string` y `analyze(string $path, string $code): AnalysisReport`
- `AnalysisReport(int $score, string $summary, list<Finding> $findings)`: puntuación 0–100.
- `Finding(?int $line, Severity $severity, string $title, string $explanation, string $suggestion)`
- `Severity`: `high`, `medium`, `low`
- `AnalysisUnavailable` con `?int $retryAfterSeconds`

## Decisiones
- Esquema JSON estricto, `reasoning_effort: low`, sin razonamiento en la respuesta, 2.500 tokens de salida.
- El código va numerado por líneas; una línea que no existe en el archivo se descarta (queda `null`).
- Mensajes al usuario sin clave, cuerpo ni detalles del fallo. Sin clave no se hace ninguna petición.
- El prompt y la validación quedan separados del adaptador para reutilizarlos con Claude (6d).

## Tareas
- [ ] 1. Pruebas en `tests/Unit/Analysis/` y verlas fallar.
- [ ] 2. Dominio.
- [ ] 3. `AnalysisPrompt`, `AnalysisReportParser`, `Groq/GroqCodeAnalyzer`; `.env` y `services.yaml`.
- [ ] 4. `composer cs:fix` y `composer qa`; prueba real con la clave.

## Casos a vigilar
Respuesta cortada por longitud; líneas inventadas; instrucciones dentro del código analizado; límite de tokens por minuto.
