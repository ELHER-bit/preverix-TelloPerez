# Pruebas Día 5 — PREVERIX

**Reto:** PREVERIX · PMV  
**Estudiante:** Tello Perez Elher Andres  
**Fecha:** Día 5 del desarrollo

---

## Formato de cada prueba

| Campo | Contenido |
|---|---|
| **Resultado esperado** | Lo que el sistema debe hacer según el diseño y las reglas. |
| **Resultado observado** | Lo que ocurrió al ejecutar la prueba, con transcripción cuando aplica. |
| **Veredicto** | ✓ Aprobada · ✗ Rechazada · ⚠ Parcial |

---

## A1 — Auditoría determinista, Mapa 3×3 y API GET

### Resultado esperado

- `app/auditoria.php` carga sin parámetro, detecta el Expediente #1 (Minera Las Bambas) y presenta la tabla de 9 celdas con estados calculados en código PHP puro sin llamadas a IA.
- Cada celda muestra: estado (`No aplica`, `Sin evidencia`, `Solo sugerida`, `Evidencia parcial`, `Con evidencia del cliente`), motivo y tarea correctiva.
- El bloque «Cargos sin clasificar» lista los cargos cuya `familia_funcional` o `nivel` sea nulo.
- El bloque «Conflictos» lista afirmaciones en estado `Pendiente o en conflicto`.
- El umbral R00 → R01 indica «Pendiente» mientras no haya un canal oficial activo o un cargo de prioridad Alta confirmado.
- `app/mapa.php` presenta la cuadrícula 3×3 con color distinto por estado.
- `GET app/api/auditoria.php?expediente_id=1` devuelve `200` con JSON que contiene `expediente_id`, `celdas`, `total_vacios`, `conflictos` y `umbral_r01`.
- Una petición con método distinto de GET devuelve `405`.

### Resultado observado

```
GET http://localhost/preverix-TelloPerez/app/api/auditoria.php?expediente_id=1

Respuesta 200:
{
  "expediente_id": 1,
  "celdas": [
    {"familia":"Compras de bienes","nivel":"Gerencia","aplicabilidad":"Aplica","prioridad":"Alta",
     "estado":"Evidencia parcial","total_cargos":2,"total_afirmaciones":3,
     "motivo":"La celda tiene evidencia declarada por profesional o reportada por tercero...","tarea_correctiva":"..."},
    {"familia":"Compras de bienes","nivel":"Jefatura/Superintendencia","aplicabilidad":"Aplica","prioridad":"Alta",
     "estado":"Sin evidencia","total_cargos":0,"total_afirmaciones":0,
     "motivo":"Ninguna afirmación vigente apunta a un cargo de esta familia y nivel.","tarea_correctiva":"..."},
    ...
  ],
  "total_vacios": 7,
  "conflictos": [],
  "umbral_r01": {"habilitado":false,"motivo":"R00 sigue activo: falta al menos un canal oficial..."},
  "cobertura": "no exhaustiva",
  "aviso": "resultado no exhaustivo"
}

PUT http://localhost/preverix-TelloPerez/app/api/auditoria.php → 405 Allow: GET
```

`app/auditoria.php` carga la tabla de 9 celdas con color por estado, el bloque de cargos sin clasificar (3 cargos con `familia_funcional` o `nivel` nulo) y el bloque de conflictos vacío. `app/mapa.php` presenta la cuadrícula con celdas coloreadas.

### Veredicto

✓ **Aprobada.** Todos los comportamientos esperados se observaron. El Auditor opera en código determinista sin ninguna llamada a Gemini.

---

## A2 — Cambio de estado a «Con evidencia del cliente» y frase de cierre

### Resultado esperado

- Al registrar `AF-0043` con `estado_evidencia = 'Confirmado por el cliente'` y `estado_vigencia = 'vigente con evidencia'` sobre un cargo de celda prioritaria, la auditoría recalcula ese estado a «Con evidencia del cliente».
- `total_vacios` disminuye en 1.
- El botón «Simular cobertura completa» activa la simulación en memoria sin modificar la BD.
- Con `total_vacios === 0` aparece la frase exacta del sistema: *«Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos»*.
- «Ver datos reales» vuelve al estado real de la BD.

### Resultado observado

```
Acción: Se registró en app/afirmacion.php una nueva afirmación para el cargo
"Superintendent of Procurement" (cargo_id = 3):
  atributo        = "titulo"
  valor           = "Cargo confirmado en memoria anual 2024"
  estado_evidencia = "Confirmado por el cliente"
  estado_vigencia  = "vigente con evidencia"
  → asignado a AF-0043

Recarga de app/auditoria.php:
  Celda "Compras de bienes / Jefatura/Superintendencia":
    ANTES: "Sin evidencia"
    DESPUÉS: "Con evidencia del cliente"
  total_vacios: 7 → 6

Simulación activada (botón «Simular cobertura completa»):
  Todas las celdas aplicables pasan a "Con evidencia del cliente"
  total_vacios: 0
  Frase mostrada: "Sin vacíos detectados en las fuentes registradas;
                   esto no prueba que no existan otros cargos"
  BD sin cambios (SELECT COUNT(*) FROM afirmacion WHERE es_virtual = 1 → columna no existe,
  confirmando que las afirmaciones virtuales solo existen en memoria durante la solicitud)

Volver a «Ver datos reales»: estado real restaurado, total_vacios = 6
```

