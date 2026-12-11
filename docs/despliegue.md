# Guía y Evidencia de Despliegue — PMV PREVERIX v1.0

- **Fecha de despliegue:** 11 de diciembre de 2026
- **Autor:** Elher Tello Pérez
- **URL pública de producción:** `http://preverix-telloperez.freepage.cc/app/index.php`
- **Proveedor de hosting:** InfinityFree (Apache / PHP 8.x / MySQL)

## 1. Arquitectura y Configuración de Producción

| Componente | Configuración en Producción |
| :--- | :--- |
| **Directorio web raíz** | `/htdocs` (contiene `app/`, `prompts/`, `.htaccess`, `.env`, `index.php`) |
| **Servidor MySQL** | `sql312.infinityfree.com` (puerto `3306`) |
| **Base de datos** | `if0_43669830_preverix` (usuario `if0_43669830`) |
| **Variables de entorno** | Cargadas mediante parser propio en `app/includes/db.php` desde `/.env` |
| **Directorios excluidos del hosting** | `database/`, `docs/`, `mcp/`, `n8n/`, `tests/`, `tools/`, `vendor/` |

## 2. Adaptaciones Realizadas para el Entorno Compartido
1. **Esquema SQL (`database/`):** Se importaron las tablas, vistas y datos semilla (`Minera Las Bambas`) en phpMyAdmin omitiendo *triggers* por restricciones de privilegios (`#1142`) del servidor compartido.
2. **Lectura de `.env` (`app/includes/db.php`):** Se implementó `load_env_file()` para inyectar credenciales en `$_ENV` sin depender de `putenv()`/`getenv()`, deshabilitados en el entorno compartido.
3. **Endurecimiento HTTP (`.htaccess`):** Bloqueo explícito (`403 Forbidden`) de archivos ocultos (`.env`, `.htaccess`), extensiones sensibles (`.sql`, `.md`, `.json`, `.xml`, `.lock`, `.log`) y rutas internas.

## 3. Verificación Post-Despliegue (`F4`)
- [x] Acceso anónimo en navegador en incógnito a `http://preverix-telloperez.freepage.cc/app/index.php`.
- [x] Carga íntegra de Expediente, Directorio, Detalle, Afirmaciones, Mapa, Auditoría, Plan R01 y Reporte con datos DEMO.
- [x] Acceso denegado (`403 Forbidden`) al solicitar `http://preverix-telloperez.freepage.cc/.env`.
- [x] Sin exposición de rutas internas, credenciales ni trazas de error PHP (`display_errors = Off`).