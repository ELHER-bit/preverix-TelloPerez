from __future__ import annotations

import argparse
import json
import logging
import re
import sys
from dataclasses import dataclass
from datetime import date
from pathlib import Path
from typing import Any

import mysql.connector
from mcp.server.fastmcp import FastMCP


LOGGER = logging.getLogger("preverix-mcp")
PROJECT_ROOT = Path(__file__).resolve().parents[1]
ENV_FILE = PROJECT_ROOT / ".env"
server = FastMCP("preverix")

FAMILIAS_VALIDAS = (
    "Compras de bienes",
    "Contratos",
    "Materiales y almacenes",
)
NIVELES_VALIDOS = (
    "Gerencia",
    "Jefatura/Superintendencia",
    "Profesional",
)
FRASE_CIERRE = (
    "Sin vacíos detectados en las fuentes registradas; esto no prueba que no existan otros cargos"
)
CONSULTAS_CRITICAS_D0 = {
    ("Compras de bienes", "Jefatura/Superintendencia"): (
        '"Minera Las Bambas" superintendencia compras abastecimiento proveedores / '
        '"Minera Las Bambas" procurement superintendent OR supply chain head'
    ),
    ("Compras de bienes", "Profesional"): (
        '"Minera Las Bambas" comprador materiales licitaciones proveedores / '
        '"Minera Las Bambas" buyer materials sourcing RFQ'
    ),
    ("Contratos", "Jefatura/Superintendencia"): (
        '"Minera Las Bambas" jefe contratos homologación registro proveedores / '
        '"Minera Las Bambas" contracts superintendent OR vendor registration'
    ),
}
BASE_TAREA_POR_ESTADO = {
    "Sin evidencia": (
        "Registrar una fuente oficial del cliente con fecha de consulta y extraer cargos o "
        "canales verificables para esta celda."
    ),
    "Solo sugerida": (
        "Reemplazar o respaldar las inferencias y pendientes mediante una fuente oficial o "
        "independiente con texto literal verificado."
    ),
    "Evidencia parcial": (
        "Confirmar el dato con una fuente oficial del cliente vigente (fecha del dato dentro de "
        "los últimos 12 meses)."
    ),
}


@dataclass(frozen=True)
class DatabaseConfig:
    host: str
    name: str
    user: str
    password: str


_database_config: DatabaseConfig | None = None


def _format_af_code(afirmacion_id: int) -> str:
    return f"AF-{int(afirmacion_id):04d}"


def _normalize_text(text: str) -> str:
    return re.sub(r"\s+", " ", text.strip()).casefold()


def _read_env_file() -> dict[str, str]:
    try:
        contents = ENV_FILE.read_text(encoding="utf-8-sig")
    except OSError as error:
        raise RuntimeError("No se pudo leer el archivo .env de la raíz del proyecto.") from error

    values: dict[str, str] = {}
    for raw_line in contents.splitlines():
        line = raw_line.strip()
        if not line or line.startswith("#"):
            continue
        if line.startswith("export "):
            line = line[7:].lstrip()
        name, separator, value = line.partition("=")
        if not separator:
            continue

        name = name.strip()
        if re.fullmatch(r"[A-Z][A-Z0-9_]*", name) is None:
            continue

        value = value.strip()
        if len(value) >= 2 and value[0] == value[-1] and value[0] in {"'", '"'}:
            value = value[1:-1]
        else:
            value = re.split(r"\s+#", value, maxsplit=1)[0].rstrip()
        values[name] = value

    return values


def _load_database_config() -> DatabaseConfig:
    values = _read_env_file()
    required = ("MCP_DB_USER", "MCP_DB_PASSWORD", "DB_HOST", "DB_NAME")
    missing = [name for name in required if not values.get(name, "").strip()]
    if missing:
        raise RuntimeError("Faltan variables en .env: " + ", ".join(missing) + ".")

    user = values["MCP_DB_USER"].strip()
    if user.casefold() == "root":
        raise RuntimeError(
            "MCP_DB_USER no puede ser root. Crea un usuario MySQL dedicado con permiso SELECT."
        )

    password = values["MCP_DB_PASSWORD"].strip()
    if password.casefold() in {"cambiar_clave", "change_me", "password"}:
        raise RuntimeError(
            "Configura MCP_DB_PASSWORD en .env con la clave propia del usuario de solo lectura."
        )

    return DatabaseConfig(
        host=values["DB_HOST"].strip(),
        name=values["DB_NAME"].strip(),
        user=user,
        password=password,
    )


def _get_database_config() -> DatabaseConfig:
    global _database_config
    if _database_config is None:
        _database_config = _load_database_config()
    return _database_config


def _select_rows(query: str, parameters: tuple[Any, ...] = ()) -> list[dict[str, Any]]:
    config = _get_database_config()
    connection = None
    cursor = None
    try:
        connection = mysql.connector.connect(
            host=config.host,
            database=config.name,
            user=config.user,
            password=config.password,
            charset="utf8mb4",
            use_unicode=True,
            connection_timeout=10,
        )
        cursor = connection.cursor(dictionary=True)
        cursor.execute(query, parameters)
        return list(cursor.fetchall())
    except mysql.connector.Error as error:
        LOGGER.error("Error de MySQL en una consulta de lectura (código %s).", error.errno)
        raise RuntimeError(
            "No se pudo consultar MySQL. Verifica DB_HOST, DB_NAME y los permisos SELECT de MCP_DB_USER."
        ) from error
    finally:
        if cursor is not None:
            cursor.close()
        if connection is not None:
            connection.close()


