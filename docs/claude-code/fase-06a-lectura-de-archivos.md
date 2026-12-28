# Claude Code en la fase 6a (lectura de archivos)

Claude Code es la herramienta de desarrollo; no es la IA de la aplicación.

- Diseño: se compararon dos formas de ejecutar el análisis y el usuario eligió hacerlo en segundo plano.
- Restricción de coste: proveedor activo Groq (plan gratuito); el adaptador de Claude quedará sin ejecutar contra la API real.
- TDD: primero `GitHubSourceFileReaderTest` (14 casos en rojo), después el código.
- Refactorización: la petición a GitHub y sus errores pasan a `GitHubApi`, compartida por los dos lectores.
