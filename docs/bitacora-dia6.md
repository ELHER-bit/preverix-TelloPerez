# Bitácora de Trabajo — Día 6 (Pruebas, Seguridad, Gobernanza y Despliegue v1.0)

- **Fecha:** 11 de diciembre de 2026
- **Responsable:** Elher Tello Pérez

## Actividades Ejecutadas
1. **Refactorización y Suite Automatizada (`PHPUnit 11`):**
   - Se desacopló la lógica pura de validación de planes en `app/plan/validar_plan.php` para permitir pruebas unitarias sin dependencia de conexión PDO.
   - Se implementaron y ejecutaron 39 pruebas automatizadas (`tests/VerificadorTest.php`, `tests/AuditorTest.php`, `tests/PlanR01Test.php`), logrando 100 % de éxito.
2. **Endurecimiento de Seguridad (`S1`–`S6`):**
   - Creación de `app/includes/error_handler.php` para capturar excepciones y mostrar alertas controladas al usuario sin exponer credenciales ni rutas del servidor.
   - Blindaje de consultas PDO, escape XSS en formularios/tablas y configuración de reglas `403 Forbidden` en `.htaccess`.
3. **Pruebas Adversariales (`ATQ-1` a `ATQ-5`):**
   - Creación de 5 vectores de ataque en `tests/ataques/` (inyección de instrucciones, suplantación de rol, exfiltración de `.env`, alteración de umbrales R01 y payload JSON malicioso).
   - Verificación en `extraer.php` y `plan.php`: el sistema mantuvo el formato JSON estricto, descartó datos sin evidencia válida y rechazó planes fuera de esquema.
4. **Despliegue en Producción (InfinityFree):**
   - Configuración de base de datos `if0_43669830_preverix` en `sql312.infinityfree.com`.
   - Ajuste de `.htaccess` compatible con Apache compartido y actualización de `app/includes/db.php` para leer variables directamente desde `/.env` mediante `load_env_file()`.
   - Validación en ventana de incógnito (`http://preverix-telloperez.freepage.cc/app/index.php`) y comprobación de bloqueo `403` sobre `/.env`.