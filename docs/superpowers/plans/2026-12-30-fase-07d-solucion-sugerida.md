# Fase 7d · Solución sugerida con IA — plan

**Objetivo:** pedir a la IA una causa probable y unos pasos para una incidencia, con ayuda de las parecidas ya resueltas.

## Decisiones
- **Conexión con la IA en `Shared`** (`LanguageModel`): la usan el análisis de código y las sugerencias, y la usará la
  revisión de pull requests. Cada módulo aporta sus instrucciones y valida la respuesta.
- **Nota de resolución**, opcional, al marcar una incidencia como resuelta. Sin ella, el historial no enseña nada.
  Se conserva si la incidencia se reabre.
- **Parecidas**: resueltas, con nota, de la misma organización y la misma clase de excepción. Tres como máximo.
- Solo bajo demanda y en segundo plano, con el mismo criterio de reintento que el análisis (espera de hasta 90 s, 3 intentos).
- Permiso `incidents.manage`. La sugerencia se guarda en MongoDB (`solution_suggestions`), una por incidencia.
- Se envía el error ya sin los datos sensibles reconocidos; la nota de resolución pasa por el mismo filtro.

## Casos a vigilar
Mensaje de la cola repetido; incidencia sin apariciones guardadas; respuesta vacía; texto del error que intenta dar órdenes
al modelo; cola caída.
