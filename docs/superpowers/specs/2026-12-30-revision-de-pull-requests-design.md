# Revisión de pull requests con IA (diseño)

Mini-fase entre la 7 y la 8, aprobada el 2026-12-30.

## Intención
Revisar con IA los cambios de un pull request abierto y avisar cuando toca código que ya está fallando en producción.

## Objetivos y no objetivos
- Sí: elegir un PR abierto; revisarlo en segundo plano; informe por archivo y línea; cruce con incidencias abiertas.
- No: aprender de las respuestas, webhooks, otras plataformas, repositorios privados, aprobar o rechazar un PR.

## Qué se envía a la IA
Medido con el PR #26 de este repositorio (36 archivos PHP sin contar pruebas, 51 KB de cambios):

| Opción | Peticiones | Contexto |
| --- | --- | --- |
| A. Cada archivo entero | 36 | Mucho, pero señala también problemas que no son del PR |
| **B. Solo los cambios, en lotes de unos 10 KB** | 7 | El del propio cambio |
| C. Cambios y archivo entero | 36 o más | El mejor; necesita una IA de pago |

**Elegida: B.** Es la única que cabe en el plan gratuito de Groq (ADR 0010). La C queda como mejora para quien ponga su clave.

## Reglas
- Solo archivos PHP propios; las pruebas y los archivos borrados no se revisan.
- Máximo de unos 100 KB de cambios por PR. Lo que no se revisa aparece en el informe con su motivo.
- El informe es de un commit concreto: si el PR recibe cambios, se avisa.
- El código del PR es contenido ajeno: no puede dar órdenes al modelo, y lo que este escribe se escapa al mostrarlo.
- El cruce con incidencias compara rutas por el final (`/app/src/Order.php` y `src/Order.php`), porque el error trae la ruta
  del servidor.

## Arquitectura
Módulo nuevo `Review`, que depende de `Git`, `Project`, `Organization` e `Incident`. La lectura de GitHub es de `Git`
(puerto `PullRequestReader`). Los informes van a MongoDB. Ver exige `projects.view`; pedir una revisión, `analysis.run`.

## Entregas
R1 lista de PR abiertos · R2 revisión en segundo plano · R3 informe y cruce con incidencias ·
R4 (opcional, por decidir) publicar la revisión en GitHub como comentario, con un token de escritura.