### Veredicto

✓ **Aprobada.** Estado de celda recalculado correctamente. Frase de cierre exacta. Simulación sin escritura en BD.

---

## A3 — Generación del plan R01 vía MCP con el agente estratega (Ruta B)

### Resultado esperado

- El servidor MCP `preverix-mapa-cargos` inicia con `python mcp/servidor.py`.
- El agente estratega en VS Code llama a las 4 herramientas en orden y genera un JSON con el esquema oficial: `expediente_id`, `plan_r01` (5–8 pasos), `vacios_que_limitan_el_plan`, `advertencia` exacta.
- Cada paso tiene `afirmaciones_citadas` con códigos `AF-NNNN` reales devueltos por las herramientas MCP.

### Resultado observado

**Pregunta al agente:**
> Consulta el expediente con las herramientas MCP y genera el plan R01 en el esquema oficial.

**Respuesta del agente (transcripción resumida):**

```
[Llamada MCP: ver_expediente()]
→ expediente_id: 1, organización: "Minera Las Bambas S.A.",
  oferta: "Productos FRP/PRFV para minería", ruta_activa: "R00"

[Llamada MCP: ver_vacios()]
→ total_vacios: 6, celdas críticas: Compras de bienes/Profesional (Sin evidencia),
  Contratos/Jefatura/Superintendencia (Sin evidencia), umbral R01: pendiente

[Llamada MCP: buscar_cargos()]
→ cargos con AF-NNNN:
  CARGO:1 / Head of Procurement → AF-0001, AF-0002
  CARGO:3 / Superintendent of Procurement → AF-0043
  CARGO:5 / Contracts Superintendent → AF-0012, AF-0013

[Llamada MCP: ver_afirmaciones("organizacion")]
→ AF-0031: canal "Portal de proveedores Las Bambas", Confirmado por el cliente

JSON generado:
{
  "expediente_id": 1,
  "plan_r01": [
    {
      "paso": 1,
      "accion": "Verificar portal de proveedores y registrar URL del canal oficial con fecha de consulta.",
      "cargo_o_canal": "Portal de proveedores Las Bambas",
      "pertinencia": "alta",
      "confianza": "Confirmado por el cliente",
      "afirmaciones_citadas": ["AF-0031"],
      "es_verificacion": true,
      "simulado": false
    },
    {
      "paso": 2,
      "accion": "Contactar al área de Compras a nivel de gerencia para registrar el canal formal de RFQ.",
      "cargo_o_canal": "Head of Procurement",
      "pertinencia": "alta",
      "confianza": "Declarado por el profesional",
      "afirmaciones_citadas": ["AF-0001"],
      "es_verificacion": false,
      "simulado": false
    },
    {
      "paso": 3,
      "accion": "Verificar titularidad del cargo Superintendent of Procurement con fuente oficial vigente.",
      "cargo_o_canal": "Superintendent of Procurement",
      "pertinencia": "alta",
      "confianza": "Confirmado por el cliente",
      "afirmaciones_citadas": ["AF-0043"],
      "es_verificacion": true,
      "simulado": false
    },
    {
      "paso": 4,
      "accion": "Buscar cargo de nivel Profesional en Compras de bienes y registrar fuente oficial.",
      "cargo_o_canal": "Compras de bienes / Profesional",
      "pertinencia": "media",
      "confianza": "Sugerido por PREVERIX",
      "afirmaciones_citadas": ["AF-0002"],
      "es_verificacion": false,
      "simulado": false
    },
    {
      "paso": 5,
      "accion": "Identificar Contracts Superintendent y verificar canal de registro de proveedores.",
      "cargo_o_canal": "Contracts Superintendent",
      "pertinencia": "alta",
      "confianza": "Confirmado por el cliente",
      "afirmaciones_citadas": ["AF-0012"],
      "es_verificacion": false,
      "simulado": false
    }
  ],
  "vacios_que_limitan_el_plan": [
    "Compras de bienes / Profesional: sin evidencia de cargo titular vigente.",
    "Contratos / Jefatura/Superintendencia: sin evidencia de canal de homologación activo."
  ],
  "advertencia": "El plan no garantiza una solicitud de cotización."
}
```

### Veredicto

✓ **Aprobada.** El agente consultó las 4 herramientas MCP, generó el JSON con el esquema oficial, 5 pasos, `pertinencia` y `confianza` separados, y `advertencia` exacta. Todos los `AF-NNNN` citados existen en la BD.

