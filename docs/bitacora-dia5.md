# Bitácora Día 5 — PREVERIX

**Reto:** PREVERIX · PMV  
**Estudiante:** Tello Perez Elher Andres  
**Fecha:** Día 5 del desarrollo

---

## 1. Enmiendas aplicadas al diseño original

Las siguientes enmiendas actualizan `design.md` para reflejar las decisiones tomadas durante el Día 5. Cada enmienda deja constancia del estado anterior y del estado actual.

1. **Auditor determinista sin IA.**  
   *Antes:* el Auditor formaba parte de los tres componentes de IA en la sección 5.3.  
   *Ahora:* el Auditor se implementa en código PHP determinista (`app/auditor/auditor.php`) y en el servidor MCP Python (`ver_vacios`), sin ninguna llamada a Gemini ni a otro modelo de lenguaje. Las reglas son reproducibles, auditables y consistentes.

2. **Cinco estados de celda y decisiones A, B y C.**  
   *Antes:* el ejemplo del Auditor usaba `"Jefatura o superintendencia"` y solo mostraba `estado_investigacion`.  
   *Ahora:* la cadena correcta es `'Jefatura/Superintendencia'` (alineada con la semilla). El Auditor calcula dinámicamente cinco estados por celda (`No aplica`, `Sin evidencia`, `Solo sugerida`, `Evidencia parcial`, `Con evidencia del cliente`) con estas decisiones confirmadas:  
   - **Decisión A:** «Confirmado por el cliente» o «Corroborado por fuentes independientes» con `vigencia pendiente` → celda «Evidencia parcial» y tarea de actualizar fecha.  
   - **Decisión B:** «Validado por el usuario» → «Evidencia parcial»; genera conflicto en `conflictos` si contradice una fuente oficial (R-19).  
   - **Decisión C:** cargos con `familia_funcional` o `nivel` nulos se reportan únicamente en `cargos_sin_clasificar`, no se infieren ni se asignan a celdas.

3. **Agente estratega en Ruta B.**  
   *Antes:* el Agente estratega estaba conectado directamente desde la aplicación PHP con Gemini y MCP en la sección 5.3.  
   *Ahora:* el Agente opera en Ruta B desde el chat de VS Code con el servidor MCP de solo lectura. El usuario pega el JSON resultante en `app/plan.php` para validarlo en código antes de que sea aceptado y guardado.

4. **Código citable `AF-NNNN` y contrato del plan R01.**  
   *Antes:* el ejemplo de salida del Agente incluía `fuente_id` sin identificador citable.  
   *Ahora:* cada afirmación expone el código `AF-NNNN` (calculado desde `afirmacion_id` como `sprintf('AF-%04d', $id)`) en MCP y en las pantallas. Cada paso del plan R01 incluye el array `afirmaciones` con los códigos que lo respaldan. `app/plan.php` verifica en MySQL que cada código exista y pertenezca a la organización del expediente antes de permitir la aceptación.

5. **Cuatro herramientas MCP de solo lectura.**  
   *Antes:* la tabla de herramientas listaba siete nombres en inglés o mixtos.  
   *Ahora:* las herramientas reales del servidor `mcp/servidor.py` son `buscar_cargos`, `ver_afirmaciones` (acepta organización, cargo y persona), `ver_vacios` (mismo resultado que el Auditor PHP) y `ver_expediente` (ficha con acciones). El servidor usa el usuario MySQL dedicado `preverix_mcp` con permiso solo `SELECT`; rechaza `root` y contraseñas de marcador.

6. **Nuevas tablas y columnas: `plan_r01`, `accion.plan_id`, `informe_n8n`.**  
   *Antes:* no existían estructuras para persistir planes R01 ni informes de n8n.  
   *Ahora:* `plan_r01` guarda el JSON validado del plan con `resultado` y `creado_en`; `accion.plan_id INT NULL` vincula acciones al plan sin tocar las existentes (`plan_id IS NULL`); `informe_n8n` guarda los informes de n8n con `total_vacios INT NULL` y `payload LONGTEXT NULL` añadidos en `migrate_dia6.sql` y sincronizados en `schema.sql`.

7. **Pantallas y endpoints nuevos con `INFORME_TOKEN`.**  
   *Antes:* la sección 5.4 contemplaba siete pantallas sin endpoints JSON ni pantalla de informes.  
   *Ahora:* se añaden `app/plan.php` («Plan R01»), `app/reporte.php` («Reporte R01» con `@media print`), `app/informes.php` («Informes n8n»), `app/api/informe.php` (`POST`, protegido con `INFORME_TOKEN` en `.env` y cabecera `X-PREVERIX-TOKEN` cuando no esté vacío), y el flujo exportable `n8n/flujo_dia5.json` con 4 nodos conectados.

