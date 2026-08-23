-- ============================================================
-- 016_paquetes_recurrentes_sin_seed.sql
-- Variante de 016_paquetes_recurrentes.sql SIN el INSERT de los
-- 4 paquetes iniciales del cliente — usada para producción por
-- decisión del usuario: el catálogo debe partir vacío y los
-- paquetes se cargan manualmente desde la UI (Recurrentes →
-- Paquetes → Nuevo paquete), igual que quedó el ambiente local
-- tras las pruebas manuales (23-Ago-2026).
--
-- Úsala en vez de 016_paquetes_recurrentes.sql si quieres que el
-- catálogo llegue vacío. Si ya corriste la versión con seed,
-- este archivo es redundante — no lo ejecutes de nuevo.
-- ============================================================

CREATE TABLE IF NOT EXISTS paquetes_recurrentes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(150) NOT NULL,
  descripcion VARCHAR(255) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_por INT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_paquete_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Catálogo de paquetes de subtareas recurrentes (Sección 3.1)';

CREATE TABLE IF NOT EXISTS paquetes_recurrentes_subtareas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  paquete_id INT NOT NULL COMMENT 'FK a paquetes_recurrentes',
  nombre VARCHAR(255) NOT NULL,
  orden INT NOT NULL DEFAULT 1,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_paquete (paquete_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Subtareas predefinidas de cada paquete';

ALTER TABLE tareas_recurrentes
  ADD COLUMN paquete_id INT NULL AFTER grupo_id,
  ADD KEY idx_paquete (paquete_id);
