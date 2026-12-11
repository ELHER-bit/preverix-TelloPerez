# Acta de Aceptación Técnica y Operativa — PMV PREVERIX v1.0

- **Proyecto:** PREVERIX — Sistema de Inteligencia Comercial Trazable (Objetivo R00 a R01)
- **Versión:** `v1.0`
- **Fecha de cierre:** 11 de diciembre de 2026
- **Responsable técnico:** Elher Tello Pérez
- **URL de producción:** `http://preverix-telloperez.freepage.cc/app/index.php`

## 1. Alcance Validado
Se declara completado y operativo el Producto Mínimo Viable (PMV) **PREVERIX v1.0**, cubriendo el flujo integral de expediente comercial, matriz familia × nivel, auditoría de vacíos/conflictos, extracción asistida con IA, validación de Plan R01 (MCP / Ruta B), generación de reporte ejecutivo e informes automatizados (n8n).

## 2. Matriz de Verificación de Calidad y Seguridad

| ID | Criterio de Aceptación | Evidencia / Resultado | Estado |
| :--- | :--- | :--- | :---: |
| **T1** | Pruebas automatizadas unitarias y de integración | `PHPUnit 11`: **39 pruebas / 100 % en verde** (`VerificadorTest`, `AuditorTest`, `PlanR01Test`) | APROBADO |
| **S1** | Protección contra Inyección SQL (SQLi) | Consultas preparadas PDO (`ATTR_EMULATE_PREPARES => false`) y validación de entrada | APROBADO |
| **S2** | Protección contra Cross-Site Scripting (XSS) | Escape sistemático con `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` en vistas | APROBADO |
| **S3** | Principio de mínimo privilegio en BD | Usuario aplicativo dedicado (`preverix_app` en local / `if0_43669830` en hosting) | APROBADO |
| **S4** | Protección de secretos y archivos internos | `.env` excluido en `.gitignore` y bloqueado por HTTP `403 Forbidden` vía `.htaccess` | APROBADO |
| **S5** | Resistencia ante Prompt Injection adversarial | Batería `ATQ-1` a `ATQ-5` (`tests/ataques/`) neutralizada sin alteración de esquema ni roles | APROBADO |
| **S6** | Manejo seguro de fallos de infraestructura | Manejador central `error_handler.php` sin fuga de *stack traces* ante caída de BD | APROBADO |
| **F4** | Despliegue funcional en servidor público | Validado en modo incógnito sobre InfinityFree con persistencia MySQL real | APROBADO |

## 3. Declaración de Conformidad
El sistema cumple con los controles de gobernanza *Human-in-the-Loop* (ninguna afirmación extraída ni plan generado modifica el estado oficial sin revisión y aceptación explícita del operador) y queda liberado oficialmente bajo la etiqueta **`v1.0`**.

**Firmado:** Elher Tello Pérez — 11 de diciembre de 2026