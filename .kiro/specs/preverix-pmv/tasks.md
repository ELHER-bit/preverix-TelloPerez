# Tareas de implementación

## Resumen de tareas por componente

| Componente | Tareas previstas | Requisitos asociados |
|---|---|---|
| Ficha de expediente | 3 | R-09, R-10 |
| Base de evidencias | 10 | R-01, R-02, R-04, R-05, R-06, R-07, R-11, R-12 |
| Directorio y mapa | 3 | R-13, R-14 |
| Extractor con IA | 4 | R-01, R-03, R-15, R-16 |
| Auditor | 3 | R-08, R-17 |
| Agente estratega | 4 | R-18, R-19, R-20 |

Estado al 2026-12-06. Las casillas reflejan el trabajo completado; los componentes no construidos siguen pendientes.

## Ficha de expediente

- [x] Crear el formulario y el guardado único de la ficha de Minera Las Bambas; implementar R-09 y proteger INV-1.
- [x] Exponer profundidad «Estándar», modo «Desde cero» y formato de entrega PDF/web JSON en la ficha; implementar R-09.
- [ ] Versionar cambios de decisiones sin sobrescribir y conservar profundidad, modo y formato vigentes; implementar R-10 y proteger INV-6.

## Base de evidencias

- [x] Crear las tablas MySQL de organización, sede, cargo, persona, vínculo, fuente y afirmación con claves foráneas; implementar R-01 y proteger INV-1.
- [x] Validar que toda inserción de afirmación tenga `fuente_id`, `fecha_consulta` y texto literal; implementar R-01 y R-15 y proteger INV-1 e INV-7.
- [x] Crear el registro separado de Cargo con `titulo_original`, `idioma` y `traduccion`; permitir Cargo sin titular; implementar R-02 y proteger INV-2 e INV-3.
- [x] Implementar las entidades separadas Persona y Vínculo, sin campo de texto «cargo» ni campos de datos personales privados; implementar R-11 y proteger INV-3 e INV-8.
- [x] Validar identificadores de personas simuladas: prefijo `DEMO-` obligatorio para registros no publicados por la organización; implementar R-07 y proteger INV-8.
- [x] Guardar estado de evidencia y estado de vigencia como valores controlados; implementar R-04, R-05 y R-06 y proteger INV-5.
- [ ] Calcular vigencia pendiente por fecha ausente o 12 meses desde `fecha_dato`; implementar R-06 y proteger INV-4.
- [ ] Implementar la independencia de fuentes mediante dominios y origen base distintos antes de permitir «Corroborado por fuentes independientes»; implementar R-04.
- [x] Crear nuevas versiones de afirmaciones sin sobrescribir su valor; implementar R-12 y proteger INV-6.
- [ ] Cerrar vínculos con `fecha_fin` y estado histórico; implementar R-12 y proteger INV-6.

## Directorio y mapa

- [ ] Mostrar cargo original, idioma, traducción, estados, fechas y fuente en el directorio; implementar R-13 y proteger INV-2, INV-4 y INV-5.
- [ ] Mostrar sugerencias y conflictos separados de hechos confirmados con insignias visibles; implementar R-13 y proteger INV-5.
- [ ] Registrar y mostrar el canal oficial de proveedores sin inventar datos personales; implementar R-14 y proteger INV-8.

## Extractor con IA

- [ ] Conectar PHP con Gemini mediante JSON estructurado y variable de entorno `GEMINI_API_KEY` desde `.env`; implementar R-15.
- [ ] Validar que el texto literal de cada afirmación exista en el texto pegado y rechazar salida incompleta; implementar R-15 y proteger INV-1 e INV-7.
- [ ] Detectar instrucciones incrustadas, guardarlas como datos y registrar una anomalía sin modificar el mandato del sistema; implementar R-03 y proteger INV-7.
- [ ] Implementar máximo tres reintentos y 20 segundos por llamada; publicar resultado parcial y causa técnica al superar el límite; implementar R-16.

## Auditor

- [x] Crear en la base y semilla la matriz de 9 celdas con familia, nivel, aplicabilidad, prioridad y estado de investigación; implementar R-08.
- [ ] Comparar las 9 celdas con las afirmaciones y devolver vacíos exactos con tarea correctiva y aviso no exhaustivo; implementar R-08.
- [ ] Evaluar el umbral R00→R01: canal oficial activo o cargo Alta confirmado/corroborado con vigencia activa; implementar R-17.

## Agente estratega

- [ ] Exponer por el servidor MCP únicamente herramientas de consulta SELECT sin escritura ni datos personales; implementar R-18 y proteger INV-8.
- [ ] Generar plan R01 con pertinencia y confianza por separado en escala Alta/Media/Baja; implementar R-18 y proteger INV-5.
- [ ] Mantener validación del usuario, afirmación oficial y conflicto en registros separados sin sobrescritura; implementar R-19 y proteger INV-6.
- [ ] Exportar reporte R01 o vista web/JSON con paso, cargo/canal, pertinencia, confianza y fuente; implementar R-20.
