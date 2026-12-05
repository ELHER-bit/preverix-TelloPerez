# Estructura y convenciones

## Árbol de carpetas de la aplicación

```text
preverix-TelloPerez/
├─ public/
│  ├─ index.php
│  ├─ assets/
│  │  ├─ css/
│  │  └─ js/
│  └─ reports/
├─ src/
│  ├─ controllers/
│  ├─ services/
│  └─ views/
├─ mcp/
│  └─ server.py
├─ n8n/
│  └─ workflows/
├─ sql/
│  ├─ schema/
│  └─ migrations/
├─ docs/
│  ├─ adr/
│  └─ validacion.md
├─ .kiro/
│  ├─ steering/
│  └─ specs/preverix-pmv/
├─ README.md
└─ .gitignore
```

## Convenciones de nombres

| Elemento | Convención | Ejemplo |
|---|---|---|
| Archivos PHP | minúsculas, palabras separadas por guiones bajos | `expediente_controller.php` |
| Clases PHP | PascalCase | `ExpedienteController` |
| JavaScript y CSS | minúsculas, guiones medios | `directorio-mapa.js` |
| Archivos Python MCP | minúsculas, guiones bajos | `server.py` |
| Flujos n8n | prefijo por componente y nombre descriptivo | `auditor_revision_matriz.json` |
| Tablas MySQL | singular, minúsculas, guiones bajos | `organizacion`, `afirmacion`, `celda_matriz` |
| Campos MySQL | minúsculas, guiones bajos | `fecha_consulta`, `estado_vigencia`, `es_historico` |
| Identificadores de requisito | `R-` más dos dígitos | `R-01`, `R-08` |
| Identificadores de invariante | `INV-` más un dígito | `INV-1`, `INV-8` |
