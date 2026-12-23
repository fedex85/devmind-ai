# Fase 6 · Análisis de calidad con IA (diseño)

## Intención
Desde el detalle de un proyecto, elegir un archivo PHP, pulsar «Analizar» y ver una puntuación y los problemas
encontrados (línea, gravedad, explicación y cómo corregirlo). Sin gastar dinero real.

## Objetivos y no objetivos
- Sí: un archivo por análisis; resultados en MongoDB separados por organización; no repetir el análisis de un
  archivo sin cambios (misma `sha` y mismo modelo).
- No: analizar repositorios enteros o commits; repositorios privados; aplicar cambios en el código.

## Restricciones
- Plan gratuito de Groq (consultado el 2026-12-23, `openai/gpt-oss-120b`): 10 peticiones/min, 100/día,
  8.000 tokens/min, 200.000/día. Por eso el archivo tiene como máximo 12.000 bytes.
- El contexto pide la API de Claude. Se usa Groq como proveedor activo y se deja el adaptador de Claude
  preparado y probado solo con HTTP simulado. Se justificará en un ADR.
- El código analizado es texto no fiable: la respuesta del modelo se valida antes de guardarla y Twig la escapa.
- Las claves van en `.env.local`. Las pruebas y el CI no llaman a ningún proveedor.

## Enfoques considerados
1. **En segundo plano (elegido):** Messenger y RabbitMQ. No bloquea la página y permite reintentar ante límites.
   Obliga a manejar estados pendiente, hecho y fallido.
2. **En la petición:** menos código, pero la página espera y un límite del proveedor es un error para el usuario.

## Partes
- `src/Git`: puerto `SourceFileReader` y adaptador de GitHub (listar y leer archivos PHP).
- `src/Analysis`: puerto `CodeAnalyzer`, `Finding`, `AnalysisReport`; casos de uso pedir, ejecutar y consultar;
  adaptadores `Groq/` y `Claude/`, `Persistence/Mongo/`, `Messaging/`, `Http/Web/`.

## Entregas
6a lectura de archivos · 6b dominio y adaptador de Groq · 6c worker y pantalla · 6d adaptador de Claude y ADR.