def _serialize_claim_row(row: dict[str, Any]) -> dict[str, Any]:
    return {
        "codigo_afirmacion": _format_af_code(int(row["afirmacion_id"])),
        "atributo": row["atributo"],
        "valor": row["valor"],
        "estado_evidencia": row["estado_evidencia"],
        "vigencia": row["estado_vigencia"],
        "version": int(row["version"]),
        "es_historica": bool(row["es_historico"]),
        "fuente": {
            "codigo": row["fuente_codigo"],
            "enlace": row["fuente_enlace"],
        },
        "fecha_dato": (
            row["fecha_dato"].isoformat() if row["fecha_dato"] is not None else None
        ),
        "fecha_consulta": (
            row["fecha_consulta"].isoformat() if row["fecha_consulta"] is not None else None
        ),
    }


def _iso_or_str(value: Any) -> str | None:
    if value is None:
        return None
    if hasattr(value, "isoformat"):
        return value.isoformat()
    return str(value)


@server.tool()
def buscar_cargos(
    familia: str | None = None,
    nivel: str | None = None,
    solo_sin_titular: bool = False,
) -> list[dict[str, Any]]:
    """Busca cargos por familia y nivel, opcionalmente solo sin titular vigente.

    Usa esta herramienta cuando el usuario pregunte por cargos, familias,
    niveles o cargos vacantes/sin titular. Valores de familia almacenados:
    «Compras de bienes», «Contratos» y «Materiales y almacenes». Valores de
    nivel almacenados: «Gerencia», «Jefatura/Superintendencia» y «Profesional».
    Las coincidencias de familia y nivel son exactas. «Tiene titular» significa
    que existe un vínculo vigente con una persona. Incluye todas las
    afirmaciones vigentes de cada cargo con su código citable AF-NNNN.
    """
    family_filter = familia.strip() if familia and familia.strip() else None
    level_filter = nivel.strip() if nivel and nivel.strip() else None

    query = """
        SELECT
            c.cargo_id,
            c.codigo AS codigo,
            c.titulo_original AS titulo_original,
            c.idioma AS idioma,
            c.traduccion AS traduccion,
            c.familia_funcional AS familia,
            c.nivel AS nivel,
            EXISTS (
                SELECT 1
                FROM vinculo v
                WHERE v.cargo_id = c.cargo_id AND v.estado = 'vigente'
            ) AS tiene_titular,
            (
                SELECT a.afirmacion_id
                FROM afirmacion a
                WHERE (
                    (a.sujeto_tipo = 'cargo' AND a.sujeto_cargo_id = c.cargo_id)
                    OR (a.sujeto_tipo IS NULL AND (
                        a.sujeto = c.codigo
                        OR (c.codigo IS NULL AND a.sujeto = CONCAT('CARGO:', c.cargo_id))
                    ))
                )
                  AND a.atributo = 'titulo'
                  AND a.es_historico = 0
                ORDER BY a.version DESC, a.afirmacion_id DESC
                LIMIT 1
            ) AS titulo_afirmacion_id,
            COALESCE(
                (
                    SELECT a.estado_evidencia
                    FROM afirmacion a
                    WHERE (
                        (a.sujeto_tipo = 'cargo' AND a.sujeto_cargo_id = c.cargo_id)
                        OR (a.sujeto_tipo IS NULL AND (
                            a.sujeto = c.codigo
                            OR (c.codigo IS NULL AND a.sujeto = CONCAT('CARGO:', c.cargo_id))
                        ))
                    )
                      AND a.atributo = 'titulo'
                      AND a.es_historico = 0
                    ORDER BY a.version DESC, a.afirmacion_id DESC
                    LIMIT 1
                ),
                'sin afirmación de título'
            ) AS estado
        FROM cargo c
        WHERE (%s IS NULL OR c.familia_funcional = %s)
          AND (%s IS NULL OR c.nivel = %s)
          AND (
              %s = 0
              OR NOT EXISTS (
                  SELECT 1
                  FROM vinculo v
                  WHERE v.cargo_id = c.cargo_id AND v.estado = 'vigente'
              )
          )
        ORDER BY c.titulo_original, c.cargo_id
    """
    rows = _select_rows(
        query,
        (
            family_filter,
            family_filter,
            level_filter,
            level_filter,
            int(solo_sin_titular),
        ),
    )

    claims_by_cargo: dict[int, list[dict[str, Any]]] = {}
    if rows:
        cargo_claims_rows = _select_rows(
            """
            SELECT a.afirmacion_id, a.sujeto_tipo, a.sujeto_cargo_id, a.sujeto,
                   a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia,
                   a.version, a.es_historico, f.codigo AS fuente_codigo,
                   f.enlace AS fuente_enlace, f.fecha_dato, f.fecha_consulta
            FROM afirmacion a
            INNER JOIN fuente f ON f.fuente_id = a.fuente_id
            WHERE a.es_historico = 0
              AND a.estado_vigencia <> 'histórico'
              AND (a.sujeto_tipo = 'cargo' OR a.sujeto_tipo IS NULL)
            ORDER BY a.afirmacion_id
            """
        )
        legacy_map = {
            (row["codigo"] if row["codigo"] else f"CARGO:{int(row['cargo_id'])}"): int(row["cargo_id"])
            for row in rows
        }
        for claim in cargo_claims_rows:
            cid: int | None = None
            if claim["sujeto_tipo"] == "cargo" and claim["sujeto_cargo_id"] is not None:
                cid = int(claim["sujeto_cargo_id"])
            elif claim["sujeto_tipo"] is None and claim["sujeto"] in legacy_map:
                cid = legacy_map[claim["sujeto"]]
            if cid is not None:
                claims_by_cargo.setdefault(cid, []).append(_serialize_claim_row(claim))

    return [
        {
            "cargo_id": int(row["cargo_id"]),
            "codigo": row["codigo"],
            "titulo_original": row["titulo_original"],
            "idioma": row["idioma"],
            "traduccion": row["traduccion"],
            "familia": row["familia"],
            "nivel": row["nivel"],
            "tiene_titular": bool(row["tiene_titular"]),
            "estado": row["estado"],
            "codigo_afirmacion_titulo": (
                _format_af_code(int(row["titulo_afirmacion_id"]))
                if row["titulo_afirmacion_id"] is not None
                else None
            ),
            "afirmaciones": claims_by_cargo.get(int(row["cargo_id"]), []),
        }
        for row in rows
    ]


