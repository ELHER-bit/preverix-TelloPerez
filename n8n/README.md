# n8n — Flujo PREVERIX Día 5

## Propósito

El flujo `flujo_dia5.json` consulta la auditoría determinista de PREVERIX,
construye un resumen ejecutivo en español y lo persiste en `informe_n8n`
vía `POST /app/api/informe.php`.

## Requisitos previos

| Requisito | Detalle |
|---|---|
| n8n local | `npm install -g n8n` o `npx n8n` |
| XAMPP corriendo | Apache y MySQL activos; base `preverix` migrada hasta `migrate_dia6.sql` |
| URL base | `http://localhost/preverix-TelloPerez/` apunta a la carpeta del proyecto |

## Importar el flujo

1. Abre n8n en tu navegador (por defecto `http://localhost:5678`).
2. En el menú lateral selecciona **Workflows → Import from file**.
3. Selecciona `n8n/flujo_dia5.json`.
4. n8n creará el flujo con los 4 nodos ya conectados.

## Configurar el token (opcional)

Si en `.env` definiste `INFORME_TOKEN=mi_secreto`:

1. En n8n ve a **Settings → Variables** y crea la variable
   `PREVERIX_TOKEN` con el mismo valor.
2. El nodo **POST Informe** la inyecta automáticamente en la cabecera
   `X-PREVERIX-TOKEN`.

Si `INFORME_TOKEN` está vacío en `.env`, deja la variable vacía o bórrala;
el endpoint acepta peticiones sin token.

## Ejecutar manualmente

1. Abre el flujo importado.
2. Haz clic en **Execute Workflow** (o en el nodo **Inicio manual → Execute step**).
3. Verifica que el nodo **POST Informe** devuelva `{"ok": true, "informe_id": N}`.

## Verificar el resultado

Abre `http://localhost/preverix-TelloPerez/app/informes.php` en el
navegador. El informe recién guardado aparecerá en la primera fila,
con el resumen y el payload desplegable en JSON.

## Descripción de los nodos

| Nodo | Tipo | Función |
|---|---|---|
| **Inicio manual** | Manual Trigger | Dispara el flujo con un clic; sustituir por Schedule Trigger para ejecución periódica. |
| **GET Auditoría** | HTTP Request (GET) | Llama a `api/auditoria.php?expediente_id=1` y recibe el JSON del auditor. |
| **Preparar resumen** | Code (JavaScript) | Calcula `total_vacios`, lista celdas críticas, genera el `resumen` (≤ 1000 caracteres) y el `payload` completo. |
| **POST Informe** | HTTP Request (POST) | Envía el JSON a `api/informe.php` con `Content-Type: application/json` y `X-PREVERIX-TOKEN`. |

## Programar ejecución automática (opcional)

1. Reemplaza el nodo **Inicio manual** por un nodo **Schedule Trigger**.
2. Configura el intervalo deseado (p. ej. cada día a las 07:00).
3. Guarda y activa el flujo.

## Probar sin n8n (curl)

```bash
# 1. Consultar auditoría
curl "http://localhost/preverix-TelloPerez/app/api/auditoria.php?expediente_id=1"

# 2. Enviar informe directamente
curl -X POST \
  -H "Content-Type: application/json; charset=utf-8" \
  -H "X-PREVERIX-TOKEN: mi_secreto" \
  -d '{"expediente_id":1,"total_vacios":3,"resumen":"Prueba manual.","payload":{"origen":"curl"}}' \
  "http://localhost/preverix-TelloPerez/app/api/informe.php"
```
