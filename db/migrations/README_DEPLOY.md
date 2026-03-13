 001_roles.sql (ejecutado en hosting ✅ fecha)

 002_usuarios_roles.sql (✅)

 003_lider_equipo.sql (✅)

 004_catalogos.sql (✅)

 005_tareas_asignado.sql (✅)

 # Migraciones Fuentes Bros

Aplicar en orden:

006_tarea_participantes.sql
007_tareas_catalogos_fk.sql
008_subtareas_creado_por.sql

Notas:
- Ejecutar en local y luego en producción.
- Si FK falla en HostingPlus, comentar bloque FK y mantener columnas + índices.