@server.tool()
def ver_afirmaciones(codigo: str) -> dict[str, Any]:
    """Consulta afirmaciones por código de cargo, persona, organización o código AF-NNNN.

    Usa esta herramienta cuando el usuario pida el detalle o la evidencia de
    un cargo (por ejemplo DEMO-CARGO-10 o CARGO:1), una persona (DEMO-PERSONA-01),
    una organización (ORG:1, 'organizacion', razón social, nombre comercial o
    dominio oficial) o una afirmación específica por código citable AF-NNNN.
    Devuelve todas las versiones, incluidas las históricas, con codigo_afirmacion
    (AF-NNNN), fuente y fechas.
    """
    normalized_code = codigo.strip()
    if not normalized_code:
        return {"mensaje": "Indica el código de un cargo, persona, organización o AF-NNNN."}

    af_match = re.fullmatch(r"AF-([0-9]+)", normalized_code, re.IGNORECASE)
    if af_match:
        afirmacion_id = int(af_match.group(1))
        rows = _select_rows(
            """
            SELECT a.afirmacion_id, a.sujeto_tipo, a.sujeto, a.atributo, a.valor,
                   a.estado_evidencia, a.estado_vigencia, a.version, a.es_historico,
                   f.codigo AS fuente_codigo, f.enlace AS fuente_enlace,
                   f.fecha_dato, f.fecha_consulta
            FROM afirmacion a
            INNER JOIN fuente f ON f.fuente_id = a.fuente_id
            WHERE a.afirmacion_id = %s
            LIMIT 1
            """,
            (afirmacion_id,),
        )
        if not rows:
            return {
                "codigo": _format_af_code(afirmacion_id),
                "mensaje": f"No existe una afirmación con el código «{_format_af_code(afirmacion_id)}».",
                "afirmaciones": [],
            }
        row = rows[0]
        return {
            "codigo": _format_af_code(afirmacion_id),
            "tipo_sujeto": row["sujeto_tipo"] or "legado",
            "sujeto": row["sujeto"],
            "afirmaciones": [_serialize_claim_row(row)],
        }

    cargo_rows: list[dict[str, Any]] = []
    cargo_prefix_match = re.fullmatch(r"CARGO:([0-9]+)", normalized_code, re.IGNORECASE)
    if cargo_prefix_match:
        cargo_rows = _select_rows(
            "SELECT cargo_id, codigo FROM cargo WHERE cargo_id = %s LIMIT 1",
            (int(cargo_prefix_match.group(1)),),
        )
    else:
        cargo_rows = _select_rows(
            "SELECT cargo_id, codigo FROM cargo WHERE codigo = %s LIMIT 1",
            (normalized_code,),
        )

    if cargo_rows:
        subject_type = "cargo"
        subject_id = int(cargo_rows[0]["cargo_id"])
        legacy_subject = cargo_rows[0]["codigo"] or f"CARGO:{subject_id}"
        claims_query = """
            SELECT a.afirmacion_id, a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia,
                   a.version, a.es_historico, f.codigo AS fuente_codigo,
                   f.enlace AS fuente_enlace, f.fecha_dato, f.fecha_consulta
            FROM afirmacion a
            INNER JOIN fuente f ON f.fuente_id = a.fuente_id
            WHERE (a.sujeto_tipo = 'cargo' AND a.sujeto_cargo_id = %s)
               OR (a.sujeto_tipo IS NULL AND a.sujeto = %s)
            ORDER BY a.atributo, a.clave_logica, a.version, a.afirmacion_id
        """
        claim_parameters: tuple[Any, ...] = (subject_id, legacy_subject)
    else:
        person_rows = _select_rows(
            "SELECT persona_id FROM persona WHERE identificador = %s LIMIT 1",
            (normalized_code,),
        )
        if person_rows:
            subject_type = "persona"
            subject_id = int(person_rows[0]["persona_id"])
            claims_query = """
                SELECT a.afirmacion_id, a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia,
                       a.version, a.es_historico, f.codigo AS fuente_codigo,
                       f.enlace AS fuente_enlace, f.fecha_dato, f.fecha_consulta
                FROM afirmacion a
                INNER JOIN fuente f ON f.fuente_id = a.fuente_id
                WHERE (a.sujeto_tipo = 'persona' AND a.sujeto_persona_id = %s)
                   OR (a.sujeto_tipo IS NULL AND a.sujeto = %s)
                ORDER BY a.atributo, a.clave_logica, a.version, a.afirmacion_id
            """
            claim_parameters = (subject_id, normalized_code)
        else:
            org_rows: list[dict[str, Any]] = []
            org_prefix_match = re.fullmatch(r"ORG:([0-9]+)", normalized_code, re.IGNORECASE)
            if org_prefix_match:
                org_rows = _select_rows(
                    "SELECT organizacion_id, razon_social FROM organizacion WHERE organizacion_id = %s LIMIT 1",
                    (int(org_prefix_match.group(1)),),
                )
            elif normalized_code.casefold() in {"organizacion", "organización"}:
                org_rows = _select_rows(
                    """
                    SELECT o.organizacion_id, o.razon_social
                    FROM expediente e
                    INNER JOIN organizacion o ON o.organizacion_id = e.organizacion_id
                    ORDER BY e.expediente_id
                    LIMIT 1
                    """
                )
                if not org_rows:
                    org_rows = _select_rows(
                        "SELECT organizacion_id, razon_social FROM organizacion ORDER BY organizacion_id LIMIT 1"
                    )
            else:
                org_rows = _select_rows(
                    """
                    SELECT organizacion_id, razon_social
                    FROM organizacion
                    WHERE LOWER(razon_social) = LOWER(%s)
                       OR LOWER(nombre_comercial) = LOWER(%s)
                       OR LOWER(COALESCE(dominio_oficial, '')) = LOWER(%s)
                    LIMIT 1
                    """,
                    (normalized_code, normalized_code, normalized_code),
                )

            if not org_rows:
                return {
                    "codigo": normalized_code,
                    "mensaje": (
                        f"No existe un cargo, persona, organización ni afirmación con el código «{normalized_code}»."
                    ),
                    "afirmaciones": [],
                }

            subject_type = "organizacion"
            subject_id = int(org_rows[0]["organizacion_id"])
            razon_social = str(org_rows[0]["razon_social"])
            claims_query = """
                SELECT a.afirmacion_id, a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia,
                       a.version, a.es_historico, f.codigo AS fuente_codigo,
                       f.enlace AS fuente_enlace, f.fecha_dato, f.fecha_consulta
                FROM afirmacion a
                INNER JOIN fuente f ON f.fuente_id = a.fuente_id
                WHERE (a.sujeto_tipo = 'organizacion' AND a.sujeto_organizacion_id = %s)
                   OR (a.sujeto_tipo IS NULL AND a.sujeto = %s)
                ORDER BY a.atributo, a.clave_logica, a.version, a.afirmacion_id
            """
            claim_parameters = (subject_id, razon_social)

    rows = _select_rows(claims_query, claim_parameters)
    claims = [_serialize_claim_row(row) for row in rows]

    result: dict[str, Any] = {
        "codigo": normalized_code,
        "tipo_sujeto": subject_type,
        "afirmaciones": claims,
    }
    if not claims:
        result["mensaje"] = "El sujeto existe, pero todavía no tiene afirmaciones registradas."
    return result


