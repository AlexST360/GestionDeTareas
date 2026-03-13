-- 011_subtareas_creado_por.sql
-- Agrega creado_por a subtareas para mostrar quién crea cada subtarea
-- ==========================================================

-- 1) Agregar columna (si no existe)
ALTER TABLE subtareas
  ADD COLUMN creado_por INT NULL AFTER tarea_id;

-- 2) Índice para performance
ALTER TABLE subtareas
  ADD INDEX idx_subtareas_creado_por (creado_por);

-- 3) (Opcional recomendado) FK si tu motor es InnoDB y usuarios.id existe
-- Si te da error por motor/constraint, comenta esta parte.
ALTER TABLE subtareas
  ADD CONSTRAINT fk_subtareas_creado_por
  FOREIGN KEY (creado_por) REFERENCES usuarios(id)
  ON DELETE SET NULL
  ON UPDATE CASCADE;
