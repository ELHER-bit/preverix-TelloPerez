# PREVERIX — Motor de inteligencia comercial B2B

**Especificación, diseño e implementación del PMV** · Reto PREVERIX · Día 5

| Dato | Información |
|---|---|
| **Universidad** | Universidad Nacional de Cañete |
| **Escuela** | Escuela Profesional de Ingeniería de Sistemas |
| **Asignatura** | Inteligencia Artificial · VI ciclo · 2026-II |
| **Docente** | Dra. Amanda Durán Carhuamaca |
| **Estudiante** | Tello Perez Elher Andres |

PREVERIX ayuda a un proveedor a ubicar con evidencia verificable los cargos y canales oficiales de una empresa cliente para llegar a su primera solicitud de cotización (RFQ). Desarrollo el caso para Minera Las Bambas y una oferta de productos FRP/PRFV.

El sistema integra la ficha del expediente, la base de evidencias con trazabilidad e historial inmutable, el directorio y mapa de cargos, la extracción con IA (Gemini), el auditor determinista, el agente estratega por MCP (Ruta B), el plan R01 con validación humana, el reporte ejecutivo y la integración con n8n.

---

## Documentación del repositorio

| Archivo | Contenido |
|---|---|
| [.kiro/steering/product.md](.kiro/steering/product.md) | Producto, usuarios, componentes y exclusiones del PMV. |
| [.kiro/steering/tech.md](.kiro/steering/tech.md) | Stack obligatorio y tecnologías no permitidas. |
| [.kiro/steering/structure.md](.kiro/steering/structure.md) | Árbol de carpetas y convenciones de nombres. |
| [.kiro/steering/reglas-preverix.md](.kiro/steering/reglas-preverix.md) | Seis reglas no negociables, estados de evidencia e invariantes. |
| [.kiro/specs/preverix-pmv/requirements.md](.kiro/specs/preverix-pmv/requirements.md) | Requisitos funcionales con criterios EARS. |
| [.kiro/specs/preverix-pmv/design.md](.kiro/specs/preverix-pmv/design.md) | Arquitectura C4, modelo de datos, contratos de componentes y pantallas. |
| [.kiro/specs/preverix-pmv/tasks.md](.kiro/specs/preverix-pmv/tasks.md) | Tareas de implementación por componente. |
| [docs/validacion.md](docs/validacion.md) | Registro de trazabilidad y revisiones. |
| [docs/bitacora-dia3.md](docs/bitacora-dia3.md) | Prompts, tareas, enmiendas y fuentes del Día 3. |
| [docs/bitacora-dia4.md](docs/bitacora-dia4.md) | Prompts, reglas, enmiendas y contingencias del Día 4. |
| [docs/bitacora-dia5.md](docs/bitacora-dia5.md) | Enmiendas, arquitectura del auditor, MCP/Ruta B y resultados A1–A5 del Día 5. |
| [docs/pruebas-dia4.md](docs/pruebas-dia4.md) | Resultados y veredictos E1–E5 del Día 4. |
| [docs/adr/ADR-001-cumplimiento-inv1.md](docs/adr/ADR-001-cumplimiento-inv1.md) | Decisión sobre cumplimiento de INV-1. |
| [docs/adr/ADR-002-historial-inmutable-inv6.md](docs/adr/ADR-002-historial-inmutable-inv6.md) | Decisión para conservar el historial sin sobrescribir (INV-6). |
| [database/schema.sql](database/schema.sql) | Esquema completo con restricciones, claves foráneas, triggers y todas las tablas incluidas `plan_r01` e `informe_n8n`. |
| [database/seed.sql](database/seed.sql) | Datos iniciales: 1 organización real, 10 cargos y 8 personas simulados, 25 afirmaciones, 9 celdas y 6 acciones. |
| [database/migrate_dia5.sql](database/migrate_dia5.sql) | Migración del Día 5: tablas `plan_r01`, `informe_n8n` y columna `accion.plan_id`. |
| [database/migrate_dia6.sql](database/migrate_dia6.sql) | Migración del Día 6: columnas `total_vacios` y `payload` en `informe_n8n`. |
| [prompts/extractor_v1.md](prompts/extractor_v1.md) | Prompt del extractor de afirmaciones. |
| [prompts/estratega_v1.md](prompts/estratega_v1.md) | Prompt del agente estratega R01 (Ruta B, versión 1). |
| [mcp/servidor.py](mcp/servidor.py) | Servidor MCP FastMCP de solo lectura con 4 herramientas. |
| [mcp/README.md](mcp/README.md) | Instalación del servidor MCP, usuario MySQL y configuración en VS Code. |
| [n8n/flujo_dia5.json](n8n/flujo_dia5.json) | Flujo n8n importable: 4 nodos (Manual Trigger → GET Auditoría → Preparar resumen → POST Informe). |
| [n8n/README.md](n8n/README.md) | Importación del flujo, configuración del token y prueba con curl. |
| [.vscode/mcp.json](.vscode/mcp.json) | Configuración del servidor MCP en VS Code sin contraseñas. |
| [.env.example](.env.example) | Plantilla de variables de entorno sin claves reales. |