def _evaluar_estado_celda(celda: dict[str, Any], afirmaciones_celda: list[dict[str, Any]]) -> tuple[str, str]:
    if str(celda["aplicabilidad"]) == "No aplica":
        return (
            "No aplica",
            "La celda está marcada como no aplicable en la ficha del expediente; no genera vacío.",
        )

    if not afirmaciones_celda:
        return (
            "Sin evidencia",
            "Ninguna afirmación vigente apunta a un cargo de esta familia y nivel.",
        )

    solo_sugerida_estados = {"Sugerido por PREVERIX", "Pendiente o en conflicto"}
    tiene_confirmada_vigente = False
    tiene_confirmada_sin_vigencia = False
    tiene_validada_usuario = False
    tiene_tercero_o_profesional = False
    todas_sugeridas_o_pendientes = True

    for afirmacion in afirmaciones_celda:
        evidencia = str(afirmacion["estado_evidencia"])
        vigencia = str(afirmacion["estado_vigencia"])

        if evidencia not in solo_sugerida_estados:
            todas_sugeridas_o_pendientes = False

        if evidencia in {"Confirmado por el cliente", "Corroborado por fuentes independientes"}:
            if vigencia == "vigente con evidencia":
                tiene_confirmada_vigente = True
            else:
                tiene_confirmada_sin_vigencia = True
        elif evidencia == "Validado por el usuario":
            tiene_validada_usuario = True
        elif evidencia in {"Declarado por el profesional", "Reportado por tercero"}:
            tiene_tercero_o_profesional = True

    if tiene_confirmada_vigente:
        return (
            "Con evidencia del cliente",
            "Existe al menos una afirmación confirmada por el cliente o corroborada por fuentes independientes con vigencia activa.",
        )

    if todas_sugeridas_o_pendientes:
        return (
            "Solo sugerida",
            "Todas las afirmaciones vigentes de la celda están en «Sugerido por PREVERIX» o «Pendiente o en conflicto».",
        )

    razones_parcial: list[str] = []
    if tiene_tercero_o_profesional:
        razones_parcial.append("declarada por profesional o reportada por tercero")
    if tiene_confirmada_sin_vigencia:
        razones_parcial.append("confirmada o corroborada pero con vigencia pendiente (Decisión A)")
    if tiene_validada_usuario:
        razones_parcial.append("validada únicamente por el usuario (Decisión B)")

    return (
        "Evidencia parcial",
        "La celda tiene evidencia " + "; ".join(razones_parcial) + ", sin confirmación vigente del cliente.",
    )


