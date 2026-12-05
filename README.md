# PREVERIX · Jean Ramos Encalada

> «Mejor prever que corregir». Especificación del PMV · Reto PREVERIX · Día 2 · Inteligencia Artificial · UNDC 2026-II

## Autor

| Participante | Responsable de |
|---|---|
| Jean Ramos Encalada | Todos los archivos: steering, `requirements.md`, `design.md`, `tasks.md`, ADR, `validacion.md` y D0 |

## El PMV en cinco líneas

1. PREVERIX ayuda a un proveedor de FRP/PRFV (rejillas, plataformas, tuberías) a entrar a Minera Las Bambas, un cliente al que nunca le ha vendido.
2. Convierte la oferta y el cliente en un expediente vivo: ficha, matriz de investigación familia × nivel y base de evidencias.
3. Cada dato es una afirmación con fuente, fecha de consulta, estado de evidencia y vigencia; cargo, persona y vínculo están separados y nada se sobrescribe.
4. Un extractor con Gemini propone afirmaciones desde el texto de una fuente; un auditor lista los vacíos sin declarar nunca cobertura total.
5. Un agente estratega, que lee la base mediante un servidor MCP de solo lectura, propone el plan R01 hasta la primera RFQ recibida por vía oficial.

**Stack:** PHP + MySQL (XAMPP), HTML/CSS/JS sin frameworks · API de Gemini (JSON estructurado) · servidor MCP en Python (solo lectura) · n8n · GitHub + Mermaid.

## Documentos

| Documento | Enlace |
|---|---|
| Steering: producto | [.kiro/steering/product.md](.kiro/steering/product.md) |
| Steering: tecnología | [.kiro/steering/tech.md](.kiro/steering/tech.md) |
| Steering: estructura | [.kiro/steering/structure.md](.kiro/steering/structure.md) |
| Steering: reglas e invariantes | [.kiro/steering/reglas-preverix.md](.kiro/steering/reglas-preverix.md) |
| Requisitos | [.kiro/specs/preverix-pmv/requirements.md](.kiro/specs/preverix-pmv/requirements.md) |
| Diseño | [.kiro/specs/preverix-pmv/design.md](.kiro/specs/preverix-pmv/design.md) |
| Tareas | [.kiro/specs/preverix-pmv/tasks.md](.kiro/specs/preverix-pmv/tasks.md) |
| D0 corregido | [docs/D0.pdf](docs/D0.pdf) |
| Validación | [docs/validacion.md](docs/validacion.md) |
| ADR-001 · Dónde se hace cumplir INV-1 | [docs/adr/ADR-001-donde-se-hace-cumplir-inv1.md](docs/adr/ADR-001-donde-se-hace-cumplir-inv1.md) |
| ADR-002 · MCP de solo lectura | [docs/adr/ADR-002-mcp-solo-lectura.md](docs/adr/ADR-002-mcp-solo-lectura.md) |

## Seguridad y datos

- Este repositorio **no contiene claves de API**. `.env` está en `.gitignore`.
- La organización es real y se documenta solo con fuentes oficiales; toda persona simulada usa el prefijo `DEMO-` (Ley N.° 29733).
