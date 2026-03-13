<?php

class SubtareasModel
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    // =========================================================
    // LISTAR POR TAREA (vista principal)
    // - Incluye creado_por_nombre
    // - Incluye asignados_texto (multi)
    // =========================================================
    public function listarPorTarea(int $tarea_id): array
    {
        $sql = "
            SELECT 
                s.*,
                uc.nombre AS creado_por_nombre,
                COALESCE(GROUP_CONCAT(DISTINCT u.nombre ORDER BY u.nombre SEPARATOR ', '), '—') AS asignados_texto
            FROM subtareas s
            LEFT JOIN usuarios uc ON uc.id = s.creado_por
            LEFT JOIN subtarea_participantes sp ON sp.id_subtarea = s.id
            LEFT JOIN usuarios u ON u.id = sp.id_usuario
            WHERE s.tarea_id = ?
            GROUP BY s.id
            ORDER BY s.orden ASC, s.id ASC
        ";

        $stmt = $this->db->prepare($sql);
        if (!$stmt) return [];

        $stmt->bind_param("i", $tarea_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();

        return $rows;
    }

    // =========================================================
    // DETALLE POR ID (OJITO)
    // - Devuelve datos base de la subtarea
    // - Los asignados se obtienen con getAsignados() (separado)
    // =========================================================
    public function detallePorId(int $subtarea_id, int $tarea_id): ?array
    {
        $sql = "
            SELECT 
                s.*,
                uc.nombre AS creado_por_nombre
            FROM subtareas s
            LEFT JOIN usuarios uc ON uc.id = s.creado_por
            WHERE s.id = ? AND s.tarea_id = ?
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        if (!$stmt) return null;

        $stmt->bind_param("ii", $subtarea_id, $tarea_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    // =========================================================
    // OBTENER ASIGNADOS (MULTI) DE UNA SUBTAREA
    // =========================================================
    public function getAsignados(int $subtarea_id): array
    {
        $sql = "
            SELECT u.id, u.nombre
            FROM subtarea_participantes sp
            INNER JOIN usuarios u ON u.id = sp.id_usuario
            WHERE sp.id_subtarea = ?
            ORDER BY u.nombre ASC
        ";

        $stmt = $this->db->prepare($sql);
        if (!$stmt) return [];

        $stmt->bind_param("i", $subtarea_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();

        return $rows;
    }

    // =========================================================
    // ¿USUARIO ESTÁ ASIGNADO A ESTA SUBTAREA? (pivote)
    // =========================================================
    public function usuarioEstaAsignado(int $subtarea_id, int $usuario_id): bool
    {
        if ($subtarea_id <= 0 || $usuario_id <= 0) return false;

        $sql = "SELECT 1 FROM subtarea_participantes WHERE id_subtarea=? AND id_usuario=? LIMIT 1";
        $stmt = $this->db->prepare($sql);
        if (!$stmt) return false;

        $stmt->bind_param("ii", $subtarea_id, $usuario_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $ok = ($res && $res->num_rows > 0);
        $stmt->close();

        return $ok;
    }

    // =========================================================
    // CREAR SUBTAREA (sin asignados)
    // - Retorna id_subtarea
    // =========================================================
    public function crear(
        int $tarea_id,
        string $titulo,
        ?string $descripcion,
        ?int $creado_por,
        ?string $fecha_termino
    ): int {
        $titulo = trim($titulo);
        if ($titulo === '') return 0;

        // Orden automático
        $stmtMax = $this->db->prepare(
            "SELECT COALESCE(MAX(orden),0)+1 AS next_orden FROM subtareas WHERE tarea_id = ?"
        );
        if (!$stmtMax) return 0;

        $stmtMax->bind_param("i", $tarea_id);
        $stmtMax->execute();
        $next = (int)($stmtMax->get_result()->fetch_assoc()['next_orden'] ?? 1);
        $stmtMax->close();

        $sql = "
            INSERT INTO subtareas
            (tarea_id, creado_por, titulo, descripcion, fecha_termino, estado, orden)
            VALUES (?, ?, ?, ?, ?, 'pendiente', ?)
        ";

        $stmt = $this->db->prepare($sql);
        if (!$stmt) return 0;

        $stmt->bind_param(
            "iisssi",
            $tarea_id,
            $creado_por,
            $titulo,
            $descripcion,
            $fecha_termino,
            $next
        );

        $stmt->execute();
        $id = (int)$this->db->insert_id;
        $stmt->close();

        return $id;
    }

    // =========================================================
    // ASIGNAR USUARIOS (MULTI) A UNA SUBTAREA
    // - Inserta en pivote
    // =========================================================
    public function asignarUsuarios(int $subtarea_id, array $usuarios, ?int $asignado_por): bool
    {
        if ($subtarea_id <= 0) return false;

        // Normalizar ids únicos
        $usuarios = array_values(array_unique(array_map('intval', (array)$usuarios)));
        if (empty($usuarios)) return false;

        $sql = "
            INSERT IGNORE INTO subtarea_participantes (id_subtarea, id_usuario, asignado_por)
            VALUES (?, ?, ?)
        ";

        $stmt = $this->db->prepare($sql);
        if (!$stmt) return false;

        $ok = true;
        foreach ($usuarios as $uid) {
            $stmt->bind_param("iii", $subtarea_id, $uid, $asignado_por);
            if (!$stmt->execute()) $ok = false;
        }

        $stmt->close();
        return $ok;
    }

    // =========================================================
    // (OPCIONAL) LIMPIAR ASIGNADOS DE UNA SUBTAREA
    // =========================================================
    public function limpiarAsignados(int $subtarea_id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM subtarea_participantes WHERE id_subtarea = ?");
        if (!$stmt) return false;

        $stmt->bind_param("i", $subtarea_id);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    // =========================================================
    // ACTUALIZAR COMPLETO (OJITO)
    // =========================================================
    public function actualizarCompleto(
        int $subtarea_id,
        int $tarea_id,
        string $titulo,
        ?string $descripcion,
        string $estado,
        ?string $fecha_termino = null
    ): bool {
        $permitidos = ['pendiente','en_curso','terminada'];
        if (!in_array($estado, $permitidos, true)) $estado = 'pendiente';

        $completed_at = ($estado === 'terminada') ? date('Y-m-d H:i:s') : null;

        $sql = "
            UPDATE subtareas
            SET titulo = ?,
                descripcion = ?,
                estado = ?,
                completed_at = ?,
                fecha_termino = ?
            WHERE id = ? AND tarea_id = ?
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        if (!$stmt) return false;

        $stmt->bind_param(
            "sssssii",
            $titulo,
            $descripcion,
            $estado,
            $completed_at,
            $fecha_termino,
            $subtarea_id,
            $tarea_id
        );

        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    // =========================================================
    // CAMBIAR ESTADO (rápido desde lista)
    // =========================================================
    public function cambiarEstado(int $id, string $estado): bool
    {
        $permitidos = ['pendiente','en_curso','terminada'];
        if (!in_array($estado, $permitidos, true)) return false;

        $completed_at = ($estado === 'terminada') ? date('Y-m-d H:i:s') : null;

        $stmt = $this->db->prepare(
            "UPDATE subtareas SET estado = ?, completed_at = ? WHERE id = ?"
        );
        if (!$stmt) return false;

        $stmt->bind_param("ssi", $estado, $completed_at, $id);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    // =========================================================
    // ELIMINAR (y limpiar pivote)
    // =========================================================
    public function eliminar(int $id): bool
    {
        // Primero limpiar pivote (por orden)
        $stmtP = $this->db->prepare("DELETE FROM subtarea_participantes WHERE id_subtarea = ?");
        if ($stmtP) {
            $stmtP->bind_param("i", $id);
            $stmtP->execute();
            $stmtP->close();
        }

        $stmt = $this->db->prepare("DELETE FROM subtareas WHERE id = ?");
        if (!$stmt) return false;

        $stmt->bind_param("i", $id);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    // =========================================================
    // STATS
    // =========================================================
    public function stats(int $tarea_id): array
    {
        $stmt = $this->db->prepare("
            SELECT
              COUNT(*) AS total,
              SUM(CASE WHEN estado='terminada' THEN 1 ELSE 0 END) AS terminadas
            FROM subtareas
            WHERE tarea_id = ?
        ");

        if (!$stmt) return ['total'=>0,'terminadas'=>0];

        $stmt->bind_param("i", $tarea_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return [
            'total' => (int)($row['total'] ?? 0),
            'terminadas' => (int)($row['terminadas'] ?? 0),
        ];
    }
}
