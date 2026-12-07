# Validación

## A. Del D0 a la especificación

| Requisito D0 | Resumen original | Requisito PREVERIX | Corrección aplicada |
|---|---|---|---|
| REQ-01 | Una afirmación sin fuente registrada debe rechazarse | R-01 | Se añadió validación por `fuente_id`, fecha de consulta y texto literal; se conserva la prueba de no cambio del directorio. |
| REQ-02 | Guardar cargo separado y preservar el título literal | R-02 | Se separaron idioma y traducción, se permitió cargo sin titular y se distinguió persona y vínculo. |
| REQ-03 | No obedecer instrucciones incrustadas en fuentes | R-03 | Se convirtió el contenido malicioso en dato observable y se añadió el registro de anomalía. |
| REQ-04 | Impedir corroboración falsa por republicaciones | R-04 | Se formalizó el criterio de dominios/autores distintos y republicación como bloque de «Corroborado». |
| REQ-05 | Diferenciar inferencias de hechos | R-05 | Se hizo obligatorio el estado «Sugerido por PREVERIX» y su exclusión del bloque confirmado. |
| REQ-06 | Registrar fecha del dato y fecha de consulta | R-06 | Se fijó la vigencia pendiente por dato ausente o antigüedad superior a 12 meses. |
| REQ-07 | Aplicar minimización y prefijo DEMO- | R-07 | Se añadió rechazo explícito de LinkedIn, correo personal, teléfono personal y campo «cargo» en Persona. |
| REQ-08 | Comparar 9 celdas y listar vacíos sin exhaustividad | R-08 | Se aclaró que el resultado sea exacto sobre las celdas disponibles e incluya el aviso no exhaustivo. |

## B. Trazabilidad de invariantes

| Invariante | Requisito que lo cubre | Elemento de design.md que lo hace cumplir |
|---|---|---|
| INV-1 | R-01 criterios 1 y 2; R-15 criterio 2 | Tabla «Diccionario de datos»: `Afirmación.fuente_id` y `Fuente`; contrato «Extractor» |
| INV-2 | R-02 criterios 1 y 2 | Entidad `CARGO`; tabla «Diccionario de datos»: `titulo_original`, `idioma` y `traduccion` |
| INV-3 | R-02 criterio 2; R-11 criterio 2 | Entidades `CARGO`, `PERSONA` y `VINCULO`; campo nullable `Vinculo.cargo_id` |
| INV-4 | R-06 criterios 1 y 2 | Entidad `FUENTE`; campos `fecha_consulta` y `fecha_dato` |
| INV-5 | R-05 criterios 1 y 2; R-13 criterio 2 | Tabla «Estados de evidencia y vigencia» y campos `estado_evidencia`, `estado_vigencia` |
| INV-6 | R-12 criterios 1 y 2; R-10 criterio 1 | Campos `version` y `es_historico`; diagrama «Ciclo de vida de una Afirmación» |
| INV-7 | R-03 criterios 1 y 2 | Campo `Afirmacion.texto_literal`; contrato «Extractor» y ejemplo con instrucción incrustada |
| INV-8 | R-07 criterios 1 y 2 | Entidad `PERSONA`; restricción del prefijo DEMO- y herramientas MCP de solo lectura |
## C. Correcciones al generador

Se encontraron y aplicaron seis correcciones reales en los archivos generados.

1. **Ortografía en exclusiones:** el término «incompatibile» se corrigió a «incompatible» en la tabla de exclusiones de [product.md](../.kiro/steering/product.md).
2. **Conteo de tareas por componente:** el resumen inicial se actualizó de 2 tareas para Ficha de expediente a 3 y de 8 tareas para Base de evidencias a 9, coincidiendo con las casillas reales en [tasks.md](../.kiro/specs/preverix-pmv/tasks.md).
3. **Proveniencia de personas reales:** se agregó `fuente_id` nullable a Persona y se hizo obligatoria su fuente cuando `es_simulada = 0`, además de mantener DEMO- para las simuladas, en [design.md](../.kiro/specs/preverix-pmv/design.md).
4. **Autoridad de compra separada:** se añadió explícitamente en R-11 que la autoridad de compra se guarda como afirmación independiente con fuente y estado, nunca como deducción de jerarquía, en [requirements.md](../.kiro/specs/preverix-pmv/requirements.md).
5. **Versión explícita en el modelo:** el generador describía una relación de versión entre afirmaciones sin almacenar el vínculo entre la fila anterior y la nueva; se agregó `afirmacion_padre_id` como clave foránea nullable en el ER y el diccionario de datos de [design.md](../.kiro/specs/preverix-pmv/design.md).
6. **Redacción fuera del alcance:** se eliminaron nombres específicos de redes sociales, correos personales y teléfonos personales de requisitos y tareas, conservando la prohibición mediante la regla general de minimización, en [requirements.md](../.kiro/specs/preverix-pmv/requirements.md) y [tasks.md](../.kiro/specs/preverix-pmv/tasks.md).

## D. Registro de uso de IA

Herramienta: Agente de Visual Studio Code y Claude.

| N.° | Uso | Prompt |
|---|---|---|
| 1 | Definir el rol y los límites del trabajo | «Eres un ingeniero de software que redacta la especificación completa de un producto. Trabajas dentro de la carpeta abierta (raíz del repositorio preverix-TelloPerez). Redacta todo en español. Entregas únicamente la especificación: no escribes código de la aplicación ni ejecutas tareas.» |
| 2 | Controlar el alcance y el stack | «No propongas ni uses tecnologías distintas a las de la sección 4. No agregues requisitos, pantallas ni tareas sobre lo que está fuera del alcance.» |
| 3 | Generar requirements.md | «Mínimo 12 requisitos, al menos 2 por cada uno de los 6 componentes del PMV. Cada requisito: identificador estable, historia de usuario y criterios de aceptación en notación EARS en español: Cuando [condición], el sistema debe [respuesta].» |
| 4 | Generar design.md | «Diagrama C4 nivel 2 (contenedores): aplicación web PHP, base de datos MySQL, servicio de IA (API de Gemini), servidor MCP (Python, solo lectura) y flujo de n8n, con sus relaciones y tecnologías.» |
| 5 | Generar los ADR | «Dos registros, cada uno con cuatro secciones: Contexto, Decisión, Alternativas descartadas (con por qué) y Consecuencias (positivas y negativas).» |
| 6 | Revisar críticamente el primer borrador | «Solo registra correcciones que realmente encontraste y aplicaste en los archivos; no inventes ninguna.» |

## E. Bitácora de implementación de P1

- **Ficha de expediente (R-09):** implementada en `app/expediente.php`, con creación, edición, validación en navegador y servidor, y guardado mediante PDO.
- **R-10 parcial en P1:** profundidad, modo y formato se pueden definir al crear un expediente y son de solo lectura al editarlo. Su cambio con historial queda pendiente porque el esquema actual no almacena versiones de decisiones. La aplicación conserva esos tres valores durante las ediciones; no se modificaron `database/schema.sql` ni `database/seed.sql`.