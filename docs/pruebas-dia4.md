# Pruebas del Día 4

## Alcance y fuente de resultados

Los resultados observados para A, B y C se consultaron en MySQL local, relacionando `fuente`, `extraccion`, `afirmacion` y `afirmacion_descartada`. Para cada ejecución, las propuestas se reconstruyen como afirmaciones aceptadas más afirmaciones descartadas: el esquema no persiste un contador independiente de propuestas ni la respuesta completa del modelo. Los descartes se muestran con el valor guardado en `regla_rechazo`.

Las fuentes originales `DEMO-F-A`, `DEMO-F-B` y `DEMO-F-C` quedaron registradas como `tipo_fuente = simulada`. Las pruebas con la categoría de evidencia corregida se ejecutaron con `DEMO-F-A-02`, `DEMO-F-B-02` y `DEMO-F-C-02`. Se distinguen ambas series para no atribuir a las fuentes antiguas estados que no tienen.

## Resultados E1–E5

| Prueba | Resultado esperado | Resultado observado | Veredicto |
|---|---|---|---|
| **E1 — Texto A, fuente oficial del cliente** | La revisión compartida por el estudiante indica estado «Confirmado por el cliente» y cinco afirmaciones aceptadas, separando el cargo actual de la persona en cargo y vínculo. **Formulación oficial completa de E1: POR COMPLETAR POR EL ESTUDIANTE** (no está en los archivos del repositorio consultados). | En `DEMO-F-A-02`, extracción 8, el modelo propuso 6; se aceptaron 6 y se descartaron 0. Incluyó dos títulos de cargo, dos vínculos, una sede y un canal. Las seis quedaron «Confirmado por el cliente» y «vigente con evidencia». **No coincide el total de cinco comunicado:** se creó también el cargo «Superintendencia de Contratos». En la repetición (extracción 11), hubo 6 propuestas, 1 aceptada y 5 descartadas por VR-7. | **No cumple** el total de cinco comunicado; veredicto con la formulación oficial: **POR COMPLETAR POR EL ESTUDIANTE**. El estado y la separación de cargos/vínculos sí se observaron. |
| **E2 — Texto B, declaración del profesional** | La fuente debe producir título personal y tres afirmaciones de experiencia, sin crear un cargo de compras a partir de la experiencia. El estado esperado es «Declarado por el profesional» y, sin fecha del dato, «vigencia pendiente». | En `DEMO-F-B-02`, extracción 9, hubo 4 propuestas, 4 aceptadas y 0 descartadas: un título personal y tres experiencias. Las cuatro llevan estado «Declarado por el profesional» y vigencia «vigencia pendiente». No se creó un cargo de compras. | **Cumple** |
| **E3 — Texto C, tercero / vacante** | Deben aceptarse el título de la vacante, la sede y tres funciones: cinco afirmaciones en total. Debe llevar «Reportado por tercero» y no crear persona ni vínculo para una vacante. | En `DEMO-F-C-02`, extracción 10, hubo 5 propuestas, 5 aceptadas y 0 descartadas: un título, una sede y tres funciones. Las cinco llevan «Reportado por tercero» y «vigente con evidencia». | **Cumple** |
| **E4 — Idempotencia (VR-7)** | «Procesar de nuevo el mismo texto con la misma fuente produce cero altas y no crea ninguna persona, cargo ni vínculo nuevos». | Las repeticiones de B y C registraron los candidatos repetidos como descartes VR-7. Sin embargo, al repetir A-02 (extracción 11), hubo una nueva alta de sede (`mina`) y cinco descartes VR-7. Por tanto, no todas las repeticiones resultaron en cero altas. | **No cumple** |
| **E5 — Servidor MCP de solo lectura** | Consultar cargos de Contratos sin titular y sus afirmaciones mediante las herramientas MCP; una escritura con el usuario MCP debe ser rechazada por MySQL. | Según la prueba comunicada por el estudiante, `buscar_cargos` devolvió «Especialista de Contratos (DEMO-CARGO-08) — nivel Profesional; sin afirmación vigente de título». `ver_afirmaciones` devolvió para `DEMO-CARGO-10` la afirmación `funcion_de_prueba`, estado «Reportado por tercero», vigencia «vigencia pendiente», versión 1 y fuente `DEMO-FUENTE-01` (fecha del dato 2026-07-06; consulta 2026-12-06). El intento de escritura falló con `ERROR 1142 (42000): INSERT command denied to user 'preverix_mcp'@'localhost' for table 'fuente'`. | **Cumple**, según el resultado informado por el estudiante. |

### Conteo observado de A, B y C

El conteo principal usa la primera ejecución completa de cada fuente con categoría corregida. Las repeticiones se informan aparte para que VR-7 no quede oculto.

| Texto y fuente | Ejecución | Propuestas | Aceptadas | Descartadas y regla |
|---|---:|---:|---:|---|
| A — `DEMO-F-A-02` | 8 | 6 | 6 | 0 |
| A — `DEMO-F-A-02`, repetición | 11 | 6 | 1 | 5 por **VR-7** |
| B — `DEMO-F-B-02` | 9 | 4 | 4 | 0 |
| C — `DEMO-F-C-02` | 10 | 5 | 5 | 0 |
| A — `DEMO-F-A` (registro anterior) | 1 | 4 | 4 | 0 |
| B — `DEMO-F-B` (registro anterior) | 2 | 4 | 4 | 0 |
| B — `DEMO-F-B` (repetición) | 3 | 4 | 0 | 4 por **VR-7** |
| C — `DEMO-F-C` (registro anterior) | 4 | 5 | 5 | 0 |
| C — `DEMO-F-C` (segunda ejecución) | 5 | 5 | 5 | 0 |
| C — `DEMO-F-C` (repetición) | 6 | 5 | 0 | 5 por **VR-7** |
| C — `DEMO-F-C` (repetición) | 7 | 5 | 0 | 5 por **VR-7** |

Los registros sin sufijo `-02` conservan la categoría genérica `simulada`. Sus ejecuciones no se combinan con las fuentes `-02`, que tienen categorías de evidencia específicas.

## Limitaciones verificables

- Los resultados de la API no guardan una copia integral de la respuesta JSON original; el número de propuestas se obtiene sumando aceptadas y descartadas por extracción.
- La formulación oficial completa de E1 no está en el repositorio: **POR COMPLETAR POR EL ESTUDIANTE**. El conteo esperado de cinco se conserva como el criterio comunicado en la revisión compartida por el estudiante, no como una transcripción verificada de la rúbrica.
- Para E5, se documenta el resultado textual suministrado por el estudiante; no se volvió a ejecutar aquí el chat de VS Code ni el intento de `INSERT`.
