# PREVERIX — Motor de inteligencia comercial B2B

**Especificación y diseño del PMV** · Reto PREVERIX · Día 2

| Dato | Información |
|---|---|
| **Universidad** | Universidad Nacional de Cañete |
| **Escuela** | Escuela Profesional de Ingeniería de Sistemas |
| **Asignatura** | Inteligencia Artificial · VI ciclo · 2026-II |
| **Docente** | Dra. Amanda Durán Carhuamaca |
| **Estudiante** | Tello Perez Elher Andres |

En este repositorio documento el PMV PREVERIX, que ayuda a un proveedor a ubicar con evidencia verificable cargos y canales oficiales de una empresa cliente.
Desarrollo el caso para Minera Las Bambas y una oferta de productos FRP/PRFV.
Integro la ficha del expediente, las evidencias, el directorio, la extracción con IA, la auditoría y las recomendaciones comerciales.
Trabajo la ruta R00 para identificar un cargo o canal pertinente y la ruta R01 para recibir una primera cotización oficial.
Conservo la trazabilidad, los estados de evidencia y la vigencia; no declaro exhaustividad ni contacto a trabajadores reales.

## Documentación del repositorio

| Archivo | Contenido |
|---|---|
| [.kiro/steering/product.md](.kiro/steering/product.md) | Documento donde defino el producto, sus usuarios, componentes y exclusiones. |
| [.kiro/steering/tech.md](.kiro/steering/tech.md) | Documento donde registro el stack y las tecnologías no permitidas. |
| [.kiro/steering/structure.md](.kiro/steering/structure.md) | Árbol de aplicación y convenciones de nombres que sigo. |
| [.kiro/steering/reglas-preverix.md](.kiro/steering/reglas-preverix.md) | Reglas, estados e invariantes que aplico en el PMV. |
| [.kiro/specs/preverix-pmv/requirements.md](.kiro/specs/preverix-pmv/requirements.md) | Requisitos funcionales que redacté con criterios EARS. |
| [.kiro/specs/preverix-pmv/design.md](.kiro/specs/preverix-pmv/design.md) | Diseño que uso para la arquitectura, los datos, contratos y pantallas. |
| [.kiro/specs/preverix-pmv/tasks.md](.kiro/specs/preverix-pmv/tasks.md) | Tareas que organizan la implementación por componente. |
| [docs/validacion.md](docs/validacion.md) | Registro que uso para validar la trazabilidad y las revisiones. |
| [docs/adr/ADR-001-cumplimiento-inv1.md](docs/adr/ADR-001-cumplimiento-inv1.md) | Decisión que tomé sobre el cumplimiento de INV-1. |
| [docs/adr/ADR-002-historial-inmutable-inv6.md](docs/adr/ADR-002-historial-inmutable-inv6.md) | Decisión que tomé para conservar el historial sin sobrescribir. |
| [database/schema.sql](database/schema.sql) | Esquema MySQL/MariaDB que definí con restricciones, claves foráneas y triggers. |
| [database/seed.sql](database/seed.sql) | Datos iniciales que preparé para el caso PREVERIX. |
| [app/](app/) | Aplicación PHP que implementé para el expediente, directorio, detalle y afirmaciones. |
| [prompts/](prompts/) | Prompt versionado que uso para extraer afirmaciones. |
| [mcp/](mcp/) | Servidor MCP FastMCP que implementé para consultas de solo lectura y su guía de instalación. |
| [.vscode/mcp.json](.vscode/mcp.json) | Configuración de VS Code que preparé sin contraseñas. |
| [.env.example](.env.example) | Plantilla que preparé con marcadores, sin claves reales. |
| [docs/pruebas-dia4.md](docs/pruebas-dia4.md) | Resultados que registré y veredictos que asigné a E1–E5 del Día 4. |
| [docs/bitacora-dia4.md](docs/bitacora-dia4.md) | Bitácora donde registro los prompts, reglas, enmiendas y contingencias del Día 4. |
| [docs/bitacora-dia3.md](docs/bitacora-dia3.md) | Bitácora donde registré prompts, tareas, enmiendas y fuentes del Día 3. |

## Instalación

### Requisitos

- XAMPP con Apache, MySQL (MariaDB también sirve) y PHP.
- Un navegador web.
- No se necesita Composer ni Node.js.

### Instalación paso a paso

1. Copio la carpeta del proyecto dentro de `<carpeta de XAMPP>\htdocs` y conservo el nombre `preverix-TelloPerez`.
2. Inicio Apache y MySQL desde el panel de XAMPP.
3. Importo primero `database/schema.sql` y luego `database/seed.sql`:
   - **Con phpMyAdmin:** abro `http://localhost/phpmyadmin`. En **Importar**, selecciono `database/schema.sql` y lo ejecuto. Después abro la base `preverix`, vuelvo a **Importar**, selecciono `database/seed.sql` y lo ejecuto.
   - **Por línea de comandos en Windows:** sustituyo `<carpeta de XAMPP>` por la carpeta donde instalé XAMPP y ejecuto:
     ```bat
     cd /d "<carpeta de XAMPP>\htdocs\preverix-TelloPerez"
     "<carpeta de XAMPP>\mysql\bin\mysql.exe" --default-character-set=utf8mb4 -u root < database\schema.sql
     "<carpeta de XAMPP>\mysql\bin\mysql.exe" --default-character-set=utf8mb4 -u root < database\seed.sql
     ```
     Si configuré una contraseña para `root`, agrego `-p` al comando y la escribo cuando la solicite.
