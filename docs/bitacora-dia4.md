# Bitácora del Día 4

## A. Versiones del prompt del extractor

Revisé `prompts/` y encontré un solo archivo: [`extractor_v1.md`](../prompts/extractor_v1.md), versión v1. No guardé una versión anterior como archivo separado.

En el encabezado del archivo registré los cambios de esta versión: precisé que una inferencia debe derivarse directamente del texto y no completar datos ausentes; añadí el texto fuente de ejemplo para detectar instrucciones; indiqué que se omitan afirmaciones cuyo idioma original no sea español ni inglés; y distinguí el cargo actual de una persona de su título personal. No encontré una versión v2 en el directorio.

## B. Reglas VR-1 a VR-8

Verifiqué esta tabla contra los nombres de funciones y los comentarios del código actual.

| Regla | Archivo | Función |
|---|---|---|
| VR-1 | [`app/verificador/reglas.php`](../app/verificador/reglas.php) | `verificador_vr1_validar_respuesta` |
| Reintento único de VR-1 | [`app/includes/extraction_flow.php`](../app/includes/extraction_flow.php) | `extraer_respuesta_verificada` |
| VR-2 | [`app/verificador/reglas.php`](../app/verificador/reglas.php) | `verificador_vr2_motivo` |
| VR-3 | [`app/verificador/reglas.php`](../app/verificador/reglas.php) | `verificador_vr3_estado_evidencia` |
| VR-4 | [`app/verificador/reglas.php`](../app/verificador/reglas.php) | `verificador_vr4_estados` |
| VR-5 | [`app/verificador/reglas.php`](../app/verificador/reglas.php) | `verificador_vr5_motivo` |
| VR-6 | [`app/verificador/reglas.php`](../app/verificador/reglas.php) | `verificador_vr6_motivo` |
| VR-7 | [`app/verificador/reglas.php`](../app/verificador/reglas.php) | `verificador_vr7_es_repetida` |
| VR-8 | [`app/verificador/procesar.php`](../app/verificador/procesar.php) | `verificador_vr8_registrar_descarte` |

## C. Enmiendas a `design.md`

Tomé las diez enmiendas de la sección «Enmiendas del Día 4» de [`design.md`](../.kiro/specs/preverix-pmv/design.md) y las registré en primera persona:

1. **Procedencia de fuentes:** separé `es_simulada`, que identifica un registro ficticio, de `tipo_fuente`, que conserva la categoría de evidencia («oficial del cliente», «declaración del profesional» o «tercero»). Permití combinar una categoría con `es_simulada = 1` en pruebas. Conservé «simulada» como valor legado sin categoría; VR-4 le asigna «Pendiente o en conflicto».
2. **Sujetos tipados:** reemplacé la identificación basada solo en el texto `AFIRMACION.sujeto` al añadir `sujeto_tipo` y referencias nullable a organización, cargo o persona. Mantuve la posibilidad de legado sin referencias o con exactamente una referencia tipada.
3. **Datos extraídos:** añadí `idioma`, `traduccion_es`, `es_inferencia` y `es_vacante` nullable para conservar los datos extraídos sin romper la semilla anterior.
4. **Identidad lógica y versiones:** reemplacé la unicidad `(sujeto, atributo, version)`, que impedía varios hechos del mismo atributo, por `(sujeto_tipo, sujeto, atributo, clave_logica, version)`. Uso una clave UUID por hecho y la conservo al corregirlo; cada experiencia o función independiente mantiene su clave.
5. **Auditoría del extractor:** añadí `EXTRACCION`, `INSTRUCCION_DETECTADA` y `AFIRMACION_DESCARTADA` para registrar las ejecuciones, las instrucciones como datos no confiables y la regla y el motivo de cada descarte. Las afirmaciones pueden guardar la extracción que las produjo.
6. **Procedencia de sedes y vínculos:** añadí `fuente_id` nullable a esas filas. También permití que `SEDE` tenga un código DEMO y un indicador de simulación para conservar el origen sintético sin cambiar filas existentes.
7. **Regla de fuente simulada:** permití que una fuente simulada respalde afirmaciones sobre sujetos simulados y que un sujeto simulado tenga una fuente real de tercero o declaración, conservando su etiqueta DEMO. Documenté aparte la excepción de la organización única del expediente.
8. **Pantallas:** actualicé P2 para incluir Organización, P3 para mostrar idioma y traducción cuando existan, y P4 para conservar `clave_logica` en cada corrección.
9. **Afirmaciones de organización desde fuente simulada:** modifiqué el trigger para permitir que una fuente simulada se refiera a la organización única real, sin convertirla en simulada ni asignarle un código. La afirmación conserva la fuente simulada y su etiqueta visible.
10. **Categoría y simulación de fuente:** corregí el registro para que marcar una fuente como simulada no sobrescriba su categoría. Ahora `es_simulada` y `tipo_fuente` son independientes; así puedo asignar el estado según la categoría y conservar el código DEMO-.

## D. Prompts usados con el agente de código

Registro de los mensajes visibles en mi conversación de trabajo del 8 de diciembre. Los textos marcados «extracto» reproducen literalmente solo el fragmento indicado.

1. (extracto) «arreglalo solucionaldo y luego dime si solo hago f5 o vuelvo a poner shema y seed o nose, pero arrgela lo q dice»
2. (extracto) «Construye el servidor MCP de solo lectura en mcp/ (solo servidor.py y README.md; no agregues otros archivos dentro de mcp/).»
3. «¿Qué cargos de la familia Contratos no tienen titular?»
4. «Usa ver_afirmaciones para consultar el código DEMO-CARGO-10»
5. (extracto) «Redacta los documentos del día con datos reales, sin inventar ningún resultado.»

## E. Contingencias

Configuré `GEMINI_MODEL=gemini-3.6-flash` en `.env`; confirmé ese mismo modelo en los registros de extracción de MySQL. Durante las pruebas, corregí el formulario y el registro en base de datos para conservar el `tipo_fuente` elegido aunque `es_simulada = 1`. Al preparar el usuario MCP, reparé las tablas internas de permisos de MariaDB con `REPAIR TABLE mysql.db` antes de crear `preverix_mcp`. No cambié a otro modelo ni a otro proveedor; también recibí errores HTTP 503 y 429 de Gemini durante las pruebas.

## F. Crítica del prompt del extractor por otra IA

**No se hizo.**
