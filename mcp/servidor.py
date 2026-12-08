from __future__ import annotations

import argparse
import json
import logging
import re
import sys
from dataclasses import dataclass
from pathlib import Path
from typing import Any

import mysql.connector
from mcp.server.fastmcp import FastMCP


LOGGER = logging.getLogger("preverix-mcp")
PROJECT_ROOT = Path(__file__).resolve().parents[1]
ENV_FILE = PROJECT_ROOT / ".env"
server = FastMCP("preverix")


@dataclass(frozen=True)
class DatabaseConfig:
    host: str
    name: str
    user: str
    password: str


_database_config: DatabaseConfig | None = None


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
    que existe un vínculo vigente con una persona. El estado se toma de la
    afirmación vigente del atributo título, o indica que no existe esa afirmación.
    """
    family_filter = familia.strip() if familia and familia.strip() else None
    level_filter = nivel.strip() if nivel and nivel.strip() else None

    query = """
        SELECT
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
            COALESCE(
                (
                    SELECT a.estado_evidencia
                    FROM afirmacion a
                    WHERE (
                        (a.sujeto_tipo = 'cargo' AND a.sujeto_cargo_id = c.cargo_id)
                        OR (a.sujeto_tipo IS NULL AND a.sujeto = c.codigo)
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
    return [
        {
            "codigo": row["codigo"],
            "titulo_original": row["titulo_original"],
            "idioma": row["idioma"],
            "traduccion": row["traduccion"],
            "familia": row["familia"],
            "nivel": row["nivel"],
            "tiene_titular": bool(row["tiene_titular"]),
            "estado": row["estado"],
        }
        for row in rows
    ]


@server.tool()
def ver_afirmaciones(codigo: str) -> dict[str, Any]:
    """Consulta afirmaciones por código DEMO de cargo o persona.

    Usa esta herramienta cuando el usuario pida el detalle o la evidencia de
    un cargo o una persona identificada por código, por ejemplo DEMO-CARGO-10.
    Devuelve todas las versiones, incluidas las históricas, con su fuente y fechas.
    """
    normalized_code = codigo.strip()
    if not normalized_code:
        return {"mensaje": "Indica el código de un cargo o una persona."}

    cargo = _select_rows(
        "SELECT cargo_id FROM cargo WHERE codigo = %s LIMIT 1",
        (normalized_code,),
    )
    if cargo:
        subject_type = "cargo"
        subject_id = int(cargo[0]["cargo_id"])
        claims_query = """
            SELECT a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia,
                   a.version, a.es_historico, f.codigo AS fuente_codigo,
                   f.enlace AS fuente_enlace, f.fecha_dato, f.fecha_consulta
            FROM afirmacion a
            INNER JOIN fuente f ON f.fuente_id = a.fuente_id
            WHERE (a.sujeto_tipo = 'cargo' AND a.sujeto_cargo_id = %s)
               OR (a.sujeto_tipo IS NULL AND a.sujeto = %s)
            ORDER BY a.atributo, a.clave_logica, a.version, a.afirmacion_id
        """
        claim_parameters = (subject_id, normalized_code)
    else:
        person = _select_rows(
            "SELECT persona_id FROM persona WHERE identificador = %s LIMIT 1",
            (normalized_code,),
        )
        if not person:
            return {
                "codigo": normalized_code,
                "mensaje": f"No existe un cargo ni una persona con el código «{normalized_code}».",
                "afirmaciones": [],
            }
        subject_type = "persona"
        subject_id = int(person[0]["persona_id"])
        claims_query = """
            SELECT a.atributo, a.valor, a.estado_evidencia, a.estado_vigencia,
                   a.version, a.es_historico, f.codigo AS fuente_codigo,
                   f.enlace AS fuente_enlace, f.fecha_dato, f.fecha_consulta
            FROM afirmacion a
            INNER JOIN fuente f ON f.fuente_id = a.fuente_id
            WHERE (a.sujeto_tipo = 'persona' AND a.sujeto_persona_id = %s)
               OR (a.sujeto_tipo IS NULL AND a.sujeto = %s)
            ORDER BY a.atributo, a.clave_logica, a.version, a.afirmacion_id
        """
        claim_parameters = (subject_id, normalized_code)

    rows = _select_rows(claims_query, claim_parameters)
    claims = [
        {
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
            "fecha_consulta": row["fecha_consulta"].isoformat(),
        }
        for row in rows
    ]

    result: dict[str, Any] = {
        "codigo": normalized_code,
        "tipo_sujeto": subject_type,
        "afirmaciones": claims,
    }
    if not claims:
        result["mensaje"] = "El código existe, pero todavía no tiene afirmaciones registradas."
    return result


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
        ("ver_afirmaciones", lambda: ver_afirmaciones("DEMO-CARGO-10")),
    ):
        try:
            results[name] = operation()
        except RuntimeError as error:
            results[name] = {"error": str(error)}
    print(json.dumps(results, ensure_ascii=False, indent=2))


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
        help="Ejecuta ambas consultas de ejemplo sin iniciar el protocolo MCP.",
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
