# ADR-001: Cumplimiento de INV-1

- **Estado:** Aprobado
- **Fecha:** 2026-12-05
- **Requisitos relacionados:** R-01, R-15
- **Invariante protegido:** INV-1

## Contexto

PREVERIX debe impedir que una afirmación sea guardada o presentada como hecho cuando no existe una fuente registrada. El guardado puede ocurrir desde PHP, desde el Extractor, desde una corrección o desde n8n. Una sola validación en la interfaz podría omitir una segunda vía de inserción.

## Decisión

Se aplicará INV-1 en las dos fronteras relevantes:

1. En la aplicación PHP, el endpoint de guardado rechazará afirmaciones sin `fuente_id`, sin fecha de consulta o sin texto literal verificable.
2. En MySQL, `fuente_id` será una clave foránea obligatoria sobre `afirmacion`; se registrará un rechazo si una fuente no existe o no cumple las restricciones.

Ambos controles son obligatorios. El evento de rechazo se guardará en auditoría sin alterar el directorio ni crear una afirmación.

```mermaid
flowchart LR
    input["Afirmación"]
    app["PHP<br/>Validación"]
    db["MySQL<br/>FK"]
    save["Registrada"]
    reject["Rechazo"]

    input --> app
    app -->|Válida| db
    app -->|Inválida| reject
    db -->|FK confirmada| save
    db -->|Sin fuente| reject
```

| Nodo | Responsabilidad |
|---|---|
| Afirmación | Entrada propuesta que debe tener fuente. |
| PHP | Valida campos y registra el rechazo. |
| MySQL | Exige una clave foránea a una fuente existente. |
| Registrada | Resultado válido guardado. |
| Rechazo | Evento registrado sin modificar el directorio. |

## Alternativas descartadas

| Alternativa | Razón del descarte |
|---|---|
| Validar solamente en PHP | Un guardado directo o una automatización podría omitir la validación de interfaz. |
| Validar solamente en MySQL | Una fila no se aceptaría, pero no habría el mismo contexto de rechazo para cada componente y no se validaría el texto literal. |
| Permitir afirmaciones sin fuente marcadas como borrador | Contradice INV-1 y permite que datos no respaldados lleguen al directorio o a un reporte. |

## Consecuencias

**Positivas**

- La fuente obligatoria se conserva en todas las vías de escritura.
- Los rechazos quedan observables y reproducibles.
- La base mantiene integridad referencial aunque falle una capa de aplicación.

**Negativas**

- Se duplican reglas y pruebas entre PHP y MySQL.
- Una fuente incompleta puede retrasar el registro hasta que se complete `fecha_consulta`.
- Algunas inferencias útiles no podrán guardarse como hechos y deberán presentarse como «Sugerido por PREVERIX» o rechazarse.
