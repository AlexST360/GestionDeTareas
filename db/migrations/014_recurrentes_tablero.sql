USE fuentesg_sistemafbro_v2;

-- ==========================================
-- 014_recurrentes_tablero.sql
-- Las instancias recurrentes se materializan como tareas reales
-- en el tablero principal (misma lógica y permisos que tareas normales).
-- El enlace vive en tareas.instancia_recurrente_id.
-- ==========================================

ALTER TABLE tareas
  ADD COLUMN instancia_recurrente_id INT NULL COMMENT 'FK a instancias_recurrentes — NULL si es tarea normal' AFTER creado_por,
  ADD KEY idx_instancia_rec (instancia_recurrente_id);
