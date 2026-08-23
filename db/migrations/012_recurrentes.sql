-- ==========================================
-- 012_recurrentes.sql
-- Módulo Tareas Recurrentes: plantillas, instancias y subtareas
-- (Registra el esquema ya presente en la BD de desarrollo, para que
--  un deploy fresco quede en paridad. No usa FKs con REFERENCES:
--  el código (RecurrentesModel::eliminarInstancia) ya borra en cascada
--  manualmente, replicando ese mismo comportamiento.)
-- ==========================================

CREATE TABLE IF NOT EXISTS tareas_recurrentes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  proyecto_id INT NOT NULL,
  nombre VARCHAR(255) NOT NULL,
  descripcion TEXT NULL,
  frecuencia ENUM('diaria','semanal','quincenal','mensual','trimestral','semestral','anual') NOT NULL DEFAULT 'mensual',
  dia_inicio TINYINT NULL COMMENT 'Día del mes en que inicia cada ciclo (1-31)',
  duracion_dias INT NOT NULL DEFAULT 30 COMMENT 'Duración en días de cada ciclo',
  encargado_id INT NULL COMMENT 'Encargado por defecto de la plantilla',
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_proyecto (proyecto_id),
  KEY idx_encargado (encargado_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Plantillas de tareas recurrentes';

CREATE TABLE IF NOT EXISTS instancias_recurrentes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  recurrente_id INT NOT NULL COMMENT 'FK a tareas_recurrentes',
  encargado_id INT NULL COMMENT 'Encargado de ESTA instancia (puede diferir de la plantilla)',
  fecha_inicio DATE NOT NULL,
  fecha_termino DATE NOT NULL,
  estado ENUM('pendiente','en_curso','cerrada','vencida') NOT NULL DEFAULT 'pendiente',
  cerrada_en DATETIME NULL,
  cerrada_por INT NULL,
  notas_cierre TEXT NULL,
  generada_auto TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1=generada por el sistema, 0=creada manualmente',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_recurrente (recurrente_id),
  KEY idx_encargado (encargado_id),
  KEY idx_estado (estado),
  KEY idx_fechas (fecha_inicio, fecha_termino)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Ciclos/instancias de cada tarea recurrente';

CREATE TABLE IF NOT EXISTS subtareas_recurrentes_plantilla (
  id INT AUTO_INCREMENT PRIMARY KEY,
  recurrente_id INT NOT NULL,
  nombre VARCHAR(255) NOT NULL,
  encargado_id INT NULL COMMENT 'Encargado por defecto de esta subtarea',
  orden INT NOT NULL DEFAULT 1,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_recurrente (recurrente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Subtareas plantilla — se copian al generar cada instancia';

CREATE TABLE IF NOT EXISTS subtareas_recurrentes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  instancia_id INT NOT NULL COMMENT 'FK a instancias_recurrentes',
  recurrente_id INT NOT NULL COMMENT 'FK a tareas_recurrentes (para agrupar por plantilla)',
  nombre VARCHAR(255) NOT NULL,
  encargado_id INT NULL,
  estado ENUM('pendiente','completada','desactivada') NOT NULL DEFAULT 'pendiente',
  orden INT NOT NULL DEFAULT 1,
  completada_en DATETIME NULL,
  completada_por INT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_instancia (instancia_id),
  KEY idx_recurrente (recurrente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Subtareas de cada ciclo de tarea recurrente';
