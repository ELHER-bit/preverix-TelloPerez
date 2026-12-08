# PREVERIX — Motor de inteligencia comercial B2B

**Especificación y diseño del PMV** · Reto PREVERIX · Día 2

| | |
|---|---|
| **Universidad** | Universidad Nacional de Cañete |
| **Escuela** | Escuela Profesional de Ingeniería de Sistemas |
| **Asignatura** | Inteligencia Artificial · VI ciclo · 2026-II |
| **Docente** | Dra. Amanda Durán Carhuamaca |
| **Estudiante** | Tello Perez Elher Andres |

PREVERIX ayuda a un proveedor a ubicar con evidencia verificable los cargos y canales oficiales de una empresa cliente.
El PMV parte de la organización Minera Las Bambas y de una oferta de productos FRP/PRFV.
Conecta una ficha de expediente, evidencias, directorio, extracción con IA, auditoría y recomendaciones comerciales.
Su ruta principal es R00 para identificar un cargo o canal pertinente y R01 para recibir una primera cotización oficial.
El resultado conserva trazabilidad, estados de evidencia y vigencia, sin declarar exhaustividad ni contactar trabajadores reales.

## Documentación del repositorio

| Archivo | Contenido |
|---|---|
| [.kiro/steering/product.md](.kiro/steering/product.md) | Producto, usuarios, componentes del PMV y exclusiones. |
| [.kiro/steering/tech.md](.kiro/steering/tech.md) | Stack obligatorio y tecnologías no permitidas. |
| [.kiro/steering/structure.md](.kiro/steering/structure.md) | Árbol de aplicación y convenciones de nombres. |
| [.kiro/steering/reglas-preverix.md](.kiro/steering/reglas-preverix.md) | Reglas, estados e invariantes no negociables. |
| [.kiro/specs/preverix-pmv/requirements.md](.kiro/specs/preverix-pmv/requirements.md) | Requisitos funcionales y criterios EARS. |
| [.kiro/specs/preverix-pmv/design.md](.kiro/specs/preverix-pmv/design.md) | Arquitectura, datos, contratos, pantallas y trazabilidad. |
| [.kiro/specs/preverix-pmv/tasks.md](.kiro/specs/preverix-pmv/tasks.md) | Plan de implementación por componente. |
| [docs/validacion.md](docs/validacion.md) | Validación de trazabilidad y registro de revisión. |
| [docs/adr/ADR-001-cumplimiento-inv1.md](docs/adr/ADR-001-cumplimiento-inv1.md) | Decisión sobre dónde se cumple INV-1. |
| [docs/adr/ADR-002-historial-inmutable-inv6.md](docs/adr/ADR-002-historial-inmutable-inv6.md) | Decisión sobre el historial sin sobrescritura. |
| [database/schema.sql](database/schema.sql) | Esquema MySQL/MariaDB con restricciones, claves foráneas y triggers. |
| [database/seed.sql](database/seed.sql) | Datos iniciales para el caso PREVERIX. |
| [app/](app/) | Aplicación PHP: expediente, directorio, detalle y afirmaciones. |
| [prompts/](prompts/) | Prompt versionado del extractor de afirmaciones. |
| [mcp/](mcp/) | Servidor MCP FastMCP de consultas de solo lectura y guía de instalación. |
| [.vscode/mcp.json](.vscode/mcp.json) | Configuración local del servidor MCP para Visual Studio Code, sin contraseñas. |
| [.env.example](.env.example) | Plantilla de variables locales; contiene marcadores, no claves reales. |
| [docs/pruebas-dia4.md](docs/pruebas-dia4.md) | Resultados observados y veredictos de las pruebas E1–E5 del Día 4. |
| [docs/bitacora-dia4.md](docs/bitacora-dia4.md) | Versiones de prompt, reglas del verificador, enmiendas y prompts del Día 4. |
| [docs/bitacora-dia3.md](docs/bitacora-dia3.md) | Prompts, fragmentos explicados, tareas, enmiendas y fuentes oficiales del día 3. |

## Instalación

### Requisitos

- XAMPP con Apache, MySQL (MariaDB también sirve) y PHP.
- Un navegador web.
- No se necesita Composer ni Node.js.

### Instalación paso a paso

1. Copia la carpeta del proyecto dentro de `<carpeta de XAMPP>\htdocs` y conserva el nombre `preverix-TelloPerez`.
2. En el panel de XAMPP, inicia Apache y MySQL.
3. Importa primero `database/schema.sql` y luego `database/seed.sql`:
   - **Con phpMyAdmin:** abre `http://localhost/phpmyadmin`. En **Importar**, selecciona `database/schema.sql` y ejecútalo. Después abre la base `preverix`, vuelve a **Importar**, selecciona `database/seed.sql` y ejecútalo.
   - **Por línea de comandos en Windows:** sustituye `<carpeta de XAMPP>` por la carpeta donde instalaste XAMPP y ejecuta:
     ```bat
     cd /d "<carpeta de XAMPP>\htdocs\preverix-TelloPerez"
     "<carpeta de XAMPP>\mysql\bin\mysql.exe" --default-character-set=utf8mb4 -u root < database\schema.sql
     "<carpeta de XAMPP>\mysql\bin\mysql.exe" --default-character-set=utf8mb4 -u root < database\seed.sql
     ```
     Si configuraste una contraseña para `root`, agrega `-p` al comando y escríbela cuando la solicite.
