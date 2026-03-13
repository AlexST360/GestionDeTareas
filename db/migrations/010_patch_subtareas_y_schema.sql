/* ============================================================
   010_patch_subtareas_y_schema.sql
   Patch idempotente para:
   - subtareas (crear si falta)
   - tareas: cierre_manual + cierre_manual_por + cierre_manual_en (si falta)
   - usuarios: leader_id (si falta)
   - subtareas: usuario_id (si falta) + index + migración de datos
   ============================================================ */

-- 1) subtareas (si no existe)
CREATE TABLE IF NOT EXISTS subtareas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tarea_id INT NOT NULL,
  titulo VARCHAR(180) NOT NULL,
  descripcion TEXT NULL,
  estado ENUM('pendiente','en_curso','terminada') NOT NULL DEFAULT 'pendiente',
  orden INT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  INDEX idx_subtareas_tarea_estado (tarea_id, estado),
  INDEX idx_subtareas_tarea_orden (tarea_id, orden),
  CONSTRAINT fk_subtareas_tarea
    FOREIGN KEY (tarea_id) REFERENCES tareas(id)
    ON DELETE CASCADE
);

-- 2) tareas.cierre_manual (si falta)
SET @col := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='tareas' AND COLUMN_NAME='cierre_manual'
);
SET @sql := IF(@col=0,'ALTER TABLE tareas ADD COLUMN cierre_manual TINYINT(1) NOT NULL DEFAULT 0','SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='tareas' AND COLUMN_NAME='cierre_manual_por'
);
SET @sql := IF(@col=0,'ALTER TABLE tareas ADD COLUMN cierre_manual_por INT NULL','SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='tareas' AND COLUMN_NAME='cierre_manual_en'
);
SET @sql := IF(@col=0,'ALTER TABLE tareas ADD COLUMN cierre_manual_en DATETIME NULL','SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3) usuarios.leader_id (si falta)
SET @col := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='leader_id'
);
SET @sql := IF(@col=0,'ALTER TABLE usuarios ADD COLUMN leader_id INT NULL','SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @idx := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='usuarios' AND INDEX_NAME='idx_usuarios_leader_id'
);
SET @sql := IF(@idx=0,'CREATE INDEX idx_usuarios_leader_id ON usuarios (leader_id)','SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4) subtareas.usuario_id (si falta) para NO compartir
SET @col := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='subtareas' AND COLUMN_NAME='usuario_id'
);
SET @sql := IF(@col=0,'ALTER TABLE subtareas ADD COLUMN usuario_id INT NULL AFTER tarea_id','SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Migrar datos existentes: asigna al responsable de la tarea si hay
UPDATE subtareas s
JOIN tareas t ON t.id = s.tarea_id
SET s.usuario_id = t.asignado_a
WHERE (s.usuario_id IS NULL OR s.usuario_id = 0)
  AND t.asignado_a IS NOT NULL;

SET @idx := (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='subtareas' AND INDEX_NAME='idx_subtareas_tarea_usuario'
);
SET @sql := IF(@idx=0,'CREATE INDEX idx_subtareas_tarea_usuario ON subtareas (tarea_id, usuario_id)','SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