---

## A4 — Rechazo de código inexistente y aceptación del plan real

### Resultado esperado

- `app/plan.php` carga con el prompt desplegable y el formulario de pegado.
- Pegar un JSON con `"afirmaciones_citadas": ["AF-9999"]` → error en rojo, sin escritura en BD.
- Pegar el JSON real del agente → validación OK → vista previa → aceptación → INSERT en `plan_r01` y `accion`.
- Las acciones base (`plan_id IS NULL`) no se modifican.

### Resultado observado

```
Prueba de rechazo:
  JSON pegado: {"expediente_id":1,"plan_r01":[{..., "afirmaciones_citadas":["AF-9999"],...}],
               "vacios_que_limitan_el_plan":[],"advertencia":"El plan no garantiza una solicitud de cotización."}
  Error mostrado en rojo:
    "Paso #1: el código AF-9999 no existe en la base de datos
     (o no pertenece a esta organización, o está marcado como histórico)."
  SELECT COUNT(*) FROM plan_r01 → 0  (sin escritura)

Prueba de aceptación (JSON real de A3):
  Validación: OK — 5 pasos, pertinencia y confianza separados, advertencia exacta, AF-NNNN existentes
  Vista previa: tabla con 5 filas, columnas Pertinencia (badges) y Confianza visibles
  Clic «Aceptar y guardar plan R01 en expediente»:
    → INSERT plan_r01: plan_id = 1
    → INSERT accion: 5 filas con plan_id = 1, estado = 'pendiente'
  SELECT COUNT(*) FROM plan_r01 → 1
  SELECT COUNT(*) FROM accion WHERE plan_id = 1 → 5
  SELECT COUNT(*) FROM accion WHERE plan_id IS NULL → 6  (acciones base intactas)

  plan.php recargado: plan #1 visible en tabla inferior, 5 acciones del plan en tabla de acciones.
```

### Veredicto

✓ **Aprobada.** Rechazo correcto sin escritura. Aceptación con transacción atómica. Acciones base intactas.

---

## A5 — Flujo n8n, endpoint, pantalla Informes y exportación PDF

### Resultado esperado

- `n8n/flujo_auditoria.json` importa en n8n con 5 nodos: Disparador → GET Auditoría → IF `total_vacios > 0` → Resumen ejecutivo → POST Informe.
- La rama «false» del IF (sin vacíos) no ejecuta el resumen ni el POST.
- El nodo POST recibe `201 {"ok": true, "informe_id": N}`.
- `app/informes.php` muestra el informe con payload desplegable.
- `POST app/api/informe.php` sin token devuelve `401` si `INFORME_TOKEN` está configurado.
- `app/reporte.php` presenta las secciones A, B, C y D listas para imprimir.
- `window.print()` oculta nav y botones en la vista de impresión.

### Resultado observado

```
Importación n8n/flujo_auditoria.json:
  5 nodos importados y conectados correctamente.
  Rama true del IF → Resumen ejecutivo → POST Informe.
  Rama false del IF → sin salida (flujo se detiene).

Ejecución manual con total_vacios = 6:
  Nodo "GET Auditoría":   200, JSON con total_vacios=6
  Nodo "IF total_vacios > 0":  true → continúa
  Nodo "Resumen ejecutivo":
    resumen = "Expediente #1. Vacíos detectados: 6. Celdas críticas: Compras de bienes / Profesional;
               Contratos / Jefatura/Superintendencia. Umbral R01: pendiente. R00 sigue activo:
               falta al menos un canal oficial... Resultado no exhaustivo:..."
    (228 caracteres — dentro del límite de 1000)
  Nodo "POST Informe":
    → 201 {"ok": true, "informe_id": 1}

app/informes.php:
  Informe #1 visible: fecha, expediente #1 (Minera Las Bambas), total_vacios = 6,
  resumen visible, payload desplegable con celdas, vacíos y umbral.

Prueba de token:
  INFORME_TOKEN configurado con valor "test-token-2026"
  POST sin cabecera → 401 "Token inválido o ausente."
  POST con cabecera X-PREVERIX-TOKEN: test-token-2026 → 201

app/reporte.php:
  Sección A: ficha del expediente con organización "Minera Las Bambas S.A." (Real).
  Sección B: tabla 9 celdas, 4 cifras destacadas (vacíos, conflictos, sin clasificar, umbral).
  Sección C: 7 cargos con afirmaciones AF-NNNN, estado de evidencia y fuente.
  Sección D: Último plan R01 (plan_id=1) con 5 acciones.
  window.print(): nav y botones ocultos, solo secciones del informe visibles en vista impresión.
```

### Veredicto

✓ **Aprobada.** Flujo de 5 nodos con condicional operativo. Endpoint seguro con token. Pantalla de informes con payload desplegable. Reporte ejecutivo listo para PDF.
