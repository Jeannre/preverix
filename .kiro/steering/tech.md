---
inclusion: always
---

# Stack obligatorio

Este stack está **fijado por el reto**. No se proponen, comparan ni introducen otras tecnologías (ni React, Vue, Angular, Node/Express, Laravel, PostgreSQL, MongoDB, Firebase, LangChain, etc.).

| Capa | Tecnología | Notas de uso |
|---|---|---|
| Aplicación web | **PHP 8 + MySQL sobre XAMPP** (Apache + MariaDB/MySQL); **HTML, CSS y JavaScript sin frameworks** | PHP puro con PDO y consultas preparadas. JS nativo (`fetch`). Sin Composer obligatorio, sin Bootstrap, sin jQuery. |
| Inteligencia artificial | **API de Gemini** con **salida estructurada en JSON** (`responseMimeType: application/json` + `responseSchema`) | Modelo configurable en `.env` (`GEMINI_MODEL`). Toda respuesta se valida contra el esquema antes de usarse. |
| Acceso del agente a los datos | **Servidor MCP en Python, de solo lectura** | Conecta a MySQL con un usuario que solo tiene `SELECT`. No expone herramientas de escritura. |
| Orquestación | **n8n** | Orquesta el auditor y el agente estratega; escribe resultados únicamente a través de la API PHP. |
| Versiones y diagramas | **GitHub**; diagramas en **Mermaid** dentro de los `.md` | Nunca diagramas pegados como imagen. |

## Reglas técnicas

- Las claves (`GEMINI_API_KEY`, credenciales de MySQL) viven en `.env`, que está en `.gitignore`. Se versiona solo `.env.example`.
- Las escrituras en la base pasan siempre por la capa PHP (`app/api/`), que valida los invariantes; la base también los hace cumplir con restricciones y disparadores (ver ADR-001).
- Codificación `utf8mb4` / `utf8mb4_unicode_ci` en toda la base (títulos en español e inglés).
- Fechas en formato `DATE` (`AAAA-MM-DD`); marcas de tiempo en `DATETIME`.
- Pruebas: scripts PHP de prueba en `tests/` y pruebas `pytest` para el servidor MCP.
