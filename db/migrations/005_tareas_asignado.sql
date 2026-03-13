ALTER TABLE tareas
ADD COLUMN asignado_a INT NULL,
ADD CONSTRAINT fk_tarea_asignado
FOREIGN KEY (asignado_a) REFERENCES usuarios(id);
