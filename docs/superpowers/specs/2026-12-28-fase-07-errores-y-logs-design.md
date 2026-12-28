# Fase 7 · Gestión de errores y logs (diseño)

## Intención
Otras aplicaciones envían sus errores a DevMind AI. Los repetidos se agrupan en una incidencia con su gravedad y
la IA sugiere una solución cuando alguien la pide.

## Objetivos y no objetivos
- Sí: recibir errores por API con una clave por proyecto; agrupar duplicados; gravedad por reglas; resolver y reabrir;
  solución sugerida con incidencias parecidas ya resueltas.
- No: asignar incidencias a desarrolladores; pruebas de regresión (Fase 8); subir archivos de log.

## Reparto de datos
- **PostgreSQL**: incidencias (estado, gravedad, contador) y claves de envío.
- **MongoDB**: cada aparición con su traza (`error_occurrences`). Es la fuente del contador.
- **Redis**: límite de envíos por clave.

## Consistencia sin *outbox*
1. Se guarda la aparición en MongoDB; repetirla con el mismo `eventId` no crea otra.
2. En una transacción de PostgreSQL, con la fila bloqueada, se recalcula el contador desde MongoDB y se guarda la incidencia.

Si falla el paso 2, el worker reintenta y el resultado es el mismo. El ADR 0003 preveía *outbox* para esta fase: aquí no
hace falta, y se justificará en el ADR de la fase.

## Reglas
- **Agrupación**: clase de la excepción, archivo y mensaje sin números ni identificadores. La línea no cuenta, porque
  cambia entre versiones.
- **Gravedad**: emergency, alert y critical → crítica; error → alta; warning → media; resto → baja. Sube si llega una
  aparición más grave; nunca baja sola.
- **Reapertura**: una incidencia resuelta se reabre si el error ocurre después de resolverla, no si llega tarde uno anterior.
- **Datos sensibles**: contraseñas, tokens, correos y argumentos de la traza se ocultan antes de guardar. Es un filtro por
  patrones: reduce el riesgo, no lo elimina.

## Entregas
7a dominio y persistencia · 7b claves y API de recepción · 7c pantallas · 7d solución sugerida con IA ·
7e dashboard, OpenAPI y ADR.
