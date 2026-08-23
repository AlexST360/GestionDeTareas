USE fuentesg_sistemafbro_v2;

-- ==========================================
-- 015_subtareas_recurrentes_sync.sql
-- Las subtareas de un ciclo recurrente se materializan como
-- subtareas reales de la tarea del tablero principal.
-- El enlace vive en subtareas.subtarea_recurrente_id.
-- ==========================================

ALTER TABLE subtareas
  ADD COLUMN subtarea_recurrente_id INT NULL COMMENT 'FK a subtareas_recurrentes — NULL si es subtarea normal' AFTER tarea_id,
  ADD KEY idx_sub_rec (subtarea_recurrente_id);
