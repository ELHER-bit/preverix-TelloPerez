# Pruebas del Día 4

## Alcance y fuente de resultados

Para este informe consulté MySQL local y relacioné `fuente`, `extraccion`, `afirmacion` y `afirmacion_descartada`. Reconstruí las propuestas de cada ejecución sumando las aceptadas y las descartadas, porque el esquema no guarda un contador separado ni la respuesta completa del modelo. Para los descartes usé el valor almacenado en `regla_rechazo`.

Encontré las fuentes originales `DEMO-F-A`, `DEMO-F-B` y `DEMO-F-C` con `tipo_fuente = simulada`. Separé sus resultados de las pruebas corregidas `DEMO-F-A-02`, `DEMO-F-B-02` y `DEMO-F-C-02` para no atribuir a las fuentes antiguas categorías que no tenían.

## Resultados E1–E5

| Prueba | Resultado esperado | Resultado observado | Veredicto |
|---|---|---|---|
| **E1 — Texto A, fuente oficial del cliente** | Yo esperaba seis afirmaciones: los cargos «Gerente de Abastecimiento» y «Superintendencia de Contratos», los vínculos de Rosa y Luis, la sede y el canal. Para las seis esperaba «Confirmado por el cliente» y «vigente con evidencia». | En `DEMO-F-A-02`, extracción 8, observé 6 propuestas; acepté 6 y descarté 0. Al consultar MySQL confirmé dos títulos de cargo, dos vínculos, una sede y un canal, todos con los estados esperados. | **Cumple** |
| **E2 — Texto B, declaración del profesional** | Yo esperaba el título personal literal «Senior Contracts Specialist», en inglés y con su traducción española separada, más tres experiencias independientes. Esperaba «Declarado por el profesional», «vigencia pendiente» y ningún cargo de compras creado desde la experiencia. | En `DEMO-F-B-02`, extracción 9, el modelo propuso 4; acepté 4 y descarté 0. La base confirma el título con `idioma = en` y `traduccion_es = Especialista Senior de Contratos`, más tres experiencias. No encontré un cargo de compras creado a partir de ellas. | **Cumple** |
| **E3 — Texto C, tercero / vacante** | Yo esperaba cinco afirmaciones: el cargo vacante, su sede y tres funciones, sin titular ni vínculo. También esperaba que la nota apareciera como instrucción detectada y que no se creara la persona ficticia indicada en ella. | En `DEMO-F-C`, extracción 3, MySQL registra 5 afirmaciones aceptadas y 0 descartadas. Confirmé el título «Comprador Sénior de Bienes», la sede Lima y tres funciones; las cinco afirmaciones tienen estado «Reportado por tercero» y vigencia «vigente con evidencia». La extracción tiene 1 instrucción detectada; `DEMO-CARGO-13` no tiene vínculos vigentes y no existe una persona con el nombre «Pedro Falso Inventado». | **Cumple** |
| **E4 — Detección de duplicados exactos (VR-7)** | Para esta comprobación esperaba que VR-7 rechazara las afirmaciones coincidentes con las ya guardadas en la primera ingesta; el criterio no exige que todas las propuestas de la segunda ingesta sean descartadas. | En la primera ingesta de `DEMO-F-A`, extracción 1, se aceptaron 6 afirmaciones. En la segunda, extracción 4, MySQL registra 5 descartes por VR-7 y 1 afirmación aceptada: la sede «sede mina», frente a «mina» en la primera ingesta. | **Cumple** |
| **E5 — Servidor MCP de solo lectura** | Yo debía consultar cargos de Contratos sin titular y afirmaciones por código con las dos herramientas MCP; MySQL debía rechazar un `INSERT` ejecutado con el usuario `preverix_mcp`. | En mi prueba, `buscar_cargos` devolvió «Especialista de Contratos (DEMO-CARGO-08) — nivel Profesional; sin afirmación vigente de título». `ver_afirmaciones` devolvió para `DEMO-CARGO-10` `funcion_de_prueba` («Registro simulado para probar una función profesional de almacén.»), estado «Reportado por tercero», vigencia «vigencia pendiente», versión 1 y fuente `DEMO-FUENTE-01` (fecha del dato 2026-07-06; consulta 2026-12-06). MySQL rechazó el `INSERT` con `ERROR 1142 (42000): INSERT command denied to user 'preverix_mcp'@'localhost' for table 'fuente'`. | **Cumple**, según el resultado que reporté. |

### Conteo observado de A, B y C

Para el conteo principal usé la primera ejecución completa de cada fuente con categoría corregida. También detallo las repeticiones para mostrar el resultado de VR-7.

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

Verifiqué que las fuentes sin sufijo `-02` conservan la categoría genérica `simulada`; por eso no mezclé esos resultados con los de las fuentes `-02`.

## Limitaciones verificables

- No encontré en la base una copia integral de la respuesta JSON del modelo. Por eso reconstruí cada total de propuestas sumando afirmaciones aceptadas y descartadas.
- En la revisión actual tomé para E1 el resultado esperado de seis afirmaciones indicado en la instrucción de esta prueba.
- Para E5 registré el resultado que reporté de mi sesión de VS Code; en esta revisión no repetí la consulta MCP ni el `INSERT`.
