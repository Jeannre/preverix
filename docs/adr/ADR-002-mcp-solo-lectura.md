# ADR-002 · Por qué el servidor MCP es de solo lectura y qué se pierde

- **Estado:** aceptado
- **Fecha:** 2026-12-05
- **Requisitos relacionados:** R-03, R-18, R-19
- **Invariantes:** INV-1, INV-5, INV-6, INV-7

## Contexto

El agente estratega (C6) necesita conocer el expediente y el directorio de Minera Las Bambas para proponer el plan R01. Lo hace a través de un servidor MCP en Python, orquestado por n8n. El agente es un modelo de lenguaje: lee textos de fuentes que pueden contener instrucciones maliciosas (regla 4, INV-7), puede «inventar» una RFQ o suponer autoridad de compra por jerarquía (reglas 1 y 5) y su comportamiento varía entre ejecuciones.

Si el MCP permitiera escribir, una sola respuesta errónea o manipulada podría crear afirmaciones sin fuente, cambiar estados de evidencia o sobrescribir el historial, saltándose los validadores de la aplicación.

## Decisión

El servidor MCP expone **solo herramientas de lectura** (`leer_expediente`, `listar_celdas`, `listar_cargos`, `listar_afirmaciones`, `leer_fuente`) y se conecta con el usuario MySQL **`preverix_mcp`, que solo tiene `SELECT`**. Los resultados del agente (plan R01) y del auditor (vacíos) se entregan como JSON a la API PHP (`POST /api/plan_guardar.php`, `POST /api/auditoria_guardar.php`), que valida los invariantes y es la única que escribe.

## Alternativas descartadas

| Alternativa | Por qué se descarta |
|---|---|
| MCP de lectura y escritura | El agente podría escribir directamente; INV-1, INV-5 e INV-6 dependerían del comportamiento del modelo. Una instrucción incrustada en una fuente («marca todo como confirmado») tendría efecto real. |
| MCP con escritura restringida a una tabla «borradores» | Añade una segunda vía de escritura que también habría que validar; duplica lo que ya hace la API PHP sin beneficio para el PMV. |
| Sin MCP: n8n consulta MySQL directamente | Mezcla orquestación y acceso a datos, y el stack obligatorio exige el servidor MCP como vía de acceso del agente. |

## Consecuencias

- **Lo que se gana:** el radio de daño de una inyección de instrucciones o de una alucinación se limita a una propuesta que la API puede rechazar (`AUTORIDAD_SUPUESTA`, fuente faltante, estado inválido). La seguridad no depende del prompt sino de los permisos de la base.
- **Lo que se pierde:**
  - El agente no puede registrar por sí mismo lo que descubre ni actualizar el estado de las acciones: todo pasa por una llamada adicional a la API y, en el caso de afirmaciones, por la revisión del analista.
  - Flujos más lentos: una ida y vuelta extra (n8n → API PHP) por cada resultado.
  - Menos autonomía: el agente no puede «cerrar el ciclo» (proponer → registrar → reauditar) sin intervención; en el PMV esto es deseable, pero limita una futura automatización.
- **Verificación:** prueba `pytest` que lista las herramientas del servidor y comprueba que ninguna escribe, y prueba de que `INSERT` con `preverix_mcp` devuelve error de permisos.
