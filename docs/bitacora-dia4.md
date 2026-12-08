# Bitácora del Día 4

## A. Versiones del prompt del extractor

En `prompts/` existe un solo archivo: [`extractor_v1.md`](../prompts/extractor_v1.md), versión v1. No hay un archivo de versión anterior separado.

El encabezado del archivo registra estos cambios respecto de la primera versión: se precisó que una inferencia debe derivarse directamente del texto y no completar datos ausentes; se añadió el texto fuente de ejemplo para detectar instrucciones; se indicó omitir afirmaciones cuyo idioma original no sea español ni inglés; y se distinguió el cargo actual que ocupa una persona de su título personal. No se encontró una versión v2 en el directorio.

## B. Reglas VR-1 a VR-8

Verificadas contra los nombres de funciones y comentarios del código actual.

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

Transcripción de la sección «Enmiendas del Día 4» de [`design.md`](../.kiro/specs/preverix-pmv/design.md):

1. **Procedencia de fuentes:** `es_simulada` identifica si el registro es ficticio, mientras `tipo_fuente` conserva la categoría de evidencia («oficial del cliente», «declaración del profesional» o «tercero»). Se permite combinar una categoría con `es_simulada = 1` para pruebas; el valor legado «simulada» sigue representando una fuente sin categoría y VR-4 le asigna «Pendiente o en conflicto».
2. **Sujetos tipados:** antes `AFIRMACION.sujeto` era texto sin relación al registro. Ahora se añade `sujeto_tipo` y referencias nullable a organización, cargo o persona, con una regla que permite legado sin referencias o exactamente una referencia tipada. Así se resuelve el sujeto sin depender solo de su etiqueta.
3. **Datos extraídos:** antes no había campos de idioma/traducción por afirmación, inferencia ni vacante. Ahora se añaden `idioma`, `traduccion_es`, `es_inferencia` y `es_vacante` nullable, para conservar el contrato y no romper la semilla anterior.
4. **Identidad lógica y versiones:** antes la unicidad era `(sujeto, atributo, version)`, que impedía guardar varios hechos del mismo atributo. Ahora se usa `(sujeto_tipo, sujeto, atributo, clave_logica, version)`. Una clave UUID identifica un hecho y se conserva al corregirlo; cada experiencia o función independiente tiene su propia clave.
5. **Auditoría del extractor:** antes el diseño mencionaba rechazos/anomalías, pero no almacenaba su detalle. Ahora `EXTRACCION`, `INSTRUCCION_DETECTADA` y `AFIRMACION_DESCARTADA` registran ejecución, instrucciones como datos no confiables y la regla/motivo de cada descarte. Las afirmaciones guardan opcionalmente la extracción que las produjo.
6. **Procedencia de sedes y vínculos:** antes esas filas no apuntaban a fuente. Ahora agregan `fuente_id` nullable; `SEDE` también puede llevar código DEMO e indicador de simulación para preservar el origen sintético sin cambiar filas existentes.
7. **Regla de fuente simulada:** antes la fuente y el sujeto debían tener el mismo indicador de simulación. Ahora una fuente simulada puede producir afirmaciones sobre sujetos simulados; un sujeto simulado también puede sustentarse en fuente real de tercero/declaración y conserva su etiqueta DEMO. La excepción para la organización única del expediente se registra en la enmienda 9.
8. **Pantallas:** antes P2 solo mostraba cargos y personas, P3 no mostraba idioma/traducción por afirmación y P4 corregía por sujeto+atributo. Ahora P2 incluye Organización, P3 muestra esos campos cuando existen y P4 conserva `clave_logica` en cada corrección.
9. **Afirmaciones de organización desde fuente simulada:** antes el trigger rechazaba una afirmación de una fuente simulada sobre la organización real del expediente. Ahora permite esa referencia a la organización única, sin convertirla en simulada ni añadirle código; la afirmación conserva su fuente simulada, que se muestra como «Simulado». La excepción es necesaria porque la organización del expediente no tiene campos DEMO y no debe duplicarse.
10. **Categoría y simulación de fuente:** antes marcar una fuente como simulada sobrescribía su categoría y VR-4 no podía distinguir entre fuente oficial, declaración profesional y tercero. Ahora `es_simulada` y `tipo_fuente` son independientes; las fuentes de prueba conservan su categoría para asignar el estado de evidencia, sin perder el indicador ni el código DEMO-.

## D. Prompts usados con el agente de código

Transcripciones de los mensajes visibles en la conversación de trabajo del 8 de diciembre. Los textos marcados «extracto» reproducen literalmente solo el fragmento indicado.

1. (extracto) «arreglalo solucionaldo y luego dime si solo hago f5 o vuelvo a poner shema y seed o nose, pero arrgela lo q dice»
2. (extracto) «Construye el servidor MCP de solo lectura en mcp/ (solo servidor.py y README.md; no agregues otros archivos dentro de mcp/).»
3. «¿Qué cargos de la familia Contratos no tienen titular?»
4. «Usa ver_afirmaciones para consultar el código DEMO-CARGO-10»
5. (extracto) «Redacta los documentos del día con datos reales, sin inventar ningún resultado.»

## E. Contingencias

No se usó otro modelo de Gemini ni otro proveedor como Groq. En las capturas compartidas se reportaron respuestas HTTP 503 y 429 de Gemini; las extracciones completadas en MySQL registran `gemini-3.6-flash`.

## F. Crítica del prompt del extractor por otra IA

**No se hizo.**
