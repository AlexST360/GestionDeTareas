-- ==========================================
-- 008_catalogos_proyectos_grupos.sql
-- Catálogos: proyectos + grupos (admin)
-- Backfill desde tareas (texto actual)
-- ==========================================

CREATE TABLE IF NOT EXISTS proyectos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(255) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_proyectos_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS grupos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nombre VARCHAR(100) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_grupos_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Backfill proyectos desde tareas.proyecto_nombre
INSERT IGNORE INTO proyectos (nombre)
SELECT DISTINCT TRIM(proyecto_nombre)
FROM tareas
WHERE proyecto_nombre IS NOT NULL AND TRIM(proyecto_nombre) <> '';

-- Backfill grupos desde tareas.grupo
INSERT IGNORE INTO grupos (nombre)
SELECT DISTINCT TRIM(grupo)
FROM tareas
WHERE grupo IS NOT NULL AND TRIM(grupo) <> '';
