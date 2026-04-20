-- ============================================================
-- TaskFlow — Schema completo
-- Importar este archivo en una BD vacía para instalar el sistema.
-- Usuario demo: admin@ejemplo.com / Admin1234
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- roles
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `roles`;
CREATE TABLE `roles` (
  `id`     INT AUTO_INCREMENT PRIMARY KEY,
  `nombre` VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `roles` (`nombre`) VALUES ('admin'), ('lider'), ('usuario');

-- ------------------------------------------------------------
-- usuarios
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `usuarios`;
CREATE TABLE `usuarios` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `nombre`          VARCHAR(100) NOT NULL,
  `email`           VARCHAR(100) NOT NULL,
  `password`        VARCHAR(255) NOT NULL,
  `requiere_cambio` TINYINT(1)   NOT NULL DEFAULT 0,
  `rol`             ENUM('admin','lider','usuario') NOT NULL DEFAULT 'usuario',
  `rol_id`          INT NOT NULL DEFAULT 3,
  `leader_id`       INT NULL,
  `creado_en`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `email` (`email`),
  INDEX `idx_usuarios_leader_id` (`leader_id`),
  CONSTRAINT `fk_usuario_rol`   FOREIGN KEY (`rol_id`)    REFERENCES `roles`(`id`),
  CONSTRAINT `fk_usuario_lider` FOREIGN KEY (`leader_id`) REFERENCES `usuarios`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Usuario administrador de ejemplo (contraseña: Admin1234)
INSERT INTO `usuarios` (`nombre`, `email`, `password`, `requiere_cambio`, `rol`, `rol_id`)
VALUES ('Administrador', 'admin@ejemplo.com', '$2y$12$VdtQA1a1lY0lWGWJ1LYLRu4OXTPynD/Wn1Pa/1QOh2HXio5uHVdGy', 0, 'admin', 1);

-- ------------------------------------------------------------
-- proyectos
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `proyectos`;
CREATE TABLE `proyectos` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `nombre`     VARCHAR(255) NOT NULL,
  `activo`     TINYINT(1)   NOT NULL DEFAULT 1,
  `creado_en`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_proyectos_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- grupos
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `grupos`;
CREATE TABLE `grupos` (
  `id`        INT AUTO_INCREMENT PRIMARY KEY,
  `nombre`    VARCHAR(100) NOT NULL,
  `activo`    TINYINT(1)   NOT NULL DEFAULT 1,
  `creado_en` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uk_grupos_nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- encargados
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `encargados`;
CREATE TABLE `encargados` (
  `id`     INT AUTO_INCREMENT PRIMARY KEY,
  `nombre` VARCHAR(100) NOT NULL,
  `activo` TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- tareas
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `tareas`;
CREATE TABLE `tareas` (
  `id`               INT AUTO_INCREMENT PRIMARY KEY,
  `proyecto_nombre`  VARCHAR(255)  DEFAULT NULL,
  `proyecto_id`      INT           NULL,
  `descripcion`      VARCHAR(255)  NOT NULL,
  `grupo`            VARCHAR(100)  DEFAULT NULL,
  `grupo_id`         INT           NULL,
  `encargado`        VARCHAR(100)  DEFAULT NULL,
  `asignado_a`       INT           NULL,
  `fecha_inicio`     DATE          DEFAULT NULL,
  `fecha_termino`    DATE          DEFAULT NULL,
  `estado`           ENUM('Asignado','En curso','Listo','Terminado') DEFAULT 'Asignado',
  `prioridad`        ENUM('Normal','Importante','Alta','Baja')       DEFAULT 'Normal',
  `cierre_manual`    TINYINT(1)    NOT NULL DEFAULT 0,
  `cierre_manual_por` INT          NULL,
  `cierre_manual_en` DATETIME      NULL,
  `closed_at`        DATETIME      NULL,
  `closed_by`        INT           NULL,
  `creado_en`        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_tareas_proyecto_id` (`proyecto_id`),
  INDEX `idx_tareas_grupo_id`    (`grupo_id`),
  INDEX `idx_tareas_closed_at`   (`closed_at`),
  CONSTRAINT `fk_tareas_proyecto` FOREIGN KEY (`proyecto_id`) REFERENCES `proyectos`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tareas_grupo`    FOREIGN KEY (`grupo_id`)    REFERENCES `grupos`(`id`)    ON DELETE SET NULL,
  CONSTRAINT `fk_tarea_asignado`  FOREIGN KEY (`asignado_a`)  REFERENCES `usuarios`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- tarea_participantes
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `tarea_participantes`;
CREATE TABLE `tarea_participantes` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `tarea_id`   INT NOT NULL,
  `usuario_id` INT NOT NULL,
  `creado_en`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_tarea_usuario` (`tarea_id`, `usuario_id`),
  CONSTRAINT `fk_tp_tarea`   FOREIGN KEY (`tarea_id`)   REFERENCES `tareas`(`id`)    ON DELETE CASCADE,
  CONSTRAINT `fk_tp_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- subtareas
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `subtareas`;
CREATE TABLE `subtareas` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `tarea_id`     INT          NOT NULL,
  `creado_por`   INT          NULL,
  `asignado_a`   INT          NULL,
  `usuario_id`   INT          NULL,
  `titulo`       VARCHAR(180) NOT NULL,
  `descripcion`  TEXT         NULL,
  `fecha_termino` DATE        NULL,
  `estado`       ENUM('pendiente','en_curso','terminada') NOT NULL DEFAULT 'pendiente',
  `orden`        INT          NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `creado_en`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  `completed_at` DATETIME     NULL,
  INDEX `idx_subtareas_tarea_estado`   (`tarea_id`, `estado`),
  INDEX `idx_subtareas_tarea_orden`    (`tarea_id`, `orden`),
  INDEX `idx_subtareas_tarea_usuario`  (`tarea_id`, `usuario_id`),
  INDEX `idx_subtareas_creado_por`     (`creado_por`),
  INDEX `idx_subtareas_asignado`       (`asignado_a`),
  INDEX `idx_subtareas_fecha`          (`fecha_termino`),
  CONSTRAINT `fk_subtareas_tarea`       FOREIGN KEY (`tarea_id`)   REFERENCES `tareas`(`id`)    ON DELETE CASCADE,
  CONSTRAINT `fk_subtareas_creado_por`  FOREIGN KEY (`creado_por`) REFERENCES `usuarios`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- subtarea_participantes
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `subtarea_participantes`;
CREATE TABLE `subtarea_participantes` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `id_subtarea`  INT  NOT NULL,
  `id_usuario`   INT  NOT NULL,
  `asignado_por` INT  NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_subtarea_usuario` (`id_subtarea`, `id_usuario`),
  INDEX `idx_subtarea` (`id_subtarea`),
  INDEX `idx_usuario`  (`id_usuario`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- comentarios
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `comentarios`;
CREATE TABLE `comentarios` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `parent_id`   INT  NULL,
  `tarea_id`    INT  NOT NULL,
  `subtarea_id` INT  NULL,
  `usuario_id`  INT  NULL,
  `usuario`     VARCHAR(100) NOT NULL,
  `comentario`  TEXT         NOT NULL,
  `fecha`       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_tarea`      (`tarea_id`),
  INDEX `idx_parent_id`  (`parent_id`),
  INDEX `idx_subtarea_id`(`subtarea_id`),
  CONSTRAINT `comentarios_ibfk_1` FOREIGN KEY (`tarea_id`) REFERENCES `tareas`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- comentarios_vistos
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `comentarios_vistos`;
CREATE TABLE `comentarios_vistos` (
  `id`                   INT AUTO_INCREMENT PRIMARY KEY,
  `user_id`              INT NOT NULL,
  `tarea_id`             INT NOT NULL,
  `last_seen_comment_id` INT NOT NULL DEFAULT 0,
  `updated_at`           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_user_tarea` (`user_id`, `tarea_id`),
  INDEX `idx_user`  (`user_id`),
  INDEX `idx_tarea` (`tarea_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- adjuntos
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `adjuntos`;
CREATE TABLE `adjuntos` (
  `id`              INT AUTO_INCREMENT PRIMARY KEY,
  `tarea_id`        INT          NOT NULL,
  `nombre_original` VARCHAR(255) NOT NULL,
  `nombre_guardado` VARCHAR(255) NOT NULL,
  `tipo`            VARCHAR(100) DEFAULT NULL,
  `tamano`          INT          DEFAULT NULL,
  `fecha_subida`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `tarea_idx` (`tarea_id`),
  CONSTRAINT `adjuntos_ibfk_1` FOREIGN KEY (`tarea_id`) REFERENCES `tareas`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ------------------------------------------------------------
-- notificaciones
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `notificaciones`;
CREATE TABLE `notificaciones` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `usuario_id`    INT NOT NULL,
  `tipo`          ENUM('comentario','asignacion','cambio_fecha','archivo') NOT NULL,
  `tarea_id`      INT NULL,
  `comentario_id` INT NULL DEFAULT NULL,
  `subtarea_id`   INT NULL DEFAULT NULL,
  `mensaje`       VARCHAR(255) NOT NULL,
  `leida`         TINYINT(1)  NOT NULL DEFAULT 0,
  `creada_en`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_usuario` (`usuario_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;
