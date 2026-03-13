ALTER TABLE subtareas
  ADD COLUMN asignado_a INT(11) NULL AFTER creado_por,
  ADD COLUMN fecha_termino DATE NULL AFTER descripcion,
  ADD COLUMN creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER fecha_termino;

CREATE INDEX idx_subtareas_asignado ON subtareas(asignado_a);
CREATE INDEX idx_subtareas_fecha ON subtareas(fecha_termino);


CREATE TABLE subtarea_participantes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_subtarea INT NOT NULL,
  id_usuario INT NOT NULL,
  asignado_por INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_subtarea_usuario (id_subtarea, id_usuario),
  INDEX idx_subtarea (id_subtarea),
  INDEX idx_usuario (id_usuario)
);

CREATE TABLE IF NOT EXISTS subtarea_participantes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_subtarea INT NOT NULL,
  id_usuario INT NOT NULL,
  asignado_por INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_subtarea_usuario (id_subtarea, id_usuario),
  INDEX idx_subtarea (id_subtarea),
  INDEX idx_usuario (id_usuario)
);

ALTER TABLE tareas
  ADD COLUMN closed_at DATETIME NULL,
  ADD COLUMN closed_by INT NULL;

CREATE INDEX idx_tareas_closed_at ON tareas (closed_at);

ALTER TABLE usuarios 
MODIFY rol ENUM('admin','lider','usuario') NOT NULL DEFAULT 'usuario';

//RESPUESTA WSP
ALTER TABLE comentarios
ADD parent_id INT(11) NULL AFTER id;

CREATE INDEX idx_parent_id ON comentarios(parent_id);

SELECT id, tarea_id, usuario_id, usuario, comentario, fecha, parent_id
FROM comentarios
WHERE tarea_id = 65
ORDER BY (parent_id IS NOT NULL), parent_id, fecha ASC;

 Crear tabla comentarios_vistos

CREATE TABLE comentarios_vistos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  tarea_id INT NOT NULL,
  last_seen_comment_id INT NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_tarea (user_id, tarea_id),
  INDEX idx_user (user_id),
  INDEX idx_tarea (tarea_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

subtareas comentarios 
    
ALTER TABLE comentarios
  ADD COLUMN subtarea_id INT(11) NULL AFTER tarea_id,
  ADD INDEX idx_subtarea_id (subtarea_id);

.......................

ALTER TABLE tareas
ADD COLUMN cierre_manual_en DATETIME NULL;

----------
