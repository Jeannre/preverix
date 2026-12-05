---
inclusion: always
---

# Estructura del proyecto y convenciones

## Carpetas

```
preverix-jeanramosencalada/
├─ README.md
├─ .gitignore
├─ .env.example            # plantilla sin valores reales
├─ .kiro/
│  ├─ steering/            # product, tech, structure, reglas-preverix
│  └─ specs/preverix-pmv/  # requirements, design, tasks
├─ docs/                   # D0.pdf, validacion.md, adr/
├─ db/
│  ├─ schema.sql           # tablas, restricciones, disparadores
│  ├─ seed_catalogos.sql   # familias, niveles, estados
│  └─ seed_demo.sql        # datos de demostración (personas DEMO-)
├─ app/                    # aplicación web PHP (DocumentRoot en XAMPP)
│  ├─ index.php
│  ├─ config/              # conexión PDO, lectura de .env
│  ├─ lib/                 # validadores de invariantes, cliente Gemini
│  ├─ api/                 # endpoints JSON (únicos puntos de escritura)
│  ├─ pages/               # pantallas P01…P10
│  ├─ prompts/             # instrucciones versionadas del extractor
│  └─ assets/              # css/, js/ (sin frameworks)
├─ mcp/                    # servidor MCP en Python (solo lectura)
│  ├─ server.py
│  ├─ tools/
│  └─ tests/
├─ n8n/                    # flujos exportados en JSON
└─ tests/                  # pruebas PHP
```

## Convenciones de nombres

| Elemento | Convención | Ejemplo |
|---|---|---|
| Archivos PHP | `snake_case.php` | `afirmacion_guardar.php` |
| Archivos JS/CSS | `kebab-case` | `directorio-filtros.js` |
| Archivos Python | `snake_case.py` | `listar_cargos.py` |
| Tablas | singular, `snake_case`, en español, sin tildes | `afirmacion`, `celda_matriz` |
| Clave primaria | `id` (`INT UNSIGNED AUTO_INCREMENT`) | `id` |
| Clave foránea | `<tabla>_id` | `fuente_id`, `cargo_id` |
| Campos de fecha | prefijo `fecha_` | `fecha_consulta`, `fecha_dato` |
| Indicadores booleanos | prefijo `es_` o `tiene_` (`TINYINT(1)`) | `es_historico`, `es_simulada` |
| Enumeraciones | `ENUM` con valores en `snake_case` sin tildes | `confirmado_cliente` |
| Disparadores | `trg_<tabla>_<propósito>` | `trg_afirmacion_no_sobrescribe` |
| Pantallas | `P<NN>` + nombre | `P05 Directorio` |
| Requisitos | `R-<NN>` estable, nunca se renumera | `R-07` |
| Invariantes | `INV-<N>` | `INV-6` |
| Herramientas MCP | verbo + objeto, `snake_case` | `listar_cargos` |
| Identificador de persona simulada | `DEMO-<NNN>` | `DEMO-001` |
| Ramas Git | `feat/<tema>`, `fix/<tema>`, `docs/<tema>` | `feat/extractor` |
| Commits | `tipo: descripción` en español | `feat: guardar afirmación con fuente` |
