# Claude Code en la fase 7d (solución sugerida)

Claude Code es la herramienta de desarrollo; la IA de la aplicación la sirve Groq por defecto (ADR 0010).

- Primero, un cambio sin funcionalidad nueva: la conexión con la IA pasa a `Shared` (`LanguageModel`) para no repetir los
  adaptadores de Groq y Claude en cada módulo.
- TDD y doble revisión: comprobación automática en una copia del repositorio y segunda lectura, también visual.
- El diseño inicial usaba «incidencias parecidas ya resueltas», pero no se guardaba cómo se resolvieron. Se añadió la nota.