4. Desde la carpeta del proyecto, ejecuto `copy app\config.example.php app\config.php` y ajusto en `app/config.php` el usuario y la contraseña de MySQL. En mi configuración predeterminada de XAMPP, el usuario es `root` y la contraseña está vacía.
5. Abro `http://localhost/preverix-TelloPerez/app/`.

### Verificación de la instalación

- En phpMyAdmin, abro `preverix` y selecciono **Estructura**. Compruebo las tablas del esquema: `accion`, `afirmacion`, `cargo`, `celda_matriz`, `expediente`, `fuente`, `organizacion`, `persona`, `sede` y `vinculo`.
- En la aplicación, abro **Directorio** y compruebo los 10 cargos y las 8 personas de la semilla, con la etiqueta «Simulado».

### Pantallas

| Pantalla | Archivo | Función |
|---|---|---|
| P1 Ficha de expediente | `app/expediente.php` | Pantalla que implementé para crear y editar la ficha del caso. |
| P2 Directorio | `app/directorio.php` | Pantalla que implementé para consultar cargos y personas con filtros y estados. |
| P3 Detalle con evidencia | `app/detalle.php` | Pantalla que implementé para ver afirmaciones, fuentes y versiones. |
| P4 Registrar o corregir afirmación | `app/afirmacion.php` | Pantalla que implementé para registrar afirmaciones y crear versiones al corregirlas. |
| Extraer afirmaciones | `app/extraer.php` | Pantalla que implementé para proponer afirmaciones con Gemini, verificarlas en PHP y guardar aceptadas y descartadas. |

## Motor de IA

### Configurar Gemini

1. Copio `.env.example` como `.env` en la raíz del proyecto:
   ```powershell
   Copy-Item .env.example .env
   ```
2. Edito `.env` localmente y reemplazo `GEMINI_API_KEY` por mi clave de Google AI Studio. Configuro `GEMINI_MODEL` con un modelo disponible para esa clave. No comparto `.env` ni subo ese archivo a Git.
3. Inicio Apache y MySQL en XAMPP, abro la aplicación y entro en **Extraer afirmaciones**.
4. Registro o selecciono una fuente, pego el texto fuente y pulso **Extraer**. En pantalla reviso el modelo y el prompt usados, las propuestas, las afirmaciones aceptadas, los descartes y las instrucciones detectadas. La aplicación guarda la fuente y los resultados en `preverix`.

### Consultas desde el chat con MCP

Implementé el servidor MCP para buscar cargos y consultar afirmaciones por código con un usuario MySQL separado de solo lectura. Para reproducir la instalación, sigo [mcp/README.md](mcp/README.md), creo el usuario, configuro `MCP_DB_*` en `.env` y activo `preverix` en el chat de Visual Studio Code. No guardo contraseñas en `.vscode/mcp.json`.

### Datos y reinicio

Con `database/seed.sql` cargo 1 organización real, 3 fuentes oficiales reales y 3 fuentes simuladas. También cargo 10 cargos y 8 personas simulados, 8 vínculos, 1 expediente, 9 celdas de matriz, 25 afirmaciones y 6 acciones. Identifico los cargos, personas y fuentes simulados con códigos `DEMO-` y los muestro con la etiqueta «Simulado».

Para volver a los datos iniciales, importo de nuevo `database/schema.sql` y después `database/seed.sql`, en ese orden. **Atención:** `schema.sql` elimina y recrea `preverix`; no lo ejecuto si necesito conservar los datos actuales.

### Seguridad de la configuración

Mantengo `app/config.php` como configuración local excluida por `.gitignore`. En el repositorio dejo `app/config.example.php` con valores de ejemplo, no credenciales reales.

### Problemas frecuentes

| Síntoma | Solución |
|---|---|
| MySQL no inicia porque el puerto 3306 está ocupado. | Libero el puerto o cambio el puerto de MySQL en XAMPP; si lo cambio, actualizo `port` en `app/config.php`. |
| La aplicación muestra «Error de conexión». | Compruebo que MySQL esté encendido y reviso `host`, `port`, `name`, `username` y `password` en `app/config.php`. |
| Aparece «Tabla desconocida» o «columna desconocida». | Verifico el orden de importación y la versión del esquema. Si necesito reiniciar los datos, importo `database/schema.sql` y después `database/seed.sql`, sabiendo que el esquema elimina la base. |
| La página queda en blanco o aparece un error 404. | Compruebo que Apache esté encendido y que la carpeta `preverix-TelloPerez` esté dentro de `htdocs` de XAMPP. |