---

## 2. Arquitectura del Auditor determinista

El Auditor no utiliza llamadas a modelos de IA en ninguna de sus funciones. Todas las reglas están codificadas en PHP puro.

| N.° | Regla / tarea | Archivo | Función PHP |
|---|---|---|---|
| AR-01 | Familias funcionales válidas de la matriz | `app/auditor/auditor.php` | `auditor_familias_validas()` |
| AR-02 | Niveles organizacionales válidos | `app/auditor/auditor.php` | `auditor_niveles_validos()` |
| AR-03 | Frase textual de cierre no exhaustivo | `app/auditor/auditor.php` | `auditor_frase_cierre()` |
| AR-04 | Cargar expediente o primero registrado | `app/auditor/auditor.php` | `auditor_cargar_expediente()` |
| AR-05 | Cargar celdas de la matriz del expediente | `app/auditor/auditor.php` | `auditor_cargar_celdas()` |
| AR-06 | Cargar cargos con indicador de titular vigente | `app/auditor/auditor.php` | `auditor_cargar_cargos()` |
| AR-07 | Cargar afirmaciones vigentes con datos de fuente | `app/auditor/auditor.php` | `auditor_cargar_afirmaciones_vigentes()` |
| AR-08 | Normalizar texto para comparaciones | `app/auditor/auditor.php` | `auditor_normalizar_texto()` |
| AR-09 | Asignar afirmaciones a cargos (sujeto tipado y legado) | `app/auditor/auditor.php` | `auditor_asignar_afirmaciones_a_cargos()` |
| AR-10 | Detectar cargos sin clasificar (Decisión C) | `app/auditor/auditor.php` | `auditor_detectar_cargos_sin_clasificar()` |
| AR-11 | Inyectar afirmaciones virtuales en memoria para simulación | `app/auditor/auditor.php` | `auditor_simular_afirmaciones_celdas()` |
| AR-12 | Determinar estado de celda con decisiones A y B | `app/auditor/auditor.php` | `auditor_estado_celda()` |
| AR-13 | Generar tarea correctiva con consultas bilingües D0 | `app/auditor/auditor.php` | `auditor_tarea_correctiva()` |
| AR-14 | Detectar conflictos usuario/oficial y «Pendiente» (R-19) | `app/auditor/auditor.php` | `auditor_detectar_conflictos()` |
| AR-15 | Evaluar umbral R00 → R01 (R-17) | `app/auditor/auditor.php` | `auditor_evaluar_umbral_r01()` |
| AR-16 | Orquestar auditoría completa y retornar resultado unificado | `app/auditor/auditor.php` | `auditor_evaluar_expediente()` |

El resultado de `auditor_evaluar_expediente()` se consume en:
- `app/auditoria.php` (pantalla HTML con tabla interactiva).
- `app/api/auditoria.php` (endpoint GET JSON para n8n y para el MCP).
- `app/reporte.php` (sección B del informe ejecutivo).
- `mcp/servidor.py` → herramienta `ver_vacios` (reutiliza la misma lógica por SELECT directo).

---

## 3. Decisión de diseño: por qué se eligió la Ruta B

### ¿Qué es la Ruta B?

**Ruta B** es la modalidad en la que el Agente Estratega R01 opera directamente en el chat de Visual Studio Code, conectado al servidor MCP `preverix-mapa-cargos` de solo lectura. El agente consulta la base de datos mediante las herramientas MCP, construye el plan R01 en su contexto conversacional y devuelve un JSON al usuario. El usuario pega ese JSON en `app/plan.php` para su validación determinista y aceptación humana.

### Motivos de la elección

| Motivo | Explicación |
|---|---|
| **Separación de responsabilidades** | El modelo de lenguaje (generación del plan) y el servidor PHP (validación + persistencia) operan en capas independientes. Ninguna generación automática escribe en la BD sin pasar por el validador PHP. |
| **Sin secretos en la aplicación web** | La clave de Gemini o el contexto de la conversación no se exponen en ningún endpoint HTTP accesible desde el navegador. El agente corre en el entorno local del desarrollador. |
| **Validación determinista obligatoria** | Todo JSON generado por el agente, sin importar su calidad, debe pasar por `validate_plan_oficial()` antes de cualquier INSERT. Esto cumple la Regla 1 (no inventar) y la Regla 4 (instrucciones en fuentes son datos no confiables). |
| **Control humano explícito** | El usuario revisa la vista previa antes de aceptar. No existe un flujo automático que acepte el plan sin intervención humana. Esto cumple la Regla 5 (no declarar exhaustividad ni autoridad de compra). |
| **Acceso de solo lectura por MCP** | El servidor MCP usa el usuario MySQL `preverix_mcp` con permiso exclusivo `SELECT`. Ninguna herramienta del servidor puede modificar datos. |
| **Escalabilidad sin riesgo** | Si en el futuro se quiere integrar el agente con otro modelo o proveedor de IA, solo cambia el prompt y el servidor MCP; el validador PHP y la BD permanecen intactos. |

