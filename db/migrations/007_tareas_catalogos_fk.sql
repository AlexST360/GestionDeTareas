USE sistemafbros_local;

ALTER TABLE tareas
  ADD COLUMN proyecto_id INT NULL AFTER proyecto_nombre,
  ADD COLUMN grupo_id INT NULL AFTER grupo;

ALTER TABLE tareas
  ADD INDEX idx_tareas_proyecto_id (proyecto_id),
  ADD INDEX idx_tareas_grupo_id (grupo_id);

ALTER TABLE tareas
  ADD CONSTRAINT fk_tareas_proyecto FOREIGN KEY (proyecto_id) REFERENCES proyectos(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_tareas_grupo FOREIGN KEY (grupo_id) REFERENCES grupos(id) ON DELETE SET NULL;
