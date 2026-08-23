-- ============================================================
-- 016_paquetes_recurrentes.sql
-- Sección 3.1 · Catálogo de Paquetes de Tareas Recurrentes
-- Sistema Fuentes Bros 2026 — Etapa 5
-- ============================================================
-- Paquetes administrables (Contabilidad, Remuneraciones, Patente
-- Municipal, Impuestos Mensuales F29/F50...) con sus subtareas
-- predefinidas. Al elegir un paquete en el formulario de crear
-- tarea recurrente (3.2), sus subtareas se copian como plantilla
-- inicial del checklist — el usuario puede seguir editando desde
-- ahí con las herramientas que ya existen (3.3, 3.4, 3.5).

-- El paquete es solo un catálogo de subtareas: la periodicidad la define
-- siempre la tarea recurrente a la que se aplica, no el paquete en sí.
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

-- Enlace opcional: qué paquete originó una plantilla recurrente
-- (trazabilidad — no se usa para lógica de negocio; la plantilla
-- ya tiene sus propias subtareas independientes tras aplicarse).
ALTER TABLE tareas_recurrentes
  ADD COLUMN paquete_id INT NULL AFTER grupo_id,
  ADD KEY idx_paquete (paquete_id);

-- ── Los 4 paquetes iniciales pedidos por el cliente, texto exacto ──

INSERT IGNORE INTO paquetes_recurrentes (nombre, descripcion) VALUES
  ('Contabilidad', 'Cierre contable mensual'),
  ('Remuneraciones', 'Proceso mensual de remuneraciones'),
  ('Patente Municipal', 'Trámite anual de patente municipal'),
  ('Impuestos Mensuales (F29 y F50)', 'Declaraciones e impuestos del mes');

INSERT INTO paquetes_recurrentes_subtareas (paquete_id, nombre, orden)
SELECT id, s.nombre, s.orden FROM paquetes_recurrentes p
JOIN (
  SELECT 'Contabilidad' AS paquete, 'Registro Compras y Ventas' AS nombre, 1 AS orden
  UNION ALL SELECT 'Contabilidad', 'Determinar y Registrar Form 29', 2
  UNION ALL SELECT 'Contabilidad', 'Registro Cartola Bancaria', 3
  UNION ALL SELECT 'Contabilidad', 'Registro de Honorarios', 4
  UNION ALL SELECT 'Contabilidad', 'Inversiones FFMM, acciones, etc.', 5
  UNION ALL SELECT 'Contabilidad', 'Provisiones Varias', 6
  UNION ALL SELECT 'Contabilidad', 'Depreciaciones A. Fijo', 7
  UNION ALL SELECT 'Contabilidad', 'Correcciones Monetarias', 8
  UNION ALL SELECT 'Contabilidad', 'Centralización de Remuneraciones', 9
  UNION ALL SELECT 'Contabilidad', 'Cierre y análisis de Balance y Estado de Resultado', 10

  UNION ALL SELECT 'Remuneraciones', 'Registro Movimientos del Mes', 1
  UNION ALL SELECT 'Remuneraciones', 'Envío Liquidaciones de Sueldos', 2
  UNION ALL SELECT 'Remuneraciones', 'Tesorería Sueldos', 3
  UNION ALL SELECT 'Remuneraciones', 'Centralización de Remuneraciones', 4
  UNION ALL SELECT 'Remuneraciones', 'Libro de Remuneraciones en DT', 5
  UNION ALL SELECT 'Remuneraciones', 'Carga Previred', 6
  UNION ALL SELECT 'Remuneraciones', 'Pago Previred', 7

  UNION ALL SELECT 'Patente Municipal', 'Certificado Distribución de Capital y Trabajadores', 1
  UNION ALL SELECT 'Patente Municipal', 'Certificado Rebaja de Inversión', 2
  UNION ALL SELECT 'Patente Municipal', 'Presentación Determinación Patente Municipal', 3
  UNION ALL SELECT 'Patente Municipal', 'Verificar e informar Pago de Patente Municipal', 4

  UNION ALL SELECT 'Impuestos Mensuales (F29 y F50)', 'Confección HT Impuestos Mensuales', 1
  UNION ALL SELECT 'Impuestos Mensuales (F29 y F50)', 'Verificar Registros Contables vs RCV y Honorarios SII', 2
  UNION ALL SELECT 'Impuestos Mensuales (F29 y F50)', 'Confirmar IUSC con Libro Remuneraciones o Mayor Contable', 3
  UNION ALL SELECT 'Impuestos Mensuales (F29 y F50)', 'Revisión SII si hay F29 o F50 Observados', 4
  UNION ALL SELECT 'Impuestos Mensuales (F29 y F50)', 'Revisar en SII si existen proveedores observados del período', 5
) s ON s.paquete = p.nombre
WHERE NOT EXISTS (
  SELECT 1 FROM paquetes_recurrentes_subtareas ps WHERE ps.paquete_id = p.id
);