def _tarea_correctiva(familia: str, nivel: str, estado: str) -> str | None:
    if estado in {"No aplica", "Con evidencia del cliente"}:
        return None
    tarea = BASE_TAREA_POR_ESTADO.get(estado, "Agregar una fuente oficial con fecha de consulta.")
    consulta = CONSULTAS_CRITICAS_D0.get((familia, nivel))
    if consulta:
        tarea += " Consultas bilingües D0: " + consulta
    return tarea


def _detectar_conflictos(afirmaciones: list[dict[str, Any]]) -> list[dict[str, Any]]:
    conflictos: list[dict[str, Any]] = []
    por_sujeto_atributo: dict[str, list[dict[str, Any]]] = {}

    for afirmacion in afirmaciones:
        if afirmacion["sujeto_tipo"] is not None:
            sujeto_id = (
                afirmacion["sujeto_organizacion_id"]
                if afirmacion["sujeto_organizacion_id"] is not None
                else (
                    afirmacion["sujeto_cargo_id"]
                    if afirmacion["sujeto_cargo_id"] is not None
                    else afirmacion["sujeto_persona_id"]
                )
            )
            sujeto_key = f"{afirmacion['sujeto_tipo']}:{sujeto_id}"
        else:
            sujeto_key = f"legado:{afirmacion['sujeto']}"
        grupo_key = f"{sujeto_key}|{afirmacion['atributo']}"
        por_sujeto_atributo.setdefault(grupo_key, []).append(afirmacion)

        if str(afirmacion["estado_evidencia"]) == "Pendiente o en conflicto":
            codigo_af = str(afirmacion["codigo_afirmacion"])
            conflictos.append(
                {
                    "tipo": "pendiente_o_en_conflicto",
                    "codigo_afirmacion": codigo_af,
                    "sujeto": str(afirmacion["sujeto"]),
                    "atributo": str(afirmacion["atributo"]),
                    "motivo": "Afirmación marcada como «Pendiente o en conflicto» que requiere verificación.",
                    "tarea_correctiva": (
                        f"Contrastar {codigo_af} con una fuente oficial o fuente independiente válida."
                    ),
                }
            )

    for grupo in por_sujeto_atributo.values():
        oficiales = [
            item
            for item in grupo
            if item["estado_evidencia"]
            in {"Confirmado por el cliente", "Corroborado por fuentes independientes"}
        ]
        usuarios = [
            item for item in grupo if item["estado_evidencia"] == "Validado por el usuario"
        ]
        if oficiales and usuarios:
            for item_usuario in usuarios:
                valor_usuario = _normalize_text(str(item_usuario["valor"]))
                for item_oficial in oficiales:
                    valor_oficial = _normalize_text(str(item_oficial["valor"]))
                    if valor_usuario != valor_oficial:
                        cod_u = str(item_usuario["codigo_afirmacion"])
                        cod_o = str(item_oficial["codigo_afirmacion"])
                        conflictos.append(
                            {
                                "tipo": "contradiccion_usuario_oficial",
                                "codigo_afirmacion": f"{cod_u} vs {cod_o}",
                                "sujeto": str(item_oficial["sujeto"]),
                                "atributo": str(item_oficial["atributo"]),
                                "motivo": (
                                    f"La validación del usuario ({cod_u}) contradice la fuente oficial ({cod_o}); "
                                    "prevalece la fuente oficial en el reporte público (R-19)."
                                ),
                                "tarea_correctiva": (
                                    "Revisar ambas versiones sin sobrescribir la fuente oficial ni ocultar el testimonio del usuario."
                                ),
                            }
                        )

    return conflictos


def _evaluar_umbral_r01(
    celdas_evaluadas: list[dict[str, Any]],
    afirmaciones: list[dict[str, Any]],
) -> dict[str, Any]:
    canal_oficial_activo = False
    cargo_alta_confirmado = False

    for afirmacion in afirmaciones:
        if not afirmacion.get("fecha_consulta"):
            continue
        es_organizacion = afirmacion["sujeto_tipo"] == "organizacion" or (
            afirmacion["sujeto_tipo"] is None
            and afirmacion["sujeto_organizacion_id"] is None
            and afirmacion["sujeto_cargo_id"] is None
            and afirmacion["sujeto_persona_id"] is None
        )
        if (
            es_organizacion
            and str(afirmacion["atributo"]) == "canal"
            and str(afirmacion["estado_evidencia"])
            in {"Confirmado por el cliente", "Corroborado por fuentes independientes"}
            and str(afirmacion["estado_vigencia"]) == "vigente con evidencia"
        ):
            canal_oficial_activo = True
            break

    for celda in celdas_evaluadas:
        prioridad = str(celda.get("prioridad") or "")
        if prioridad.casefold().startswith("alta") and str(celda["estado"]) == "Con evidencia del cliente":
            cargo_alta_confirmado = True
            break

    habilitado = canal_oficial_activo or cargo_alta_confirmado
    if habilitado:
        motivo = (
            "Umbral R00 -> R01 habilitado: existe al menos un canal oficial activo o un cargo de "
            "prioridad Alta con confirmación vigente."
        )
    else:
        motivo = (
            "R00 sigue activo: falta al menos un canal oficial de proveedores activo o un cargo de "
            "prioridad Alta confirmado/corroborado con vigencia activa."
        )

    return {
        "habilitado": habilitado,
        "canal_oficial_activo": canal_oficial_activo,
        "cargo_alta_confirmado": cargo_alta_confirmado,
        "motivo": motivo,
    }


