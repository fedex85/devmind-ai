# Claude Code en la fase 6b (dominio de análisis y Groq)

Claude Code es la herramienta de desarrollo; la IA de la aplicación es, en esta fase, un modelo servido por Groq.

- Documentación consultada antes de escribir el adaptador: salidas estructuradas y modelos de razonamiento de Groq.
- TDD: primero `AnalysisReportTest` y `GroqCodeAnalyzerTest` (20 casos en rojo), después el código.
- La respuesta del modelo se trata como no fiable: `AnalysisReportParser` la valida antes de crear el informe.
- El prompt y la validación quedan fuera del adaptador para reutilizarlos con Claude en 6d.
