# Claude Code en la fase 6c2 (pantalla de calidad)

Claude Code es la herramienta de desarrollo; la IA de la aplicación la sirve Groq.

- TDD: consultas y páginas con pruebas en rojo antes del código.
- La lista consulta GitHub; el informe solo lee MongoDB, para que recargar no gaste cuota.
- En el entorno de pruebas, `SourceFileReader` es un doble: la suite nunca lee código de GitHub.
- El texto del modelo no es de fiar: Twig lo escapa y hay una prueba que lo comprueba.
- Prompt ajustado tras la prueba real de 6b: sin consejos genéricos y sin traducir términos técnicos.
  El cambio no tiene prueba automática; se valida leyendo un informe real.