4. Desde la carpeta del proyecto, ejecuta `copy app\config.example.php app\config.php`. Ajusta en `app/config.php` el usuario y la contraseña de MySQL. En XAMPP, por defecto, el usuario es `root` y la contraseña está vacía.
5. Abre `http://localhost/preverix-TelloPerez/app/`.

### Verificación de la instalación

- En phpMyAdmin, abre `preverix` y selecciona **Estructura**. Deben aparecer las diez tablas del esquema: `accion`, `afirmacion`, `cargo`, `celda_matriz`, `expediente`, `fuente`, `organizacion`, `persona`, `sede` y `vinculo`.
- En la aplicación, abre **Directorio**. Deben aparecer los 10 cargos y las 8 personas de la semilla, identificados con la etiqueta «Simulado».

### Pantallas

| Pantalla | Archivo | Función |
|---|---|---|
| P1 Ficha de expediente | `app/expediente.php` | Crear y editar la ficha del caso. |
| P2 Directorio | `app/directorio.php` | Consultar cargos y personas con filtros y estados de evidencia. |
| P3 Detalle con evidencia | `app/detalle.php` | Ver afirmaciones, fuentes y versiones de un cargo o una persona. Se abre desde «Ver detalle» en el Directorio. |
| P4 Registrar o corregir afirmación | `app/afirmacion.php` | Registrar una afirmación o crear una nueva versión al corregirla. |
| Extraer afirmaciones | `app/extraer.php` | Proponer afirmaciones con Gemini, verificarlas con reglas PHP y registrar aceptadas y descartadas. |

## Motor de IA

### Configurar Gemini

1. Copia `.env.example` como `.env` en la raíz del proyecto:
   ```powershell
   Copy-Item .env.example .env
   ```
2. Edita `.env` localmente y reemplaza `GEMINI_API_KEY` por tu clave de Google AI Studio. Configura `GEMINI_MODEL` con un modelo disponible para esa clave. No compartas `.env` ni subas ese archivo a Git.
3. Inicia Apache y MySQL en XAMPP, abre la aplicación y entra en **Extraer afirmaciones**.
4. Registra o selecciona una fuente, pega el texto fuente y pulsa **Extraer**. La pantalla muestra el modelo y prompt usados, las propuestas verificadas, las aceptadas, los descartes y las instrucciones detectadas. Las fuentes y resultados se guardan en la base `preverix`.

### Consultas desde el chat con MCP

El servidor MCP permite buscar cargos y consultar las afirmaciones por código; funciona con un usuario MySQL separado de solo lectura. Sigue [mcp/README.md](mcp/README.md) para instalar dependencias, crear el usuario, configurar las variables `MCP_DB_*` en `.env` y activar `preverix` en el chat de Visual Studio Code. No pongas contraseñas en `.vscode/mcp.json`.

### Datos y reinicio

`database/seed.sql` carga 1 organización real, 3 fuentes oficiales reales y 3 fuentes simuladas. También carga 10 cargos y 8 personas simulados, 8 vínculos, 1 expediente, 9 celdas de matriz, 25 afirmaciones y 6 acciones. Los cargos, personas y fuentes simulados llevan código `DEMO-` y la aplicación los muestra con la etiqueta «Simulado».

Para volver a los datos iniciales, importa de nuevo `database/schema.sql` y después `database/seed.sql`, en ese orden. **Atención:** `schema.sql` elimina y recrea la base `preverix`; no lo importes si necesitas conservar sus datos actuales.

### Seguridad de la configuración

`app/config.php` contiene la configuración local, está excluido del repositorio por `.gitignore` y no se sube a Git. En el repositorio solo está `app/config.example.php`, con valores de ejemplo y sin credenciales reales.

### Problemas frecuentes

| Síntoma | Solución |
|---|---|
| MySQL no inicia porque el puerto 3306 está ocupado. | Libera el puerto o cambia el puerto de MySQL en XAMPP; si lo cambias, actualiza `port` en `app/config.php`. |
| La aplicación muestra «Error de conexión». | Comprueba que MySQL esté encendido y revisa `host`, `port`, `name`, `username` y `password` en `app/config.php`. |
| Aparece «Tabla desconocida» o «columna desconocida». | Puede haberse importado en otro orden o usarse un esquema anterior. Importa otra vez `database/schema.sql` y luego `database/seed.sql`. |
| La página queda en blanco o aparece un error 404. | Comprueba que Apache esté encendido y que la carpeta se llame `preverix-TelloPerez` y esté dentro de `<carpeta de XAMPP>\htdocs`. |
