# Marco de Gobernanza de IA, Datos y Seguridad — PMV PREVERIX v1.0

- **Proyecto:** PREVERIX — Sistema de Inteligencia Comercial Trazable (Objetivo R00 a R01)
- **Versión:** `v1.0`
- **Fecha:** 11 de diciembre de 2026
- **Responsable:** Elher Tello Pérez

---

## 1. Propósito y Alcance
Este documento establece las políticas operativas, controles técnicos y responsabilidades que rigen el uso de modelos de lenguaje (Gemini / MCP), la gestión de evidencia comercial y la seguridad de la información dentro de **PREVERIX v1.0**, asegurando que toda decisión hacia el objetivo **R01** sea auditable, precisa y supervisada por un operador humano.

---

## 2. Principio de Supervisión Humana (*Human-in-the-Loop*)
Ningún agente de IA ni flujo automatizado tiene autorización para escribir o alterar directamente el estado oficial del expediente:

1. **Extracción Asistida (`app/extraer.php`):** Las afirmaciones sugeridas por el modelo a partir de documentos o notas permanecen en estado de propuesta. El operador debe revisar, editar o descartar cada ítem antes de persistirlo en la base de datos.
2. **Planificación Estratégica (`app/plan.php` — Ruta B / MCP):** Todo plan generado por un agente externo pasa primero por validación estructural (`app/plan/validar_plan.php`) y requiere aceptación explícita del usuario para su registro.
3. **Automatización de Informes (`n8n`):** Los resúmenes periódicos son estrictamente de lectura y notificación; no modifican afirmaciones ni puntajes de auditoría.

---

## 3. Trazabilidad y Gobernanza de Datos
- **Vínculo Obligatorio a Fuente:** Toda afirmación registrada en `afirmaciones` debe estar asociada a un registro válido en `fuentes` (indicando tipo de evidencia y código de origen).
- **Separación de Datos Simulados vs. Reales:** Las fuentes de demostración o prueba se etiquetan explícitamente mediante el prefijo `DEMO-` para evitar contaminación en análisis operativos reales.
- **Trazabilidad de Descartes:** Las propuestas rechazadas durante la extracción quedan vinculadas a su fuente de origen para mantener historial completo de revisión.
- **Cálculo Determinista del Umbral R01:** El estado de madurez en el Mapa (`familia × nivel`) y las alertas de Auditoría (vacíos, conflictos y cargos sin clasificar) se calculan mediante reglas deterministas en SQL/PHP (`app/auditoria/`), nunca por estimación libre del LLM.

---

## 4. Seguridad, Privacidad y Defensa Adversarial
- **Gestión de Secretos:** Las credenciales de base de datos y claves API (`GEMINI_API_KEY`) residen exclusivamente en `.env` (excluido del control de versiones mediante `.gitignore` y bloqueado vía HTTP `403 Forbidden` en `.htaccess`).
- **Mínimo Privilegio:** La aplicación opera con usuarios de base de datos restringidos (`preverix_app` en entorno local e `if0_43669830` en producción), sin permisos administrativos innecesarios.
- **Defensa contra *Prompt Injection* (`S5`):** El *prompt* del sistema (`prompts/extractor_v1.md`) delimita estrictamente el texto analizado como datos no confiables, exige salida JSON bajo esquema fijo y neutraliza intentos de suplantación de rol o exfiltración (validado con la batería adversarial `tests/ataques/ATQ-1` a `ATQ-5`).
- **Manejo Seguro de Errores (`S6`):** El manejador central (`app/includes/error_handler.php`) intercepta excepciones de infraestructura y muestra mensajes controlados sin exponer rutas internas ni cadenas de conexión.

---

## 5. Control de Versiones de Prompts y Calidad de Software
- **Versionado de Prompts:** Toda instrucción del sistema se almacena como artefacto versionado en `prompts/` (`extractor_v1.md`) para garantizar reproducibilidad.
- **Puerta de Calidad (*Quality Gate*):** Ningún cambio pasa a producción ni recibe etiqueta de liberación sin superar al 100 % la suite automatizada en `PHPUnit` (`tests/VerificadorTest.php`, `tests/AuditorTest.php`, `tests/PlanR01Test.php` — 39 pruebas).

---

## 6. Matriz de Roles y Responsabilidades

| Rol | Responsabilidad Principal |
| :--- | :--- |
| **Operador Comercial / Analista** | Registrar fuentes verificadas, validar o descartar afirmaciones extraídas y aprobar planes R01. |
| **Responsable Técnico / Arquitecto** | Mantener la integridad del esquema MySQL, ejecutar pruebas `PHPUnit`, auditar controles `S1`–`S6` y gestionar despliegues. |
| **Agente IA (Extractor / Estratega MCP)** | Proponer estructuración de evidencia y planes bajo esquema JSON estricto, sin autoridad de escritura directa. |