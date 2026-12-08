# Servidor MCP de PREVERIX

Este servidor expone consultas de solo lectura a la base MySQL `preverix`. No usa Gemini ni acepta SQL del chat: sus dos herramientas ejecutan consultas `SELECT` parametrizadas.

## 1. Requisitos e instalación

- Python 3.10 o posterior.
- MySQL/MariaDB de XAMPP con la base `preverix` creada.

Desde la raíz del repositorio instala el SDK oficial MCP (FastMCP) y el conector MySQL:

```powershell
python -m pip install "mcp<2" mysql-connector-python
```

La restricción `mcp<2` es necesaria porque la versión 2 del paquete renombró `FastMCP`; este servidor usa la clase `FastMCP` de la versión 1 del SDK oficial.

En esta máquina se detectó `python` y `py`; ambos apuntan a Python 3.14.3. La configuración de VS Code usa `python`.

## 2. Crear el usuario MySQL de solo lectura

En phpMyAdmin, abre la pestaña **SQL** y ejecuta estas sentencias. Cambia `CAMBIAR_CLAVE` por una contraseña propia, larga y segura; no uses la clave de `root`.

```sql
CREATE USER 'preverix_mcp'@'localhost' IDENTIFIED BY 'CAMBIAR_CLAVE';
GRANT SELECT ON preverix.* TO 'preverix_mcp'@'localhost';
FLUSH PRIVILEGES;
```

Comprueba los permisos con:

```sql
SHOW GRANTS FOR 'preverix_mcp'@'localhost';
```

Debe aparecer `SELECT` sobre `preverix.*`, sin permisos `INSERT`, `UPDATE` ni `DELETE`.

En el `.env` de la raíz del repositorio configura estos valores. Sustituye `CAMBIAR_CLAVE` por la contraseña que elegiste; no la pongas en `.vscode/mcp.json` ni la compartas:

```dotenv
DB_HOST=localhost
DB_NAME=preverix
MCP_DB_USER=preverix_mcp
MCP_DB_PASSWORD=CAMBIAR_CLAVE
```

El servidor lee el `.env` directamente. Rechaza una variable `MCP_DB_USER` vacía o igual a `root`.

## 3. Probar sin cliente MCP

Desde la raíz del repositorio ejecuta:

```powershell
python mcp\servidor.py --probar
```

El modo de prueba llama a `buscar_cargos` para `Contratos` / `Jefatura/Superintendencia` sin titular y a `ver_afirmaciones` con `DEMO-CARGO-10`. Imprime el resultado JSON en la terminal. Necesita que el usuario MySQL esté creado y que las variables del `.env` estén configuradas.

## 4. Activar en el chat de Visual Studio Code

El archivo `.vscode/mcp.json` registra el servidor `preverix` por `stdio`, ejecutando `mcp/servidor.py` con `python`. Abre la carpeta raíz del repositorio en VS Code y, en el chat, abre la lista de herramientas MCP. Inicia el servidor `preverix` si VS Code lo solicita y habilita sus herramientas.

Comprueba que aparecen:

- `buscar_cargos`
- `ver_afirmaciones`

Las descripciones de las herramientas indican en español cuándo conviene usarlas. El servidor no escribe en `stdout` durante la sesión MCP; los mensajes de registro van a `stderr`.

## 5. Prueba E5: verificar la búsqueda y el permiso de solo lectura

En el chat de VS Code, pregunta:

> ¿Qué cargos de la familia Contratos no tienen titular?

La respuesta debe venir de `buscar_cargos`, filtrando la familia `Contratos` y los cargos sin vínculo vigente con una persona.

Después, abre una terminal y conecta con el usuario MCP:

```powershell
mysql -h localhost -u preverix_mcp -p preverix
```

Escribe la contraseña cuando MySQL la solicite y, en el indicador de MySQL, intenta este `INSERT` válido para la tabla `fuente`:

```sql
INSERT INTO fuente (codigo, es_simulada, tipo_fuente, documento, fecha_consulta)
VALUES ('DEMO-MCP-PRUEBA', 1, 'tercero', 'Prueba de permisos MCP', CURDATE());
```

Debe fallar con un mensaje semejante a:

```text
ERROR 1142 (42000): INSERT command denied to user 'preverix_mcp'@'localhost' for table 'fuente'
```

El error confirma que el usuario MCP puede consultar, pero no insertar. No concedas permisos de escritura para hacer pasar esta prueba.

## 6. Problemas frecuentes

- **Falta `MCP_DB_USER` o está vacío:** revisa las cuatro variables del `.env`.
- **El servidor rechaza `root`:** crea y configura `preverix_mcp`; el servidor prohíbe iniciar con `root`.
- **`Access denied`:** comprueba usuario, contraseña y host en `CREATE USER`. Para el ejemplo, la cuenta debe ser `'preverix_mcp'@'localhost'`.
- **No existe la base o tabla:** inicia MySQL en XAMPP y comprueba que `DB_NAME=preverix`.
- **No se encuentra `python`:** instala Python 3.10+ y confirma que `python --version` funciona en la terminal integrada. Si solo tienes el lanzador `py`, usa `py mcp\servidor.py --probar` para la prueba local y actualiza `command` en `.vscode/mcp.json` a `py`.
- **VS Code no muestra las herramientas:** confirma que abriste la raíz del repositorio, que `.vscode/mcp.json` existe, que las dependencias están instaladas y vuelve a iniciar `preverix` desde la lista MCP.
- **El intento de escritura funciona:** detén el servidor y corrige los permisos. Vuelve a conceder únicamente `SELECT` y repite `SHOW GRANTS`.

No escribas contraseñas en los archivos de configuración de VS Code ni en el repositorio. El `.env` local no debe compartirse.