@server.tool()
def ver_vacios(expediente_id: int | None = None) -> dict[str, Any]:
    """Ejecuta el auditor determinista de vacíos de la matriz 3 × 3 en solo lectura.

    Usa esta herramienta cuando el usuario pregunte por el estado de las nueve
    celdas (familia × nivel), vacíos pendientes, tareas correctivas (incluidas
    consultas bilingües D0), conflictos, cargos sin clasificar o si ya se
    cumple el umbral R00 -> R01. Aplica exactamente las mismas reglas que
    app/auditor/auditor.php.
    """
    if expediente_id is not None and expediente_id < 1:
        return {"error": "El parámetro expediente_id debe ser un entero positivo."}

    if expediente_id is None:
        exp_rows = _select_rows(
            """
            SELECT e.expediente_id, e.organizacion_id, o.razon_social, o.nombre_comercial, o.dominio_oficial
            FROM expediente e
            INNER JOIN organizacion o ON o.organizacion_id = e.organizacion_id
            ORDER BY e.expediente_id
            LIMIT 1
            """
        )
    else:
        exp_rows = _select_rows(
            """
            SELECT e.expediente_id, e.organizacion_id, o.razon_social, o.nombre_comercial, o.dominio_oficial
            FROM expediente e
            INNER JOIN organizacion o ON o.organizacion_id = e.organizacion_id
            WHERE e.expediente_id = %s
            LIMIT 1
            """,
            (expediente_id,),
        )

    if not exp_rows:
        return {"error": "No se encontró el expediente solicitado."}

    expediente = exp_rows[0]
    id_expediente = int(expediente["expediente_id"])
    id_organizacion = int(expediente["organizacion_id"])

    celdas = _select_rows(
        """
        SELECT celda_id, expediente_id, familia, nivel, aplicabilidad, prioridad, estado_investigacion
        FROM celda_matriz
        WHERE expediente_id = %s
        ORDER BY FIELD(familia, 'Compras de bienes', 'Contratos', 'Materiales y almacenes'),
                 FIELD(nivel, 'Gerencia', 'Jefatura/Superintendencia', 'Profesional'),
                 celda_id
        """,
        (id_expediente,),
    )
    cargos = _select_rows(
        """
        SELECT c.cargo_id, c.organizacion_id, c.codigo, c.es_simulada, c.titulo_original,
               c.idioma, c.traduccion, c.familia_funcional, c.nivel,
               EXISTS (
                   SELECT 1
                   FROM vinculo v
                   WHERE v.cargo_id = c.cargo_id AND v.estado = 'vigente'
               ) AS tiene_titular
        FROM cargo c
        WHERE c.organizacion_id = %s
        ORDER BY c.titulo_original, c.cargo_id
        """,
        (id_organizacion,),
    )
    afirmaciones = _select_rows(
        """
        SELECT a.afirmacion_id, a.organizacion_id, a.fuente_id, a.sujeto_tipo,
               a.sujeto_organizacion_id, a.sujeto_cargo_id, a.sujeto_persona_id,
               a.sujeto, a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia,
               f.codigo AS fuente_codigo, f.fecha_consulta, f.fecha_dato
        FROM afirmacion a
        INNER JOIN fuente f ON f.fuente_id = a.fuente_id
        WHERE a.organizacion_id = %s
          AND a.es_historico = 0
          AND a.estado_vigencia <> 'histórico'
        ORDER BY a.afirmacion_id
        """,
        (id_organizacion,),
    )

    for afirmacion in afirmaciones:
        afirmacion["afirmacion_id"] = int(afirmacion["afirmacion_id"])
        afirmacion["codigo_afirmacion"] = _format_af_code(afirmacion["afirmacion_id"])

    cargos_por_id: dict[int, dict[str, Any]] = {}
    cargos_por_sujeto_legado: dict[str, int] = {}
    for cargo in cargos:
        cid = int(cargo["cargo_id"])
        clave_legada = cargo["codigo"] if cargo["codigo"] else f"CARGO:{cid}"
        cargos_por_sujeto_legado[clave_legada] = cid
        cargos_por_id[cid] = {
            "cargo_id": cid,
            "codigo": cargo["codigo"],
            "es_simulada": bool(cargo["es_simulada"]),
            "titulo_original": str(cargo["titulo_original"]),
            "idioma": str(cargo["idioma"]),
            "traduccion": cargo["traduccion"],
            "familia_funcional": cargo["familia_funcional"],
            "nivel": cargo["nivel"],
            "tiene_titular": bool(cargo["tiene_titular"]),
            "afirmaciones": [],
        }

    for afirmacion in afirmaciones:
        if not afirmacion.get("fecha_consulta"):
            continue
        cid: int | None = None
        if afirmacion["sujeto_tipo"] == "cargo" and afirmacion["sujeto_cargo_id"] is not None:
            cid = int(afirmacion["sujeto_cargo_id"])
        elif afirmacion["sujeto_tipo"] is None and afirmacion["sujeto"] in cargos_por_sujeto_legado:
            cid = cargos_por_sujeto_legado[str(afirmacion["sujeto"])]
        if cid is None or cid not in cargos_por_id:
            continue
        cargos_por_id[cid]["afirmaciones"].append(
            {
                "afirmacion_id": afirmacion["afirmacion_id"],
                "codigo_afirmacion": afirmacion["codigo_afirmacion"],
                "atributo": str(afirmacion["atributo"]),
                "valor": str(afirmacion["valor"]),
                "estado_evidencia": str(afirmacion["estado_evidencia"]),
                "estado_vigencia": str(afirmacion["estado_vigencia"]),
                "fecha_consulta": _iso_or_str(afirmacion["fecha_consulta"]),
                "fecha_dato": _iso_or_str(afirmacion["fecha_dato"]),
                "fuente_id": int(afirmacion["fuente_id"]),
                "fuente_codigo": afirmacion["fuente_codigo"],
            }
        )

    cargos_sin_clasificar: list[dict[str, Any]] = []
    for cargo in cargos_por_id.values():
        fam_ok = cargo["familia_funcional"] in FAMILIAS_VALIDAS
        niv_ok = cargo["nivel"] in NIVELES_VALIDOS
        if not fam_ok or not niv_ok:
            faltantes: list[str] = []
            if not fam_ok:
                faltantes.append("familia funcional")
            if not niv_ok:
                faltantes.append("nivel")
            item = dict(cargo)
            item["motivo"] = (
                "Cargo sin " + " ni ".join(faltantes) + "; no puede asignarse a una celda de la matriz."
            )
            item["tarea_correctiva"] = (
                "Clasificar " + " y ".join(faltantes) + " del cargo a partir de fuentes verificables."
            )
            cargos_sin_clasificar.append(item)

    celdas_evaluadas: list[dict[str, Any]] = []
    vacios: list[dict[str, Any]] = []

    for celda in celdas:
        familia = str(celda["familia"])
        nivel = str(celda["nivel"])
        cargos_celda = [
            c
            for c in cargos_por_id.values()
            if c["familia_funcional"] == familia and c["nivel"] == nivel
        ]
        afirmaciones_celda = [af for c in cargos_celda for af in c["afirmaciones"]]

        estado, motivo = _evaluar_estado_celda(celda, afirmaciones_celda)
        tarea_correctiva = _tarea_correctiva(familia, nivel, estado)

        celda_res = {
            "celda_id": int(celda["celda_id"]),
            "familia": familia,
            "nivel": nivel,
            "aplicabilidad": str(celda["aplicabilidad"]),
            "prioridad": celda["prioridad"],
            "estado": estado,
            "total_cargos": len(cargos_celda),
            "total_afirmaciones": len(afirmaciones_celda),
            "motivo": motivo,
            "tarea_correctiva": tarea_correctiva,
            "cargos": cargos_celda,
        }
        celdas_evaluadas.append(celda_res)

        if tarea_correctiva is not None:
            vacios.append(
                {
                    "familia": familia,
                    "nivel": nivel,
                    "aplicabilidad": str(celda["aplicabilidad"]),
                    "prioridad": celda["prioridad"],
                    "estado": estado,
                    "total_cargos": len(cargos_celda),
                    "total_afirmaciones": len(afirmaciones_celda),
                    "motivo": motivo,
                    "tarea_correctiva": tarea_correctiva,
                }
            )

    total_vacios = len(vacios)
    conflictos = _detectar_conflictos(afirmaciones)
    umbral_r01 = _evaluar_umbral_r01(celdas_evaluadas, afirmaciones)

    resultado: dict[str, Any] = {
        "expediente_id": id_expediente,
        "organizacion": {
            "organizacion_id": id_organizacion,
            "razon_social": str(expediente["razon_social"]),
            "nombre_comercial": str(expediente["nombre_comercial"]),
            "dominio_oficial": expediente["dominio_oficial"],
        },
        "celdas": celdas_evaluadas,
        "vacios": vacios,
        "total_vacios": total_vacios,
        "conflictos": conflictos,
        "cargos_sin_clasificar": cargos_sin_clasificar,
        "umbral_r01": umbral_r01,
        "cobertura": "no exhaustiva",
        "aviso": "resultado no exhaustivo",
    }
    if total_vacios == 0:
        resultado["frase_cierre"] = FRASE_CIERRE
    return resultado


