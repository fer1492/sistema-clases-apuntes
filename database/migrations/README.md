# Migraciones de base de datos

Aquí se guarda un archivo `.sql` por cada cambio de estructura o datos de la base.

## Convención de nombre
`AAAAMMDD_descripcion_corta.sql`

Ejemplos:
- `20261207_add_prioridad_tareas.sql`
- `20261210_create_tabla_adjuntos.sql`

## Cómo aplicar una migración
1. **Local (XAMPP):** ejecuta el `.sql` sobre la base `sistema_clases_mvp`.
2. **Producción (InfinityFree):** Control Panel → phpMyAdmin → selecciona la base → pestaña **SQL** → pega el contenido → **Continuar**.

## Reglas
- Usa sentencias idempotentes cuando sea posible (`ADD COLUMN IF NOT EXISTS`, etc.).
- No incluyas datos sensibles ni contraseñas.
- No reimportes el volcado completo en producción (borraría datos reales).
- El deploy automático **no** modifica la base de datos; los cambios se aplican a mano.
