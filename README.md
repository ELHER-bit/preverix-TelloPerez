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
| [docs/bitacora-dia3.md](docs/bitacora-dia3.md) | Prompts, fragmentos explicados, tareas, enmiendas y fuentes oficiales del día 3. |

## Instalación

1. **Requisitos:** instala XAMPP con Apache y MySQL (MariaDB también es compatible).
2. Copia la carpeta del proyecto como `preverix-TelloPerez` dentro de `htdocs` (por ejemplo, `C:\xampp\htdocs\preverix-TelloPerez`).
3. Abre el panel de XAMPP e inicia **Apache** y **MySQL**.
4. Importa primero `database/schema.sql` y después `database/seed.sql`:
   - **phpMyAdmin:** abre `http://localhost/phpmyadmin`, usa **Importar** para `schema.sql`; cuando termine, selecciona la base `preverix` y vuelve a **Importar** para `seed.sql`.
   - **Línea de comandos (Windows):**
     ```bat
     cd /d C:\xampp\htdocs\preverix-TelloPerez
     C:\xampp\mysql\bin\mysql.exe -u root -p < database\schema.sql
     C:\xampp\mysql\bin\mysql.exe -u root -p < database\seed.sql
     ```
     Ajusta la ruta de XAMPP y, si `root` no tiene contraseña, omite `-p`.
5. Copia `app/config.example.php` como `app/config.php` y ajusta en este último el usuario y la contraseña de MySQL. `app/config.php` está excluido de Git.
6. Abre `http://localhost/preverix-TelloPerez/app/`.

> **Atención:** `database/schema.sql` elimina y recrea la base `preverix`. No lo importes sobre una base existente que quieras conservar.