@server.tool()
def ver_expediente(expediente_id: int | None = None) -> dict[str, Any]:
    """Consulta la ficha del expediente junto con organización, sedes, acciones y último plan R01.

    Usa esta herramienta para conocer el cliente objetivo, país, sector,
    oferta, ruta activa (R00/R01), objetivo, decisiones de ejecución
    (profundidad, modo, formato_entrega), sus sedes registradas, todas las
    acciones del expediente y el resumen del último plan R01 aceptado.
    """
    if expediente_id is not None and expediente_id < 1:
        return {"error": "El parámetro expediente_id debe ser un entero positivo."}

    if expediente_id is None:
        exp_rows = _select_rows(
            """
            SELECT e.expediente_id, e.organizacion_id, e.pais, e.sector, e.oferta,
                   e.ruta_activa, e.hito_exito, e.profundidad, e.modo, e.formato_entrega,
                   o.razon_social, o.nombre_comercial, o.alias_es, o.alias_en, o.dominio_oficial
            FROM expediente e
            INNER JOIN organizacion o ON o.organizacion_id = e.organizacion_id
            ORDER BY e.expediente_id
            LIMIT 1
            """
        )
    else:
        exp_rows = _select_rows(
            """
            SELECT e.expediente_id, e.organizacion_id, e.pais, e.sector, e.oferta,
                   e.ruta_activa, e.hito_exito, e.profundidad, e.modo, e.formato_entrega,
                   o.razon_social, o.nombre_comercial, o.alias_es, o.alias_en, o.dominio_oficial
            FROM expediente e
            INNER JOIN organizacion o ON o.organizacion_id = e.organizacion_id
            WHERE e.expediente_id = %s
            LIMIT 1
            """,
            (expediente_id,),
        )

    if not exp_rows:
        return {"error": "No se encontró el expediente solicitado."}

    row = exp_rows[0]
    id_expediente = int(row["expediente_id"])
    id_organizacion = int(row["organizacion_id"])

    sedes = _select_rows(
        """
        SELECT sede_id, codigo, es_simulada, nombre, pais, es_operacion, fuente_id
        FROM sede
        WHERE organizacion_id = %s
        ORDER BY sede_id
        """,
        (id_organizacion,),
    )
    acciones = _select_rows(
        """
        SELECT accion_id, plan_id, paso, responsable, fecha, canal, estado
        FROM accion
        WHERE expediente_id = %s
        ORDER BY accion_id
        """,
        (id_expediente,),
    )
    planes = _select_rows(
        """
        SELECT plan_id, resultado, creado_en, plan_json
        FROM plan_r01
        WHERE expediente_id = %s
        ORDER BY creado_en DESC, plan_id DESC
        LIMIT 1
        """,
        (id_expediente,),
    )

    ultimo_plan: dict[str, Any] | None = None
    if planes:
        plan_row = planes[0]
        resumen_json: dict[str, Any] = {}
        try:
            parsed = json.loads(str(plan_row["plan_json"]))
            if isinstance(parsed, dict):
                resumen_json = {
                    "plan": parsed.get("plan"),
                    "total_pasos": len(parsed.get("pasos", []))
                    if isinstance(parsed.get("pasos"), list)
                    else 0,
                    "advertencias": parsed.get("advertencias", []),
                }
        except (TypeError, ValueError):
            resumen_json = {}

        ultimo_plan = {
            "plan_id": int(plan_row["plan_id"]),
            "resultado": str(plan_row["resultado"]),
            "creado_en": _iso_or_str(plan_row["creado_en"]),
            **resumen_json,
        }

    return {
        "expediente": {
            "expediente_id": id_expediente,
            "pais": str(row["pais"]),
            "sector": str(row["sector"]),
            "oferta": str(row["oferta"]),
            "ruta_activa": str(row["ruta_activa"]),
            "objetivo": str(row["hito_exito"]),
            "profundidad": str(row["profundidad"]),
            "modo": str(row["modo"]),
            "formato_entrega": str(row["formato_entrega"]),
        },
        "organizacion": {
            "organizacion_id": id_organizacion,
            "razon_social": str(row["razon_social"]),
            "nombre_comercial": str(row["nombre_comercial"]),
            "alias_es": str(row["alias_es"]),
            "alias_en": str(row["alias_en"]),
            "dominio_oficial": row["dominio_oficial"],
        },
        "sedes": [
            {
                "sede_id": int(s["sede_id"]),
                "codigo": s["codigo"],
                "es_simulada": bool(s["es_simulada"]) if s["es_simulada"] is not None else None,
                "nombre": str(s["nombre"]),
                "pais": str(s["pais"]),
                "es_operacion": bool(s["es_operacion"]),
                "fuente_id": int(s["fuente_id"]) if s["fuente_id"] is not None else None,
            }
            for s in sedes
        ],
        "acciones": [
            {
                "accion_id": int(a["accion_id"]),
                "plan_id": int(a["plan_id"]) if a["plan_id"] is not None else None,
                "paso": str(a["paso"]),
                "responsable": a["responsable"],
                "fecha": _iso_or_str(a["fecha"]),
                "canal": a["canal"],
                "estado": str(a["estado"]),
            }
            for a in acciones
        ],
        "ultimo_plan_r01": ultimo_plan,
    }


