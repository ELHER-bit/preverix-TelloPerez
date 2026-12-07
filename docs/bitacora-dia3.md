## A. Prompts

Herramienta usada: Agente de Visual Studio Code. Modelo: no identificado en el registro disponible.

1. Prompt literal (extracto): «Lee .kiro/specs/preverix-pmv/design.md y .kiro/steering/reglas-preverix.md. Genera database/schema.sql para MySQL sobre XAMPP con las nueve entidades del diseño.»
2. Prompt literal (extracto): «Confirmo. Escribe database/schema.sql con todo lo que listaste.»
3. Prompt literal (extracto): «Genera database/seed.sql con los datos semilla mínimos del reto y la regla de datos simulados.»
4. Prompt literal (extracto): «Construye la aplicación PHP en la carpeta app/ con estas reglas técnicas» … «Hoy no hay IA dentro del producto: no integres Gemini, MCP ni n8n.» … «Esta vez implementa solo P1.»
5. Prompt literal (extracto): «Implementa P2 en app/directorio.php.»
6. Prompt literal (extracto): «Implementa P3 en app/detalle.php.»
7. Prompt literal (extracto): «Implementa P4 en app/afirmacion.php.»
8. Prompt literal (extracto): «Revisión. Intenta romper cada invariante, uno por uno, y cuéntame el resultado» … «No inventes resultados.»
9. Prompt literal (extracto): «Cierra el repositorio. Haz lo siguiente sin pedirme confirmación» … «Actualiza README.md.»

## B. Tres explicaciones

