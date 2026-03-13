ALTER TABLE tareas
  ADD COLUMN cierre_manual TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN cierre_manual_por INT NULL,
  ADD COLUMN cierre_manual_en DATETIME NULL;
