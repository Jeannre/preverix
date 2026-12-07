# /// script
# requires-python = ">=3.10,<3.14"
# dependencies = ["pymysql>=1.1"]
# ///
"""
Prueba E5 (segunda parte): intenta escribir con el usuario del servidor MCP.
Debe fallar por permisos (error 1142: INSERT/UPDATE/DELETE command denied).

    uv run --script mcp/prueba_insert.py
"""
import os
from pathlib import Path

import pymysql

for linea in (Path(__file__).resolve().parent / ".env").read_text(encoding="utf-8").splitlines():
    if "=" in linea and not linea.lstrip().startswith("#"):
        k, v = linea.split("=", 1)
        os.environ.setdefault(k.strip(), v.strip())

usuario = os.environ.get("MCP_DB_USER", "preverix_mcp")
cn = pymysql.connect(host=os.environ.get("MCP_DB_HOST", "127.0.0.1"), port=int(os.environ.get("MCP_DB_PORT", "3306")),
                     user=usuario, password=os.environ.get("MCP_DB_PASS", ""),
                     database=os.environ.get("MCP_DB_NAME", "preverix"), charset="utf8mb4")
print(f"Conectado como {usuario}.")
with cn.cursor() as cur:
    cur.execute("SHOW GRANTS")
    for (g,) in cur.fetchall():
        print("  ", g.split(" IDENTIFIED")[0])

sql = "INSERT INTO persona (codigo, nombre_mostrado, es_simulada) VALUES ('DEMO-999', 'DEMO Intruso MCP', 1)"
print("Intento:", sql)
try:
    with cn.cursor() as cur:
        cur.execute(sql)
    cn.rollback()  # aun si tuviera permiso, no se confirma nada
    print("INSERT: ¡SE EJECUTÓ! El usuario tiene permisos de escritura (se deshizo con ROLLBACK).")
except pymysql.err.OperationalError as e:
    print(f"INSERT rechazado por permisos → {e.args[0]}: {e.args[1]}")
cn.close()