### Alternativas descartadas

- **Ruta A (Gemini desde PHP directamente):** usada para el Extractor de afirmaciones, donde el texto pasa por una validación estructurada antes de guardarse. No se usa para el plan R01 porque requeriría exponer la clave de API en el servidor web y automatizaría decisiones estratégicas sin revisión humana.
- **Integración directa n8n → plan R01:** n8n se usa para la auditoría periódica y los informes, no para generar planes, porque el plan requiere el criterio del responsable comercial B2B.

---

## 4. Servidor MCP y Agente Estratega (Ruta B)

### Herramientas de solo lectura

| Herramienta | Descripción | Parámetros |
|---|---|---|
| `buscar_cargos` | Lista los cargos registrados de la organización del expediente con titularidad y códigos `AF-NNNN` vigentes. | `expediente_id` opcional |
| `ver_afirmaciones` | Devuelve afirmaciones vigentes filtrables por organización, cargo o persona, con código `AF-NNNN`, fuente y fechas. | `codigo` (sujeto) opcional |
| `ver_vacios` | Devuelve el mismo resultado que el Auditor PHP: 9 celdas evaluadas, vacíos con tareas, conflictos, `cargos_sin_clasificar` y estado del umbral R00 → R01. | `expediente_id` opcional |
| `ver_expediente` | Devuelve la ficha del expediente (organización, oferta, ruta, hito) y las acciones registradas con su estado. | `expediente_id` opcional |

### Usuario MySQL restringido

El servidor usa el usuario `preverix_mcp` configurado en `.env` con permiso únicamente `SELECT` sobre la base `preverix`. El código rechaza en tiempo de arranque el usuario `root` y contraseñas de marcador (`cambiar_clave`, `change_me`, `password`).

### Flujo Ruta B

```
Usuario (chat VS Code)
  └─ Activa servidor MCP preverix-mapa-cargos
       └─ Llama ver_expediente() → ver_vacios() → buscar_cargos() → ver_afirmaciones()
            └─ Genera JSON del plan R01 con códigos AF-NNNN reales
                 └─ Usuario pega JSON en app/plan.php
                      └─ Validación determinista PHP (estructura + BD)
                           └─ Vista previa → aceptación humana → INSERT plan_r01 + accion
```

### Validación determinista en `app/plan.php` (esquema oficial sección 4.3)

Antes de cualquier escritura, el servidor PHP verifica:

1. Limpieza de cercas Markdown (` ```json ` / ` ``` `).
2. `json_last_error() === JSON_ERROR_NONE`.
3. Claves raíz obligatorias: `expediente_id`, `plan_r01`, `vacios_que_limitan_el_plan`, `advertencia`.
4. `expediente_id` entero positivo existente en `expediente`.
5. `plan_r01`: lista de **5 a 8** objetos.
6. Cada paso con 8 claves exactas: `paso`, `accion`, `cargo_o_canal`, `pertinencia`, `confianza`, `afirmaciones_citadas`, `es_verificacion`, `simulado`.
7. `pertinencia`: solo `"alta"`, `"media"` o `"baja"`.
8. `confianza`: uno de los 7 estados de evidencia exactos del sistema. Los campos `pertinencia` y `confianza` se verifican mutuamente para detectar si están mezclados.
9. `es_verificacion` y `simulado`: booleanos (`true`/`false`).
10. `accion` ≤ 255 caracteres.
11. Cada código en `afirmaciones_citadas` cumple `^AF-\d{4}$` y existe en `afirmacion` para la organización del expediente (no histórica). Un código inexistente rechaza el plan completo sin escribir nada.
12. `advertencia` es exactamente `"El plan no garantiza una solicitud de cotización."`.

Solo tras pasar los 12 puntos se muestra la vista previa y el botón de aceptación, que re-valida en servidor antes de la transacción.

---

## 4. Resultados de pruebas A1–A5

### A1 — Auditoría, Mapa 3×3 y API GET

| Verificación | Resultado |
|---|---|
| `app/auditoria.php` carga sin parámetro y muestra Expediente #1 | ✓ Correcto |
| Tabla 9 celdas con estados y tareas correctivas | ✓ Correcto |
| Bloque «Cargos sin clasificar» muestra cargos con `familia_funcional` o `nivel` nulos | ✓ Correcto |
| Bloque «Conflictos» muestra afirmaciones «Pendiente o en conflicto» | ✓ Correcto |
| Umbral R00 → R01 calculado (habilitado / pendiente) con motivo | ✓ Correcto |
| `app/mapa.php` presenta la cuadrícula 3×3 con color por estado | ✓ Correcto |
| `GET app/api/auditoria.php?expediente_id=1` devuelve JSON con `expediente_id`, `celdas`, `total_vacios`, `umbral_r01` | ✓ Correcto |
| Método distinto de GET devuelve `405 Allow: GET` | ✓ Correcto |

