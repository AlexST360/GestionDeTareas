ALTER TABLE usuarios
ADD COLUMN leader_id INT NULL,
ADD CONSTRAINT fk_usuario_lider
FOREIGN KEY (leader_id) REFERENCES usuarios(id);