---

## Instalación

### Requisitos

- XAMPP con Apache, MySQL y PHP 8.1 o superior.
- Python 3.10 o superior con `pip` (para el servidor MCP).
- Un navegador web moderno.
- n8n instalado localmente para ejecutar el flujo de auditoría automática (opcional).
- No se necesita Composer ni Node.js para la aplicación PHP.

### Instalación paso a paso

1. Copia la carpeta del proyecto dentro de `<carpeta de XAMPP>\htdocs` conservando el nombre `preverix-TelloPerez`.
2. Inicia Apache y MySQL desde el panel de XAMPP.
3. Importa los archivos SQL en este orden:
   ```bat
   cd /d "<carpeta de XAMPP>\htdocs\preverix-TelloPerez"
   "<carpeta de XAMPP>\mysql\bin\mysql.exe" --default-character-set=utf8mb4 -u root < database\schema.sql
   "<carpeta de XAMPP>\mysql\bin\mysql.exe" --default-character-set=utf8mb4 -u root < database\seed.sql
   ```
   Si configuraste contraseña para `root`, agrega `-p` y escríbela cuando se solicite.  
   > **Nota:** `schema.sql` ya incluye `plan_r01` e `informe_n8n` con todas las columnas. Las migraciones `migrate_dia5.sql` y `migrate_dia6.sql` solo son necesarias en instalaciones previas al Día 5.
4. Copia `app/config.example.php` como `app/config.php` y ajusta el usuario y contraseña de MySQL.
5. Abre `http://localhost/preverix-TelloPerez/app/`.

### Verificación de la instalación

- En phpMyAdmin abre `preverix → Estructura` y comprueba que existen: `accion`, `afirmacion`, `cargo`, `celda_matriz`, `expediente`, `fuente`, `informe_n8n`, `organizacion`, `persona`, `plan_r01`, `sede`, `vinculo`.
- Abre **Directorio** y comprueba los 10 cargos y las 8 personas de la semilla con la etiqueta «Simulado».

---

## Pantallas

| Pantalla | Archivo | Función |
|---|---|---|
| P1 Ficha de expediente | `app/expediente.php` | Crear y editar la ficha del caso (organización, oferta, ruta, hito). |
| P2 Directorio | `app/directorio.php` | Consultar cargos y personas con filtros, estados de evidencia y vigencia. |
| P3 Detalle con evidencia | `app/detalle.php` | Ver afirmaciones, fuentes, versiones e historial de un sujeto. |
| P4 Registrar o corregir afirmación | `app/afirmacion.php` | Registrar afirmaciones y crear versiones al corregirlas (INV-6). |
| Extraer afirmaciones | `app/extraer.php` | Proponer afirmaciones con Gemini, verificarlas y guardar aceptadas/descartadas. |
| Mapa 3×3 | `app/mapa.php` | Cuadrícula familia × nivel con color por estado y detalle de cargos. |
| Auditoría | `app/auditoria.php` | Vacíos, conflictos, cargos sin clasificar, umbral R00→R01 y simulación. |
| Plan R01 | `app/plan.php` | Prompt del agente, pegado y validación del JSON, vista previa y aceptación humana. |
| Reporte R01 | `app/reporte.php` | Informe ejecutivo completo (ficha, cobertura, cargos, plan) listo para imprimir o guardar como PDF. |
| Informes n8n | `app/informes.php` | Lista de informes recibidos de n8n con payload desplegable. |

---

## Endpoints de la API

| Método | URL | Función |
|---|---|---|
| `GET` | `app/api/auditoria.php?expediente_id=N` | Devuelve el resultado completo del auditor en JSON: celdas, vacíos, conflictos, umbral R01. |
| `POST` | `app/api/informe.php` | Recibe un JSON de n8n con `total_vacios`, `resumen` y `payload`; inserta en `informe_n8n`; devuelve `201 {"ok": true, "informe_id": N}`. Requiere `X-PREVERIX-TOKEN` si `INFORME_TOKEN` está configurado en `.env`. |

---

## Motor de IA

### Configurar Gemini

1. Copia `.env.example` como `.env`:
   ```powershell
   Copy-Item .env.example .env
   ```
2. Edita `.env` y reemplaza `GEMINI_API_KEY` con tu clave de Google AI Studio. Configura `GEMINI_MODEL` con un modelo disponible. No compartas ni subas `.env` a Git.
3. Abre **Extraer afirmaciones** en la aplicación, selecciona una fuente, pega el texto y pulsa **Extraer**.

---

## Servidor MCP y Agente Estratega (Ruta B)

### Instalar dependencias Python

```powershell
pip install mcp mysql-connector-python
```

O con un entorno virtual:
```powershell
python -m venv .venv
.venv\Scripts\Activate.ps1
pip install mcp mysql-connector-python
```

### Crear usuario MySQL de solo lectura

```sql
CREATE USER 'preverix_mcp'@'localhost' IDENTIFIED BY 'TuClaveSegura';
GRANT SELECT ON preverix.* TO 'preverix_mcp'@'localhost';
FLUSH PRIVILEGES;
```

