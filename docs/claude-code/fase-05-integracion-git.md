# Fase 5: integración con repositorios Git con Claude Code

## Objetivo y entregables

Que cada proyecto pueda sincronizar desde GitHub sus ramas, tags y últimos commits, guardarlos en MongoDB y verlos en una página de detalle. Se entregó en dos partes:

- **5a (dominio, adaptador, persistencia y casos de uso):** módulo `Git`, permiso `repositories.sync`, lector de GitHub por API REST, foto del repositorio en MongoDB y los casos de uso de solicitar la sincronización, ejecutarla y consultarla.
- **5b (Messenger, web y documentación):** sincronización asíncrona con Messenger y RabbitMQ y un servicio `worker`, página de detalle del proyecto con botón «Sincronizar», etiquetas de fase reales en el dashboard y el ADR 0008.

## Cómo se usó Claude Code (herramienta de desarrollo)

- **Diseño primero:** antes de escribir código se aprobaron las decisiones (solo GitHub, solo lectura de metadatos, sin clonar, módulo `Git` que depende de `Project`, sincronización asíncrona, permiso nuevo, sin token por ahora) y un plan de ocho tareas repartido en dos PR. El plan queda en `docs/superpowers/plans/`.
- **TDD:** en cada tarea primero las pruebas (`test:`) y después el código (`feat:`), con dos commits por tarea. Las pruebas fijan los casos que importan: una URL que no es de GitHub se rechaza sin encolar, un viewer que fuerza el POST recibe 403 y no se encola nada, un proyecto de otra organización es un 404, una organización ajena y una inexistente dan el mismo 403, un fallo de GitHub deja la foto `failed` sin revelar nada interno y un nombre de rama o un mensaje de commit con `<script>` sale escapado.
- **Pausas y confirmaciones:** la fase se detuvo tras la Tarea 2 y se retomó después; cada tarea se avanzó solo cuando la anterior estaba validada.
- **Lectura del repositorio:** para las Tareas 3 a 8 Claude Code leyó el repositorio real (convenciones de los mapeos de MongoDB, de los controladores y de las pruebas funcionales) en lugar de suponerlas, y escribió los ficheros directamente en la rama de trabajo.
- **Errores detectados al validar:** una prueba de integración pedía el servicio `message_bus`, que ya no existe en Symfony 7.4 (se usa `messenger.bus.default`), y PHPStan señaló un tipo de cadena no vacía y una lista mal tipada en una prueba funcional. Se corrigieron con la salida real de `composer qa`.
- **Límite:** Claude Code no pudo ejecutar PHPUnit, PHPStan ni `composer` en su entorno (sin PHP 8.4); la validación real es en Docker, con la salida pegada de vuelta. Al cerrar la fase la suite tenía 366 pruebas y 940 aserciones en verde.

- **Comprobación real:** con el servicio `worker` levantado (`Consuming messages from transport "async"`), una sincronización pedida desde la web llegó a MongoDB y la página de detalle mostró ramas, tags y commits. Para poder entrar se añadió después el comando `app:user:create`, porque hasta entonces los usuarios solo se creaban dentro de las pruebas. `composer audit` señaló cuatro avisos de `twig/twig` (corregidos en la 3.32.1), que se tratan en un PR aparte.

> La **API de Claude** (funcionalidad inteligente dentro de la aplicación) no interviene aquí: esta fase solo recoge los metadatos del repositorio que usará la Fase 6.

## Validación

```powershell
docker compose up -d
docker compose exec php composer cs:fix
docker compose exec php composer qa
docker compose logs worker --tail 30
```
