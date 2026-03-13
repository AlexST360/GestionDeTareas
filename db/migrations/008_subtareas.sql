-- Migración 008_subtareas.sql
CREATE TABLE subtareas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tarea_id INT NOT NULL,
  titulo VARCHAR(180) NOT NULL,
  descripcion TEXT NULL,
  estado ENUM('pendiente','en_curso','terminada') NOT NULL DEFAULT 'pendiente',
  orden INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  CONSTRAINT fk_subtareas_tarea
    FOREIGN KEY (tarea_id) REFERENCES tareas(id)
    ON DELETE CASCADE,
  INDEX idx_subtareas_tarea_estado (tarea_id, estado)
);
