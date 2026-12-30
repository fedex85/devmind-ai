# ADR 0010: Proveedor de IA: Groq activo y Claude preparado

- **Estado:** aceptada
- **Fase:** 6 (integración de inteligencia artificial)

## Contexto

El contexto del proyecto pide la **API de Claude** para las funciones inteligentes de la aplicación. Es una API de pago y este proyecto se desarrolla sin gastar dinero real. Groq ofrece un plan gratuito con modelos abiertos que admiten salida en JSON con esquema.

No hay que confundirla con **Claude Code**, la herramienta con la que se desarrolla el proyecto: eso no cambia.

## Decisión

1. **Puerto `CodeAnalyzer`.** El dominio y los casos de uso no conocen al proveedor.
2. **Groq es el proveedor activo** (`AI_PROVIDER=groq`, modelo `openai/gpt-oss-120b`).
3. **Claude es el proveedor previsto para un uso real.** `ClaudeCodeAnalyzer` está escrito y se activa con `AI_PROVIDER=claude` y una clave en `CLAUDE_API_KEY`, sin tocar código.
4. **Instrucciones, esquema y validación compartidos** (`AnalysisPrompt`, `AnalysisReportParser`): cada adaptador solo traduce el protocolo HTTP de su proveedor.
5. **La clave se llama `CLAUDE_API_KEY`**, no `ANTHROPIC_API_KEY`, para que Claude Code no la tome por error y genere gasto.

## Alternativas descartadas

- *Usar solo la API de Claude*: cumple el contexto al pie de la letra, pero cada análisis cuesta dinero.
- *Usar solo Groq*: menos código, pero no quedaría nada preparado para el proveedor que pide el contexto.
- *Cambiar de proveedor automáticamente si uno falla*: podría generar gasto sin que nadie lo decida.

## Consecuencias

- **El adaptador de Claude no está validado contra la API real.** Sus pruebas usan HTTP simulado, escrito a partir de la documentación oficial consultada el 2026-12-23 (versión `2026-10-21`). Antes de activarlo hay que hacer una prueba con una clave real y un límite de gasto.
- **La calidad de los informes es la del modelo de Groq**; con Claude puede ser distinta. El informe muestra qué modelo lo generó.
- **Cambiar de modelo vuelve a analizar los archivos** cuando alguien lo pide: un informe solo se reutiliza si coinciden el contenido y el modelo.
- **Límites del plan gratuito** (consultados el 2026-12-23): 10 peticiones/min, 100/día, 8.000 tokens/min y 200.000/día. De ahí el máximo de 12.000 bytes por archivo.
- **El código analizado sale hacia un tercero.** La pantalla lo avisa. Solo se admiten repositorios públicos de GitHub.

## Evolución prevista

Quien use la aplicación podrá poner su propia clave de Claude. Hoy se hace por instalación, con variables de entorno: vale para una empresa que despliega su propia copia. Que cada organización ponga la suya desde la web queda para más adelante, porque exige guardar la clave cifrada en PostgreSQL, un permiso de administrador y elegir el proveedor por organización, no de forma global.

## Actualización (fase 7d)

- **La conexión con la IA pasa a `Shared`.** El puerto `LanguageModel` recibe instrucciones y un esquema y devuelve JSON; `GroqLanguageModel` y `ClaudeLanguageModel` lo implementan y `LanguageModelFactory` elige según `AI_PROVIDER`. `CodeAnalyzer` (análisis) y `SolutionAdvisor` (sugerencias) lo usan sin repetir el protocolo de cada proveedor.
- **Para sacarle partido de verdad hace falta una IA de pago.** El plan gratuito sirve para desarrollar, probar y hacer demostraciones, pero sus límites obligan a analizar archivos pequeños, de uno en uno y bajo demanda, y a cortar las trazas largas. Un uso diario en equipo, o la revisión de pull requests completos prevista después de la Fase 7, necesita una cuenta de pago: basta con `AI_PROVIDER=claude` y una clave, previa prueba contra la API real.