### Configurar `.env`

```env
MCP_DB_USER=preverix_mcp
MCP_DB_PASSWORD=TuClaveSegura
DB_HOST=localhost
DB_NAME=preverix
```

### Probar el servidor

```powershell
python mcp/servidor.py --probar
```

### Herramientas del servidor (4 de solo lectura)

| Herramienta | Descripción |
|---|---|
| `buscar_cargos` | Lista cargos con titularidad y códigos `AF-NNNN` vigentes. |
| `ver_afirmaciones` | Devuelve afirmaciones vigentes filtrables por organización, cargo o persona. |
| `ver_vacios` | Devuelve la evaluación completa del Auditor: 9 celdas, vacíos, conflictos y umbral R01. |
| `ver_expediente` | Devuelve la ficha del expediente y sus acciones registradas. |

### Activar en VS Code

El archivo `.vscode/mcp.json` configura el servidor `preverix-mapa-cargos` para el chat del editor. Abre el chat de GitHub Copilot o Kiro con el modo agente y el servidor se conecta automáticamente.

### Flujo Ruta B

1. Activa el servidor MCP en VS Code.
2. Pega el prompt de `prompts/estratega_v1.md` en el chat.
3. El agente consulta las 4 herramientas y devuelve un JSON con 3–6 pasos, cada uno con códigos `AF-NNNN` reales.
4. Pega el JSON en `app/plan.php` → **Validar plan JSON**.
5. Revisa la vista previa → **Aceptar y guardar plan R01 en expediente**.

---

## Integración n8n

### Importar el flujo

1. Instala n8n localmente: `npm install -g n8n` o `npx n8n`.
2. Abre `http://localhost:5678` → **Workflows → Import from file**.
3. Selecciona `n8n/flujo_dia5.json`.

### Nodos del flujo

| Nodo | Tipo | Función |
|---|---|---|
| Inicio manual | Manual Trigger | Disparar el flujo con un clic (sustituir por Schedule Trigger para ejecución periódica). |
| GET Auditoría | HTTP Request | `GET app/api/auditoria.php?expediente_id=1` → recibe JSON del auditor. |
| Preparar resumen | Code (JS) | Calcula `resumen` ≤ 1000 caracteres con vacíos y celdas críticas; construye `payload` completo. |
| POST Informe | HTTP Request | `POST app/api/informe.php` con `Content-Type: application/json` y `X-PREVERIX-TOKEN`. |

Consulta `n8n/README.md` para la configuración del token, la prueba con `curl` y la programación automática.

---

## Seguridad de la configuración

- `app/config.php` y `.env` están excluidos por `.gitignore`; nunca se suben al repositorio.
- El servidor MCP rechaza `root` y contraseñas de marcador en tiempo de arranque.
- Toda salida HTML usa `htmlspecialchars()` a través de `h()`.
- Todas las consultas a BD usan PDO con sentencias preparadas.
- El endpoint `app/api/informe.php` protege la escritura con `hash_equals()` cuando `INFORME_TOKEN` está configurado.

---

## Datos y reinicio

La semilla incluye: 1 organización real (Minera Las Bambas), 3 fuentes oficiales reales, 3 fuentes simuladas, 10 cargos y 8 personas simulados (identificados con `DEMO-`), 8 vínculos, 1 expediente, 9 celdas de matriz, 25 afirmaciones y 6 acciones base.

Para volver a los datos iniciales:
```bat
"<carpeta de XAMPP>\mysql\bin\mysql.exe" --default-character-set=utf8mb4 -u root < database\schema.sql
"<carpeta de XAMPP>\mysql\bin\mysql.exe" --default-character-set=utf8mb4 -u root < database\seed.sql
```
> **Atención:** `schema.sql` elimina y recrea la base `preverix`; no lo ejecutes si necesitas conservar datos actuales.

---

## Problemas frecuentes

| Síntoma | Solución |
|---|---|
| MySQL no inicia; puerto 3306 ocupado. | Libera el puerto o cámbialo en XAMPP y actualiza `port` en `app/config.php`. |
| «Error de conexión» en la aplicación. | Comprueba que MySQL esté activo y revisa `app/config.php`. |
| «Tabla desconocida» o «columna desconocida». | Verifica el orden de importación. Ejecuta `migrate_dia5.sql` y `migrate_dia6.sql` si actualizas desde una versión anterior. |
| Página en blanco o 404. | Comprueba que Apache esté activo y que la carpeta esté en `htdocs` con el nombre exacto `preverix-TelloPerez`. |
| El servidor MCP falla al iniciar. | Verifica que `MCP_DB_USER` no sea `root` y que `MCP_DB_PASSWORD` esté configurada en `.env`. |
| `POST app/api/informe.php` devuelve 401. | Añade la cabecera `X-PREVERIX-TOKEN` con el valor de `INFORME_TOKEN` en `.env`, o deja `INFORME_TOKEN` vacío para deshabilitar la protección. |