**1. Restricción de registros simulados — [database/schema.sql](../database/schema.sql#L224-L233), líneas 224–233.**

```sql
CREATE TRIGGER cargo_demo_before_insert
BEFORE INSERT ON cargo
FOR EACH ROW
BEGIN
    IF NEW.es_simulada NOT IN (0, 1)
       OR (NEW.es_simulada = 1 AND (NEW.codigo IS NULL OR BINARY LEFT(NEW.codigo, 5) <> BINARY 'DEMO-'))
       OR (NEW.es_simulada = 0 AND NEW.codigo IS NOT NULL) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'El código de CARGO debe coincidir con es_simulada.';
    END IF;
END$$
```

Yo acepto el indicador solo con los valores 0 o 1.  
Si marco el cargo como simulado, exijo un código que empiece por `DEMO-`.  
Si lo marco como real, exijo que `codigo` sea `NULL`.  
Con eso evito mezclar registros reales y simulados y hago cumplir INV-8.

**2. Etiqueta del directorio — [app/directorio.php](../app/directorio.php#L335-L337), líneas 335–337.**

```php
<?php if ($cargo['es_simulada'] === 1): ?>
    <span class="simulation-badge">Simulado</span>
<?php endif; ?>
```

Yo decido si muestro «Simulado» leyendo el indicador guardado.  
No adivino si un cargo es ficticio mirando su código.  
Así puedo distinguir los cargos simulados de los reales en el directorio.  
Con esta etiqueta hago visible la regla de datos simulados e INV-8.

**3. Corrección con PDO preparado — [app/afirmacion.php](../app/afirmacion.php#L298-L305), líneas 298–305.**

```php
$historyStatement = $pdo->prepare(
    'UPDATE afirmacion
     SET estado_vigencia = :historical_status, es_historico = 1
     WHERE afirmacion_id = :afirmacion_id AND es_historico = 0'
);
$historyStatement->execute([
    'historical_status' => 'histórico',
    'afirmacion_id' => $correctionId,
]);
```

Cuando corrijo una afirmación, yo preparo esta consulta con PDO y envío los datos por parámetros.  
La corrección ocurre dentro de una transacción que empieza en la línea 261.  
Yo solo marco la versión anterior como histórica; no cambio su valor.  
Luego guardo una versión nueva, así cumplo INV-6 sin sobrescribir la afirmación.

## C. Tareas

Estado de [tasks.md](../.kiro/specs/preverix-pmv/tasks.md) al 2026-12-06.

**Hechas hoy**

- Ficha: formulario y guardado de la ficha; muestra profundidad, modo y formato.
- Base de evidencias: entidades y relaciones, fuente y fecha de consulta obligatorias, campos separados de cargo, persona y vínculo, prefijos simulados y estados cerrados.
- Afirmaciones: corrección por nuevas versiones sin modificar el valor existente.
- Matriz: tabla y semilla de las nueve celdas.
- Aplicación: se completaron P1 (expediente), P2 (directorio), P3 (detalle) y P4 (afirmaciones).

**Pendientes**

- Ficha: versionar los cambios de las decisiones de entrega.
- Base de evidencias: cálculo automático de vigencia por fecha, validación de independencia entre fuentes y cierre histórico de vínculos.
- Directorio: completar la vista con fechas y fuentes por registro, separar visualmente conflictos de hechos y registrar/mostrar el canal oficial de proveedores.
- Extractor con IA: las cuatro tareas continúan pendientes.
- Auditor: comparación automática de celdas, vacíos y umbral R00→R01 pendientes; solo se creó y semilló la matriz.
- Agente estratega: las cuatro tareas continúan pendientes.

**Descartadas**

- Ninguna. Las funciones de IA, auditoría y agente estratega no se descartan: quedan pendientes porque esos componentes no se construyeron hoy.

## D. Enmiendas al diseño

- **Códigos de CARGO y FUENTE:** antes, `codigo` era `NOT NULL UNIQUE` y la interfaz infería «Simulado» por el prefijo. Ahora es nullable y cada entidad tiene `es_simulada BOOLEAN NOT NULL`: el valor 1 exige código `DEMO-`; el valor 0 exige `codigo = NULL`. Lo cambié para distinguir los registros reales sin asignarles un código artificial y para que la regla sea comprobable por la base.
- **ER y diccionario:** antes no había `es_simulada` en CARGO ni FUENTE. Ahora los dos campos aparecen en el ER y el diccionario con sus restricciones. Se actualizó también la nota de enmienda que antes describía un código obligatorio.
- **Identidad de afirmaciones de cargos reales:** antes `sujeto` se describía solo como texto y los cargos se localizaban por código. Ahora el diseño especifica `CARGO:<cargo_id>` cuando el cargo es real y su código es nulo; los cargos simulados conservan su código `DEMO-`. Lo añadí para que P3/P4 puedan localizar afirmaciones sin inventar un código real.
- **Datos de expediente:** la nota de `pais` y `sector` se separó de la enmienda de códigos; esos campos ya estaban en el diseño y no se añadieron en este cambio.

## E. Fuentes oficiales

Las tres fuentes se consultaron el **2026-12-06**. Las afirmaciones de la semilla las clasifican como reales y dejan `fecha_dato` nula.

- **F1:** https://www.mmg.com/operations/las-bambas/ — propiedad de Minera Las Bambas: consorcio liderado por MMG Limited (62,5 %), Guoxin International Investment Co. Ltd (22,5 %) y CITIC Metal Co. Ltd (15 %); MMG es el operador. Fuente en [seed.sql](../database/seed.sql#L31-L33), línea 31; afirmación en [seed.sql](../database/seed.sql#L151), línea 151.
- **F2:** https://www.lasbambas.com/userfiles/cms/pagina/documento/anexo1-procedimiento-empresarios-proveedores-locales.pdf — intervención de las gerencias DS, RRCC y PI en la contratación local, y envío de solicitudes a la Gerencia de DS. Fuente en [seed.sql](../database/seed.sql#L31-L33), línea 32; afirmación en [seed.sql](../database/seed.sql#L152), línea 152.
- **F3:** https://www.mmg.com/who-we-are/supply-chain/ — criterios de evaluación de proveedores de MMG y exigencia de acatar su Código de Conducta del Proveedor. Fuente en [seed.sql](../database/seed.sql#L31-L33), línea 33; afirmación en [seed.sql](../database/seed.sql#L153), línea 153.
