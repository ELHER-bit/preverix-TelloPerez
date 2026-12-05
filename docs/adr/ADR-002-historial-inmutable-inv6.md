# ADR-002: Historial inmutable INV-6

- **Estado:** Aprobado
- **Fecha:** 2026-12-05
- **Requisitos relacionados:** R-10, R-12, R-19
- **Invariante protegido:** INV-6

## Contexto

PREVERIX necesita corregir afirmaciones y cambios de vínculos sin destruir la evidencia previa. Sobrescribir una afirmación impediría auditar quién dijo qué y cuándo. La decisión también debe conservar el historial de cambios de personas simuladas en cargos.

## Decisión

Se implementará un historial por versiones y filas nuevas:

1. Una corrección de afirmación conservará la fila anterior con `es_historico = 1`, estado «histórico» y su fuente original.
2. Se insertará una nueva fila con `version = versión anterior + 1`, la nueva fuente o la fuente conservada y el estado vigente correspondiente.
3. Un cambio de persona en un Vínculo cerrará el vínculo anterior agregando `fecha_fin` y estado histórico, y creará una nueva fila para el vínculo vigente.

No se eliminarán filas históricas ni se actualizarán sus campos principales para simular una corrección.

```mermaid
flowchart LR
    original["Versión 1<br/>vigente"]
    correct["Versión 2<br/>nueva"]
    history["Versión 1<br/>histórico"]

    original -->|Corregir| history
    original -->|Copiar dato| correct
    correct -->|Corregir| history2["Versión 2<br/>histórico"]
```

| Nodo | Estado |
|---|---|
| Versión 1 | Registro vigente antes de la corrección. |
| Versión 2 | Nueva fila creada para el dato corregido. |
| Histórico | Fila anterior conservada sin sobrescritura. |

## Alternativas descartadas

| Alternativa | Razón del descarte |
|---|---|
| Sobrescribir la fila existente | Pierde el valor anterior y rompe la trazabilidad de la corrección. |
| Borrar y reinsertar con un mismo identificador | Haría imposible distinguir versiones y podría romper referencias existentes. |
| Historial separado solo en archivos de log | No permitiría consultas relacionales consistentes ni conservaría claves y estados entre entidades. |

## Consecuencias

**Positivas**

- Toda corrección conserva fuente, fechas y estado anterior.
- El directorio puede mostrar el estado vigente y consultar el historial.
- Los cambios de vínculos pueden auditarse por fecha sin eliminar evidencia.

**Negativas**

- Las tablas crecen con cada corrección y exigen consultas filtradas por `es_historico`.
- Los índices y las vistas de vigencia deben actualizarse con disciplina.
- Una misma entidad puede tener varias filas visibles en reportes si no se filtra explícitamente la versión vigente.