def _run_test_mode() -> None:
    results: dict[str, Any] = {}
    for name, operation in (
        (
            "buscar_cargos",
            lambda: buscar_cargos(
                familia="Contratos",
                nivel="Jefatura/Superintendencia",
                solo_sin_titular=True,
            ),
        ),
        ("ver_afirmaciones_cargo", lambda: ver_afirmaciones("DEMO-CARGO-10")),
        ("ver_afirmaciones_organizacion", lambda: ver_afirmaciones("Minera Las Bambas S.A.")),
        ("ver_vacios", lambda: ver_vacios()),
        ("ver_expediente", lambda: ver_expediente()),
    ):
        try:
            results[name] = operation()
        except RuntimeError as error:
            results[name] = {"error": str(error)}

    print(json.dumps(results, ensure_ascii=False, indent=2))
    vacios_res = results.get("ver_vacios", {})
    if isinstance(vacios_res, dict) and isinstance(vacios_res.get("celdas"), list):
        print("\nResumen ver_vacios (9 celdas):")
        for celda in vacios_res["celdas"]:
            print(
                f"{celda['familia']} | {celda['nivel']} => {celda['estado']} "
                f"(cargos={celda['total_cargos']}, afirmaciones={celda['total_afirmaciones']})"
            )


def main() -> int:
    logging.basicConfig(
        level=logging.INFO,
        stream=sys.stderr,
        format="%(levelname)s %(name)s: %(message)s",
    )
    parser = argparse.ArgumentParser(description="Servidor MCP PREVERIX de solo lectura.")
    parser.add_argument(
        "--probar",
        action="store_true",
        help="Ejecuta las cuatro herramientas de ejemplo sin iniciar el protocolo MCP.",
    )
    arguments = parser.parse_args()

    global _database_config
    try:
        _database_config = _load_database_config()
    except RuntimeError as error:
        LOGGER.error("%s", error)
        return 2

    if arguments.probar:
        _run_test_mode()
    else:
        server.run(transport="stdio")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
