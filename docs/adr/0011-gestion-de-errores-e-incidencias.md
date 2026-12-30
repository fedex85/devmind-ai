# ADR 0011: Gestión de errores e incidencias

- **Estado:** aceptada
- **Fase:** 7 (gestión de errores y logs)

## Contexto

Otras aplicaciones envían sus errores a DevMind AI. Un mismo fallo puede llegar miles de veces, puede llegar repetido y puede traer datos sensibles. El ADR 0003 preveía introducir en esta fase el patrón *outbox*.

## Decisión

1. **Reparto de datos.** La incidencia (estado, gravedad, contador) y la clave de envío van a PostgreSQL; cada aparición con su traza y las sugerencias de la IA, a MongoDB; los contadores del límite de envíos, a Redis.
2. **Huella para agrupar.** Clase de la excepción, archivo y mensaje sin números ni identificadores. La línea no cuenta, porque cambia entre versiones.
3. **Gravedad por reglas, sin IA.** Sale del nivel PSR-3. Es gratis, inmediata y siempre da el mismo resultado. Solo sube; no baja sola.
4. **Clave de envío por proyecto.** Solo sirve para enviar errores. Se guarda su SHA-256, no la clave: es aleatoria y larga, así que no necesita un hash lento como el de las contraseñas.
5. **Recepción asíncrona.** `POST /api/errors` valida, oculta los datos sensibles y deja el error en RabbitMQ. Responde 202 sin esperar a las bases de datos donde se guarda.
6. **Sugerencias bajo demanda.** La IA solo se usa cuando alguien pulsa el botón, para no agotar los límites del proveedor (ADR 0010).
7. **Contrato OpenAPI escrito a mano** en `public/openapi.yaml`. Una prueba comprueba que las rutas existen y que los niveles son los del código, y fija la lista de campos y respuestas para que nadie la cambie sin darse cuenta.

## Por qué no hay *outbox*

El patrón resuelve un problema concreto: guardar un dato y publicar un mensaje sobre él sin que se pueda perder uno de los dos. En esta fase no se da ese caso:

- **Al recibir un error** solo hay una escritura: el mensaje. Si la cola falla, la respuesta es 503 y quien envía puede reintentar.
- **Al procesarlo** hay dos (MongoDB y PostgreSQL), pero las hace el mismo mensaje y se puede repetir entero: la aparición se guarda una vez por `eventId` y el contador se recalcula desde MongoDB con la fila bloqueada. Si falla la segunda, el reintento llega al mismo resultado.
- **Al pedir una sugerencia**, si no se puede encolar, queda como fallida y se puede volver a pedir.

Un *outbox* añadiría una tabla, un proceso que la vacíe y su vigilancia sin evitar ningún fallo de estos.

## Alternativas descartadas

- *Guardar el error en la propia petición*: más simple, pero una avalancha de errores cargaría las bases de datos justo cuando algo va mal.
- *Contador sumado en cada aparición*: un reintento contaría dos veces.
- *Generar el contrato con un bundle*: añade una dependencia y atributos en los controladores para documentar dos rutas.

## Consecuencias

- **Los datos sensibles se ocultan por patrones:** reduce el riesgo, no lo elimina.
- **Los eventos de actividad del proyecto siguen sin *outbox*** (ADR 0003): si MongoDB falla justo después de registrar un proyecto, falta esa línea en la actividad. Se acepta porque es solo informativa.
- **Un mensaje que agota sus reintentos** pasa a la cola `failed` y no crea la incidencia hasta que alguien lo reprocesa.
- **Con Redis caído se siguen aceptando errores, pero sin límite de envíos.** `/health` lo comprueba y responde 503.
- **El contrato cubre solo `/api/errors` y `/health`.** El resto de la API se documenta en la Fase 10.
