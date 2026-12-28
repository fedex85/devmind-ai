# Claude Code en la fase 6c1 (análisis en segundo plano)

Claude Code es la herramienta de desarrollo; la IA de la aplicación la sirve Groq.

- TDD: dominio, casos de uso, cola y persistencia con pruebas en rojo antes del código.
- Se sigue el patrón de la sincronización (guardar `pending`, encolar, worker), añadiendo reintento con retardo ante límites.
- La regla de rutas analizables pasa al dominio (`SourcePath`) para usarla al pedir y al leer.
