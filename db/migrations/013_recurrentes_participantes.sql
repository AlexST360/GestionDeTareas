-- ==========================================
-- 013_recurrentes_participantes.sql
-- Alinea Tareas Recurrentes con la lógica del tablero principal:
--   · grupo_id  + prioridad en la plantilla (tareas_recurrentes)
--   · prioridad heredada por cada instancia (instancias_recurrentes)
--   · participantes múltiples por plantilla (participantes_recurrentes)
-- Sin FKs con REFERENCES: el código borra en cascada manualmente
-- (RecurrentesModel::eliminarInstancia / crearPlantilla), igual que 012.
-- ==========================================

USE fuentesg_sistemafbro_v2;

-- ── PLANTILLA: grupo + prioridad ──────────────────────────────
ALTER TABLE tareas_recurrentes
  ADD COLUMN grupo_id INT NULL AFTER proyecto_id,
  ADD COLUMN prioridad ENUM('Normal','Importante','Alta') NOT NULL DEFAULT 'Normal' AFTER encargado_id,
  ADD KEY idx_grupo (grupo_id);

-- ── INSTANCIA: prioridad heredada del ciclo ───────────────────
ALTER TABLE instancias_recurrentes
  ADD COLUMN prioridad ENUM('Normal','Importante','Alta') NOT NULL DEFAULT 'Normal' AFTER encargado_id;

-- ── PARTICIPANTES DE LA PLANTILLA ─────────────────────────────
-- Encargados adicionales (además del encargado_id principal).
-- Se copian a cada instancia que se genera.
CREATE TABLE IF NOT EXISTS participantes_recurrentes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  recurrente_id INT NOT NULL COMMENT 'FK a tareas_recurrentes',
  usuario_id INT NOT NULL COMMENT 'FK a usuarios',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_rec_usuario (recurrente_id, usuario_id),
  KEY idx_recurrente (recurrente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Participantes extra de cada plantilla recurrente';

-- ── PARTICIPANTES DE LA INSTANCIA ─────────────────────────────
-- Copia por ciclo, para permitir reasignación puntual futura.
CREATE TABLE IF NOT EXISTS participantes_instancias_recurrentes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  instancia_id INT NOT NULL COMMENT 'FK a instancias_recurrentes',
  usuario_id INT NOT NULL COMMENT 'FK a usuarios',
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_inst_usuario (instancia_id, usuario_id),
  KEY idx_instancia (instancia_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Participantes extra de cada ciclo/instancia';