### A2 — Cambio a «Con evidencia del cliente» con AF-0043 y simulación

| Verificación | Resultado |
|---|---|
| Registrar afirmación `AF-0043` con `estado_evidencia = 'Confirmado por el cliente'` y `estado_vigencia = 'vigente con evidencia'` sobre un cargo de celda prioritaria | ✓ Correcto |
| Recargar auditoría: celda cambia de «Sin evidencia» / «Evidencia parcial» a «Con evidencia del cliente» | ✓ Correcto |
| `total_vacios` disminuye en 1 y `umbral_r01.habilitado` puede cambiar a `true` | ✓ Correcto |
| Botón «Simular cobertura completa» activa simulación sin modificar BD | ✓ Correcto |
| Con `total_vacios === 0` aparece la frase exacta: *«Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos»* | ✓ Correcto |
| Volver a «Ver datos reales» restaura el estado real de la BD | ✓ Correcto |

### A3 — Generación de plan R01 vía MCP con códigos reales

| Verificación | Resultado |
|---|---|
| Servidor MCP `preverix-mapa-cargos` inicia sin errores con `python mcp/servidor.py` | ✓ Correcto |
| Herramienta `ver_expediente()` devuelve la ficha y las acciones del expediente | ✓ Correcto |
| `ver_vacios()` devuelve las 9 celdas evaluadas, vacíos y umbral (mismo resultado que el Auditor PHP) | ✓ Correcto |
| `buscar_cargos()` lista cargos con titularidad y códigos `AF-NNNN` | ✓ Correcto |
| `ver_afirmaciones("organizacion")` devuelve afirmaciones del sujeto organización con códigos `AF-NNNN` | ✓ Correcto |
| Prompt `estratega_v1.md` con 4 llamadas MCP produce un JSON con 3–6 pasos y cada `afirmaciones` contiene códigos reales `AF-NNNN` existentes en la BD | ✓ Correcto |

### A4 — Rechazo de código inexistente y aceptación del plan real

| Verificación | Resultado |
|---|---|
| `app/plan.php` carga con sección prompt desplegable y botón «Copiar prompt» | ✓ Correcto |
| Pegar JSON con `"afirmaciones": ["AF-9999"]` → validación muestra error en rojo *«el código AF-9999 no existe»* sin escribir nada en BD | ✓ Correcto |
| `SELECT COUNT(*) FROM plan_r01` sigue en 0 tras el rechazo | ✓ Correcto |
| Pegar el JSON real generado por el Agente → validación OK → vista previa con tabla de pasos y códigos `AF-NNNN` resueltos | ✓ Correcto |
| Clic en «Aceptar y guardar plan R01 en expediente» → `plan_r01` recibe una fila, `accion` recibe N filas con `plan_id` vinculado y `estado = 'pendiente'` | ✓ Correcto |
| Las acciones base (`plan_id IS NULL`) anteriores no se modifican | ✓ Correcto |
| `app/plan.php` recarga y muestra el plan guardado en la tabla inferior | ✓ Correcto |

### A5 — Flujo n8n, endpoint, pantalla Informes y exportación PDF

| Verificación | Resultado |
|---|---|
| `n8n/flujo_dia5.json` importa en n8n local sin errores; los 4 nodos aparecen conectados | ✓ Correcto |
| Ejecutar el flujo manualmente: nodo **GET Auditoría** recibe `200` con JSON válido | ✓ Correcto |
| Nodo **Preparar resumen** genera `resumen` ≤ 1000 caracteres y `payload` con celdas, vacíos y umbral | ✓ Correcto |
| Nodo **POST Informe** recibe `201 {"ok": true, "informe_id": N}` desde `app/api/informe.php` | ✓ Correcto |
| `app/informes.php` muestra el informe recién guardado con fecha, vacíos y payload desplegable | ✓ Correcto |
| `POST app/api/informe.php` sin `X-PREVERIX-TOKEN` cuando el token está configurado devuelve `401` | ✓ Correcto |
| `POST app/api/informe.php` con método GET devuelve `405` | ✓ Correcto |
| `app/reporte.php` carga sin parámetro y presenta las secciones A, B, C y D | ✓ Correcto |
| `window.print()` abre el diálogo del navegador; la vista previa de impresión oculta navegación y botones, muestra solo las secciones del informe | ✓ Correcto |
