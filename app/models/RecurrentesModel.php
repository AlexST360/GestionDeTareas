<?php
// ============================================================
// RecurrentesModel.php — Modelo de Tareas Recurrentes
// Sistema Fuentes Bros 2026
// ============================================================

class RecurrentesModel
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    // ── SEMÁFORO ─────────────────────────────────────────────────────────────

    /**
     * Calcula el semáforo de una instancia según su estado y fechas.
     * Retorna: 'vencida' | 'por_vencer' | 'a_tiempo'
     */
    public static function semaforo(string $estado, string $fechaTermino): string
    {
        if ($estado === 'cerrada') return 'cerrada';
        if ($estado === 'vencida') return 'vencida';

        $hoy = new DateTime();
        $fin  = new DateTime($fechaTermino);

        if ($hoy > $fin) return 'vencida';

        $dias = (int)$hoy->diff($fin)->days;
        return $dias <= 3 ? 'por_vencer' : 'a_tiempo';
    }

    // ── TABLERO: INSTANCIAS AGRUPADAS POR PROYECTO ───────────────────────────

    /**
     * Devuelve todas las instancias activas (no cerradas) agrupadas por proyecto.
     * Cada elemento incluye datos del proyecto, la plantilla y la instancia.
     * Filtros opcionales: frecuencia, encargado_id, semáforo, búsqueda texto.
     */
    public function getTablero(array $filtros = []): array
    {
        $uid = (int)($_SESSION['usuario_id'] ?? 0);
        $rid = (int)($_SESSION['rol_id']     ?? 0);

        // Instancias abiertas; si la plantilla no tiene ninguna abierta,
        // se muestra su último ciclo cerrado (gris) para que no "desaparezca"
        // mientras espera la generación del siguiente por calendario.
        $where = ['(
            i.estado != "cerrada"
            OR (
                NOT EXISTS (SELECT 1 FROM instancias_recurrentes ia
                            WHERE ia.recurrente_id = tr.id AND ia.estado != "cerrada")
                AND i.id = (SELECT ib.id FROM instancias_recurrentes ib
                            WHERE ib.recurrente_id = tr.id
                            ORDER BY ib.fecha_termino DESC, ib.id DESC LIMIT 1)
            )
        )'];
        $params = [];
        $types  = '';

        // Filtro por rol
        if ($rid === 3) {
            $where[]  = 'i.encargado_id = ?';
            $params[] = $uid;
            $types   .= 'i';
        } elseif ($rid === 2) {
            // Líder ve sus propias + las de su equipo
            $where[]  = '(i.encargado_id = ? OR tr.creado_por = ?)';
            $params[] = $uid;
            $params[] = $uid;
            $types   .= 'ii';
        }

        // Filtro frecuencia
        if (!empty($filtros['frecuencia'])) {
            $where[]  = 'tr.frecuencia = ?';
            $params[] = $filtros['frecuencia'];
            $types   .= 's';
        }

        // Filtro encargado
        if (!empty($filtros['encargado_id'])) {
            $where[]  = 'i.encargado_id = ?';
            $params[] = (int)$filtros['encargado_id'];
            $types   .= 'i';
        }

        // Filtro búsqueda texto
        if (!empty($filtros['q'])) {
            $where[]  = 'tr.nombre LIKE ?';
            $params[] = '%' . $filtros['q'] . '%';
            $types   .= 's';
        }

        $whereSQL = implode(' AND ', $where);

        $sql = "
            SELECT
                i.id                AS instancia_id,
                i.recurrente_id,
                i.fecha_inicio,
                i.fecha_termino,
                i.estado            AS instancia_estado,
                i.encargado_id,
                i.generada_auto,
                tr.nombre           AS tarea_nombre,
                tr.frecuencia,
                tr.duracion_dias,
                tr.proyecto_id,
                tr.grupo_id,
                p.nombre            AS proyecto_nombre,
                g.nombre            AS grupo_nombre,
                u.nombre            AS encargado_nombre,
                u.id                AS enc_id,
                (SELECT COUNT(*) FROM subtareas_recurrentes sr WHERE sr.instancia_id = i.id AND sr.estado != 'desactivada') AS total_sub,
                (SELECT COUNT(*) FROM subtareas_recurrentes sr WHERE sr.instancia_id = i.id AND sr.estado = 'completada') AS completadas_sub
            FROM instancias_recurrentes i
            JOIN tareas_recurrentes tr ON tr.id = i.recurrente_id AND tr.activo = 1
            JOIN proyectos p           ON p.id  = tr.proyecto_id
            LEFT JOIN grupos g         ON g.id  = tr.grupo_id
            LEFT JOIN usuarios u       ON u.id  = i.encargado_id
            WHERE $whereSQL
            ORDER BY p.nombre ASC, tr.nombre ASC, i.fecha_inicio ASC
        ";

        $stmt = $this->conn->prepare($sql);
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Calcular semáforo en PHP (evita lógica de fechas en SQL)
        foreach ($rows as &$row) {
            $row['semaforo'] = self::semaforo($row['instancia_estado'], $row['fecha_termino']);
        }
        unset($row);

        // Filtro semáforo (post-query porque depende de PHP DateTime)
        if (!empty($filtros['semaforo'])) {
            $rows = array_values(array_filter($rows, fn($r) => $r['semaforo'] === $filtros['semaforo']));
        }

        // Agrupar por proyecto
        $proyectos = [];
        foreach ($rows as $row) {
            $pid = $row['proyecto_id'];
            if (!isset($proyectos[$pid])) {
                $proyectos[$pid] = [
                    'proyecto_id'     => $pid,
                    'proyecto_nombre' => $row['proyecto_nombre'],
                    'instancias'      => [],
                    'cnt_vencidas'    => 0,
                    'cnt_por_vencer'  => 0,
                    'cnt_a_tiempo'    => 0,
                    'cnt_cerradas'    => 0,
                ];
            }
            $proyectos[$pid]['instancias'][] = $row;
            $sem = $row['semaforo'];
            if ($sem === 'vencida')    $proyectos[$pid]['cnt_vencidas']++;
            if ($sem === 'por_vencer') $proyectos[$pid]['cnt_por_vencer']++;
            if ($sem === 'a_tiempo')   $proyectos[$pid]['cnt_a_tiempo']++;
            if ($sem === 'cerrada')    $proyectos[$pid]['cnt_cerradas']++;
        }

        return array_values($proyectos);
    }

    // ── DETALLE DE UNA INSTANCIA ──────────────────────────────────────────────

    public function getInstancia(int $id): ?array
    {
        $sql = "
            SELECT
                i.*,
                tr.nombre           AS tarea_nombre,
                tr.descripcion      AS tarea_descripcion,
                tr.frecuencia,
                tr.duracion_dias,
                tr.proyecto_id,
                tr.grupo_id,
                tr.encargado_id     AS enc_plantilla_id,
                p.nombre            AS proyecto_nombre,
                g.nombre            AS grupo_nombre,
                u.nombre            AS encargado_nombre,
                up.nombre           AS enc_plantilla_nombre
            FROM instancias_recurrentes i
            JOIN tareas_recurrentes tr ON tr.id = i.recurrente_id
            JOIN proyectos p           ON p.id  = tr.proyecto_id
            LEFT JOIN grupos g         ON g.id  = tr.grupo_id
            LEFT JOIN usuarios u       ON u.id  = i.encargado_id
            LEFT JOIN usuarios up      ON up.id = tr.encargado_id
            WHERE i.id = ?
            LIMIT 1
        ";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) return null;
        $row['semaforo'] = self::semaforo($row['estado'], $row['fecha_termino']);
        return $row;
    }

    public function getSubtareasInstancia(int $instanciaId): array
    {
        $sql = "
            SELECT sr.*, u.nombre AS encargado_nombre,
                   COALESCE(s.fecha_termino, i.fecha_termino) AS tablero_fecha_termino
            FROM subtareas_recurrentes sr
            LEFT JOIN usuarios u ON u.id = sr.encargado_id
            LEFT JOIN subtareas s ON s.subtarea_recurrente_id = sr.id
            JOIN instancias_recurrentes i ON i.id = sr.instancia_id
            WHERE sr.instancia_id = ?
            ORDER BY sr.orden ASC
        ";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $instanciaId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    // ── HISTORIAL DE UNA PLANTILLA ────────────────────────────────────────────

    public function getHistorial(int $recurrenteId, int $limite = 6): array
    {
        $sql = "
            SELECT
                i.id, i.fecha_inicio, i.fecha_termino, i.estado,
                i.cerrada_en, u.nombre AS encargado_nombre,
                (SELECT COUNT(*) FROM subtareas_recurrentes sr WHERE sr.instancia_id = i.id AND sr.estado != 'desactivada') AS total_sub,
                (SELECT COUNT(*) FROM subtareas_recurrentes sr WHERE sr.instancia_id = i.id AND sr.estado='completada') AS completadas_sub
            FROM instancias_recurrentes i
            LEFT JOIN usuarios u ON u.id = i.encargado_id
            WHERE i.recurrente_id = ?
            ORDER BY i.fecha_inicio DESC
            LIMIT ?
        ";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('ii', $recurrenteId, $limite);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($rows as &$row) {
            $row['semaforo'] = self::semaforo($row['estado'], $row['fecha_termino']);
        }
        return $rows;
    }

    // ── PRÓXIMA INSTANCIA ─────────────────────────────────────────────────────

    public function getProximaInstancia(int $recurrenteId, string $despuesDe): ?array
    {
        $sql = "
            SELECT i.*, u.nombre AS encargado_nombre
            FROM instancias_recurrentes i
            LEFT JOIN usuarios u ON u.id = i.encargado_id
            WHERE i.recurrente_id = ? AND i.fecha_inicio > ?
            ORDER BY i.fecha_inicio ASC
            LIMIT 1
        ";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('is', $recurrenteId, $despuesDe);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    // ── CERRAR INSTANCIA ──────────────────────────────────────────────────────

    public function cerrarInstancia(int $instanciaId, int $usuarioId, string $notas = ''): bool
    {
        $sql = "
            UPDATE instancias_recurrentes
            SET estado = 'cerrada', cerrada_en = NOW(), cerrada_por = ?, notas_cierre = ?
            WHERE id = ? AND estado != 'cerrada'
        ";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('isi', $usuarioId, $notas, $instanciaId);
        $stmt->execute();
        $afectadas = $stmt->affected_rows;
        $stmt->close();

        if ($afectadas > 0) {
            // Cerrar también la tarea vinculada en el tablero principal.
            // NOTA: cerrar NO genera el siguiente ciclo — los ciclos nacen
            // por calendario (generarCiclosPendientes), esté o no cerrado el anterior.
            $stmt = $this->conn->prepare("
                UPDATE tareas
                SET estado = 'Terminado', closed_at = NOW(), closed_by = ?
                WHERE instancia_recurrente_id = ? AND estado != 'Terminado'
            ");
            $stmt->bind_param('ii', $usuarioId, $instanciaId);
            $stmt->execute();
            $stmt->close();
        }

        return $afectadas > 0;
    }

    // ── GENERACIÓN AUTOMÁTICA POR CALENDARIO ─────────────────────────────────

    /**
     * Genera los ciclos cuya fecha de inicio ya llegó, independiente de si
     * el ciclo anterior fue cerrado o no. Con catch-up: si pasaron varios
     * períodos sin visitar el sistema, genera todos los ciclos atrasados.
     * Se invoca al cargar el tablero principal y el módulo recurrentes.
     */
    public function generarCiclosPendientes(): int
    {
        // Fecha desde MySQL: única fuente de verdad (evita desfase de timezone con PHP)
        $hoy = $this->conn->query("SELECT CURDATE() AS c")->fetch_assoc()['c'];
        $generadas = 0;

        // Plantillas activas cuyo último ciclo ya terminó (el siguiente debió iniciar)
        $res = $this->conn->query("
            SELECT tr.id AS rid
            FROM tareas_recurrentes tr
            JOIN instancias_recurrentes i ON i.recurrente_id = tr.id
            WHERE tr.activo = 1
            GROUP BY tr.id
            HAVING DATE_ADD(MAX(i.fecha_termino), INTERVAL 1 DAY) <= '$hoy'
        ");
        if (!$res) return 0;

        foreach ($res->fetch_all(MYSQLI_ASSOC) as $r) {
            $rid = (int)$r['rid'];
            $finAnterior = '';

            // Catch-up con tope de seguridad
            for ($guard = 0; $guard < 60; $guard++) {
                $ult = $this->conn->query("
                    SELECT id, fecha_termino FROM instancias_recurrentes
                    WHERE recurrente_id = $rid
                    ORDER BY fecha_termino DESC LIMIT 1
                ")->fetch_assoc();
                if (!$ult || $ult['fecha_termino'] === $finAnterior) break; // sin progreso
                $finAnterior = $ult['fecha_termino'];

                $nextInicio = date('Y-m-d', strtotime($ult['fecha_termino'] . ' +1 day'));
                if ($nextInicio > $hoy) break;

                // Una plantilla con datos corruptos no debe tumbar el tablero
                try {
                    $this->generarSiguienteInstancia((int)$ult['id']);
                    $generadas++;
                } catch (Throwable $e) {
                    error_log("generarCiclosPendientes: plantilla $rid falló — " . $e->getMessage());
                    break;
                }
            }
        }

        return $generadas;
    }

    // ── GENERAR SIGUIENTE INSTANCIA ───────────────────────────────────────────

    private function generarSiguienteInstancia(int $instanciaId): void
    {
        // Traer la instancia que se acaba de cerrar
        $stmt = $this->conn->prepare("SELECT * FROM instancias_recurrentes WHERE id = ?");
        $stmt->bind_param('i', $instanciaId);
        $stmt->execute();
        $inst = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$inst) return;

        $rid = (int)$inst['recurrente_id'];

        // Traer plantilla
        $stmt = $this->conn->prepare("SELECT * FROM tareas_recurrentes WHERE id = ? AND activo = 1");
        $stmt->bind_param('i', $rid);
        $stmt->execute();
        $tr = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$tr) return;

        // Calcular fechas de la nueva instancia
        $finActual = new DateTime($inst['fecha_termino']);
        $nuevaInicio = (clone $finActual)->modify('+1 day');
        $nuevaFin    = (clone $nuevaInicio)->modify('+' . ((int)$tr['duracion_dias'] - 1) . ' days');

        $fechaInicioStr = $nuevaInicio->format('Y-m-d');
        $fechaFinStr    = $nuevaFin->format('Y-m-d');

        // Verificar que no exista ya una instancia solapada
        $stmt = $this->conn->prepare("
            SELECT id FROM instancias_recurrentes
            WHERE recurrente_id = ? AND fecha_inicio = ? LIMIT 1
        ");
        $stmt->bind_param('is', $rid, $fechaInicioStr);
        $stmt->execute();
        $existe = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($existe) return;

        // Encargado: mismo que la instancia cerrada
        $encId = (int)$inst['encargado_id'];
        // Prioridad: heredada de la plantilla (fallback Normal si la columna no existe)
        $prioridad = in_array($tr['prioridad'] ?? '', ['Normal', 'Importante', 'Alta'], true)
                     ? $tr['prioridad'] : 'Normal';

        // Insertar nueva instancia
        $stmt = $this->conn->prepare("
            INSERT INTO instancias_recurrentes
                (recurrente_id, encargado_id, prioridad, fecha_inicio, fecha_termino, estado, generada_auto)
            VALUES (?, ?, ?, ?, ?, 'pendiente', 1)
        ");
        $stmt->bind_param('iisss', $rid, $encId, $prioridad, $fechaInicioStr, $fechaFinStr);
        $stmt->execute();
        $nuevaInstanciaId = (int)$stmt->insert_id;
        $stmt->close();

        if ($nuevaInstanciaId <= 0) return;

        // Copiar participantes desde la plantilla a la nueva instancia
        $stmt = $this->conn->prepare("SELECT usuario_id FROM participantes_recurrentes WHERE recurrente_id = ?");
        $stmt->bind_param('i', $rid);
        $stmt->execute();
        $parts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($parts as $pr) {
            $pid = (int)$pr['usuario_id'];
            if ($pid <= 0 || $pid === $encId) continue;
            $stmt = $this->conn->prepare("
                INSERT IGNORE INTO participantes_instancias_recurrentes (instancia_id, usuario_id) VALUES (?, ?)
            ");
            $stmt->bind_param('ii', $nuevaInstanciaId, $pid);
            $stmt->execute();
            $stmt->close();
        }

        // Copiar subtareas desde la plantilla
        $stmt = $this->conn->prepare("
            SELECT * FROM subtareas_recurrentes_plantilla
            WHERE recurrente_id = ? AND activo = 1
            ORDER BY orden ASC
        ");
        $stmt->bind_param('i', $rid);
        $stmt->execute();
        $plantillaSubs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($plantillaSubs as $sub) {
            $subEncId = (int)($sub['encargado_id'] ?: $encId);
            $stmt = $this->conn->prepare("
                INSERT INTO subtareas_recurrentes
                    (instancia_id, recurrente_id, nombre, encargado_id, orden)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('iisii', $nuevaInstanciaId, $rid, $sub['nombre'], $subEncId, $sub['orden']);
            $stmt->execute();
            $stmt->close();
        }

        // Materializar el nuevo ciclo como tarea del tablero principal
        $partIds = array_map(fn($p) => (int)$p['usuario_id'], $parts);
        $this->materializarTarea($nuevaInstanciaId, $tr, $encId, $prioridad, $fechaInicioStr, $fechaFinStr, $partIds);
    }

    // ── MATERIALIZAR INSTANCIA COMO TAREA DEL TABLERO ─────────────────────────

    /**
     * Crea la tarea "real" en el tablero principal para una instancia recurrente.
     * Así hereda toda la lógica de permisos, comentarios, archivos y ACL
     * de las tareas normales. El enlace queda en tareas.instancia_recurrente_id.
     */
    private function materializarTarea(
        int $instanciaId,
        array $tr,
        int $encargadoId,
        string $prioridad,
        string $fechaInicio,
        string $fechaFin,
        array $participantes
    ): int {
        // Nombres de catálogo (columnas legacy de texto en tareas)
        $proyectoId = (int)($tr['proyecto_id'] ?? 0);
        $grupoId    = !empty($tr['grupo_id']) ? (int)$tr['grupo_id'] : null;

        $proyectoNombre = '';
        if ($proyectoId > 0) {
            $stmt = $this->conn->prepare("SELECT nombre FROM proyectos WHERE id = ? LIMIT 1");
            $stmt->bind_param('i', $proyectoId);
            $stmt->execute();
            $proyectoNombre = $stmt->get_result()->fetch_assoc()['nombre'] ?? '';
            $stmt->close();
        }

        $grupoNombre = '';
        if ($grupoId) {
            $stmt = $this->conn->prepare("SELECT nombre FROM grupos WHERE id = ? LIMIT 1");
            $stmt->bind_param('i', $grupoId);
            $stmt->execute();
            $grupoNombre = $stmt->get_result()->fetch_assoc()['nombre'] ?? '';
            $stmt->close();
        }

        $descripcion = (string)($tr['nombre'] ?? '');
        $creadoPor   = !empty($tr['creado_por']) ? (int)$tr['creado_por'] : null;

        // Defensa FK: si el encargado/creador ya no existe en usuarios, usar NULL
        $existeUsuario = function (int $id): bool {
            $st = $this->conn->prepare("SELECT 1 FROM usuarios WHERE id = ? LIMIT 1");
            $st->bind_param('i', $id);
            $st->execute();
            $ok = (bool)$st->get_result()->fetch_row();
            $st->close();
            return $ok;
        };
        $encargadoIdIns = ($encargadoId > 0 && $existeUsuario($encargadoId)) ? $encargadoId : null;
        if ($creadoPor !== null && !$existeUsuario($creadoPor)) $creadoPor = null;
        $participantes = array_values(array_filter(
            array_map('intval', $participantes),
            fn($p) => $p > 0 && $p !== $encargadoIdIns && $existeUsuario($p)
        ));

        $stmt = $this->conn->prepare("
            INSERT INTO tareas
                (proyecto_nombre, proyecto_id, descripcion, grupo, grupo_id,
                 fecha_inicio, fecha_termino, estado, prioridad, asignado_a,
                 creado_por, instancia_recurrente_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'Asignado', ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            'sississsiii',
            $proyectoNombre,
            $proyectoId,
            $descripcion,
            $grupoNombre,
            $grupoId,
            $fechaInicio,
            $fechaFin,
            $prioridad,
            $encargadoIdIns,
            $creadoPor,
            $instanciaId
        );
        $stmt->execute();
        $tareaId = (int)$stmt->insert_id;
        $stmt->close();

        if ($tareaId <= 0) return 0;

        // Participantes → tarea_participantes (mismos permisos que tarea normal)
        foreach ($participantes as $pid) {
            $pid = (int)$pid;
            if ($pid <= 0 || $pid === $encargadoId) continue;
            $stmt = $this->conn->prepare("
                INSERT IGNORE INTO tarea_participantes (tarea_id, usuario_id) VALUES (?, ?)
            ");
            $stmt->bind_param('ii', $tareaId, $pid);
            $stmt->execute();
            $stmt->close();
        }

        // Subtareas del ciclo → subtareas reales de la tarea (aparecen en el detalle principal)
        $stmt = $this->conn->prepare("
            SELECT id, nombre, encargado_id, orden
            FROM subtareas_recurrentes
            WHERE instancia_id = ? AND estado != 'desactivada'
            ORDER BY orden ASC
        ");
        $stmt->bind_param('i', $instanciaId);
        $stmt->execute();
        $subsCiclo = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($subsCiclo as $sc) {
            $subEnc = (int)($sc['encargado_id'] ?: 0);
            if ($subEnc <= 0 || !$existeUsuario($subEnc)) $subEnc = (int)$encargadoIdIns;
            $this->materializarSubtarea($tareaId, (int)$sc['id'], $sc['nombre'],
                $subEnc, $fechaFin, (int)$sc['orden'], $creadoPor);
        }

        // Notificar al encargado y participantes del nuevo ciclo (igual que una asignación normal)
        if (function_exists('notif_crear')) {
            $msg = 'Se te asign&oacute; la tarea recurrente &quot;'
                 . htmlspecialchars($descripcion, ENT_QUOTES, 'UTF-8') . '&quot;';
            $notificados = [];
            if ($encargadoIdIns) {
                notif_crear($this->conn, $encargadoIdIns, 'asignacion', $tareaId, $msg);
                $notificados[] = $encargadoIdIns;
            }
            foreach ($participantes as $pid) {
                $pid = (int)$pid;
                if ($pid > 0 && !in_array($pid, $notificados, true)) {
                    notif_crear($this->conn, $pid, 'asignacion', $tareaId, $msg);
                    $notificados[] = $pid;
                }
            }
        }

        return $tareaId;
    }

    /**
     * Crea la subtarea "real" (tabla subtareas) espejo de una subtarea recurrente,
     * con su pivote de participantes. Enlace en subtareas.subtarea_recurrente_id.
     */
    private function materializarSubtarea(
        int $tareaId,
        int $subRecId,
        string $nombre,
        int $encargadoId,
        string $fechaTermino,
        int $orden,
        ?int $creadoPor
    ): int {
        $encId = $encargadoId > 0 ? $encargadoId : null;

        $stmt = $this->conn->prepare("
            INSERT INTO subtareas
                (tarea_id, subtarea_recurrente_id, creado_por, asignado_a, titulo, fecha_termino, estado, orden)
            VALUES (?, ?, ?, ?, ?, ?, 'pendiente', ?)
        ");
        $stmt->bind_param('iiiissi', $tareaId, $subRecId, $creadoPor, $encId, $nombre, $fechaTermino, $orden);
        $stmt->execute();
        $subId = (int)$stmt->insert_id;
        $stmt->close();

        if ($subId > 0 && $encId) {
            $stmt = $this->conn->prepare("
                INSERT INTO subtarea_participantes (id_subtarea, id_usuario, asignado_por) VALUES (?, ?, ?)
            ");
            $stmt->bind_param('iii', $subId, $encId, $creadoPor);
            $stmt->execute();
            $stmt->close();
        }

        return $subId;
    }

    /** Devuelve el id de la tarea del tablero vinculada a una instancia (0 si no hay). */
    public function tareaDeInstancia(int $instanciaId): int
    {
        $stmt = $this->conn->prepare("SELECT id FROM tareas WHERE instancia_recurrente_id = ? LIMIT 1");
        $stmt->bind_param('i', $instanciaId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int)($row['id'] ?? 0);
    }

    // ── CREAR NUEVA PLANTILLA (+ primera instancia) ───────────────────────────

    /**
     * Crea una plantilla recurrente nueva junto con su primera instancia.
     * $datos: nombre, descripcion, proyecto_id, frecuencia, duracion_dias, encargado_id, creado_por, fecha_inicio
     * $subtareasPlantilla: [['nombre' => ..., 'encargado_id' => ...], ...]
     * Retorna el recurrente_id creado.
     */
    public function crearPlantilla(array $datos, array $subtareasPlantilla): int
    {
        $grupoId   = !empty($datos['grupo_id']) ? (int)$datos['grupo_id'] : null;
        $paqueteId = !empty($datos['paquete_id']) ? (int)$datos['paquete_id'] : null;
        $prioridad = in_array($datos['prioridad'] ?? '', ['Normal', 'Importante', 'Alta'], true)
                     ? $datos['prioridad'] : 'Normal';

        $stmt = $this->conn->prepare("
            INSERT INTO tareas_recurrentes
                (nombre, descripcion, proyecto_id, grupo_id, paquete_id, frecuencia, duracion_dias, encargado_id, prioridad, creado_por)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param(
            'ssiiisiisi',
            $datos['nombre'],
            $datos['descripcion'],
            $datos['proyecto_id'],
            $grupoId,
            $paqueteId,
            $datos['frecuencia'],
            $datos['duracion_dias'],
            $datos['encargado_id'],
            $prioridad,
            $datos['creado_por']
        );
        $stmt->execute();
        $recurrenteId = (int)$stmt->insert_id;
        $stmt->close();

        // Participantes extra de la plantilla (además del encargado principal)
        $participantes = array_unique(array_filter(array_map('intval', $datos['participantes'] ?? [])));
        foreach ($participantes as $pid) {
            if ($pid <= 0 || $pid === (int)$datos['encargado_id']) continue;
            $stmt = $this->conn->prepare("
                INSERT IGNORE INTO participantes_recurrentes (recurrente_id, usuario_id) VALUES (?, ?)
            ");
            $stmt->bind_param('ii', $recurrenteId, $pid);
            $stmt->execute();
            $stmt->close();
        }

        $orden = 0;
        foreach ($subtareasPlantilla as $sub) {
            $nombreSub = trim($sub['nombre'] ?? '');
            if ($nombreSub === '') continue;

            $encSub = !empty($sub['encargado_id']) ? (int)$sub['encargado_id'] : null;

            $stmt = $this->conn->prepare("
                INSERT INTO subtareas_recurrentes_plantilla
                    (recurrente_id, nombre, encargado_id, orden)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->bind_param('isii', $recurrenteId, $nombreSub, $encSub, $orden);
            $stmt->execute();
            $stmt->close();
            $orden++;
        }

        // Primera instancia
        $fechaInicio = $datos['fecha_inicio'];
        $inicio = new DateTime($fechaInicio);
        $fin    = (clone $inicio)->modify('+' . ((int)$datos['duracion_dias'] - 1) . ' days');

        $fechaInicioStr = $inicio->format('Y-m-d');
        $fechaFinStr    = $fin->format('Y-m-d');

        $stmt = $this->conn->prepare("
            INSERT INTO instancias_recurrentes
                (recurrente_id, encargado_id, prioridad, fecha_inicio, fecha_termino, estado, generada_auto)
            VALUES (?, ?, ?, ?, ?, 'pendiente', 0)
        ");
        $encId = (int)$datos['encargado_id'];
        $stmt->bind_param('iisss', $recurrenteId, $encId, $prioridad, $fechaInicioStr, $fechaFinStr);
        $stmt->execute();
        $instanciaId = (int)$stmt->insert_id;
        $stmt->close();

        // Copiar participantes a la primera instancia
        foreach ($participantes as $pid) {
            if ($pid <= 0 || $pid === $encId) continue;
            $stmt = $this->conn->prepare("
                INSERT IGNORE INTO participantes_instancias_recurrentes (instancia_id, usuario_id) VALUES (?, ?)
            ");
            $stmt->bind_param('ii', $instanciaId, $pid);
            $stmt->execute();
            $stmt->close();
        }

        // Copiar subtareas de plantilla a la primera instancia
        $stmt = $this->conn->prepare("
            SELECT * FROM subtareas_recurrentes_plantilla
            WHERE recurrente_id = ? AND activo = 1
            ORDER BY orden ASC
        ");
        $stmt->bind_param('i', $recurrenteId);
        $stmt->execute();
        $plantillaSubs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($plantillaSubs as $sub) {
            $subEncId = (int)($sub['encargado_id'] ?: $encId);
            $stmt = $this->conn->prepare("
                INSERT INTO subtareas_recurrentes
                    (instancia_id, recurrente_id, nombre, encargado_id, orden)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('iisii', $instanciaId, $recurrenteId, $sub['nombre'], $subEncId, $sub['orden']);
            $stmt->execute();
            $stmt->close();
        }

        // Materializar la primera instancia como tarea del tablero principal
        $this->materializarTarea($instanciaId, $datos, $encId, $prioridad, $fechaInicioStr, $fechaFinStr, $participantes);

        return $recurrenteId;
    }

    // ── REASIGNAR ENCARGADO ───────────────────────────────────────────────────

    /**
     * Cambia el encargado de una instancia.
     * $alcance: 'puntual' = solo esta instancia | 'permanente' = esta + plantilla + futuras
     */
    public function reasignarEncargado(int $instanciaId, int $nuevoEncId, string $alcance): bool
    {
        // Actualizar esta instancia siempre
        $stmt = $this->conn->prepare("
            UPDATE instancias_recurrentes SET encargado_id = ? WHERE id = ?
        ");
        $stmt->bind_param('ii', $nuevoEncId, $instanciaId);
        $stmt->execute();
        $stmt->close();

        if ($alcance === 'permanente') {
            // Traer recurrente_id y fecha_inicio de esta instancia
            $stmt = $this->conn->prepare("SELECT recurrente_id, fecha_inicio FROM instancias_recurrentes WHERE id = ?");
            $stmt->bind_param('i', $instanciaId);
            $stmt->execute();
            $inst = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($inst) {
                $rid = (int)$inst['recurrente_id'];

                // Actualizar plantilla
                $stmt = $this->conn->prepare("UPDATE tareas_recurrentes SET encargado_id = ? WHERE id = ?");
                $stmt->bind_param('ii', $nuevoEncId, $rid);
                $stmt->execute();
                $stmt->close();

                // Actualizar todas las instancias futuras (no cerradas)
                $stmt = $this->conn->prepare("
                    UPDATE instancias_recurrentes
                    SET encargado_id = ?
                    WHERE recurrente_id = ? AND fecha_inicio >= ? AND estado != 'cerrada'
                ");
                $stmt->bind_param('iis', $nuevoEncId, $rid, $inst['fecha_inicio']);
                $stmt->execute();
                $stmt->close();
            }
        }

        return true;
    }

    // ── TOGGLE SUBTAREA ───────────────────────────────────────────────────────

    public function toggleSubtarea(int $subtareaId, int $usuarioId): array
    {
        $stmt = $this->conn->prepare("SELECT estado FROM subtareas_recurrentes WHERE id = ?");
        $stmt->bind_param('i', $subtareaId);
        $stmt->execute();
        $sub = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$sub) return ['ok' => false, 'msg' => 'No encontrada'];

        $nuevoEstado = $sub['estado'] === 'completada' ? 'pendiente' : 'completada';
        $completadaEn = $nuevoEstado === 'completada' ? date('Y-m-d H:i:s') : null;

        $stmt = $this->conn->prepare("
            UPDATE subtareas_recurrentes
            SET estado = ?, completada_en = ?, completada_por = ?
            WHERE id = ?
        ");
        $stmt->bind_param('ssii', $nuevoEstado, $completadaEn, $usuarioId, $subtareaId);
        $stmt->execute();
        $stmt->close();

        // Espejo en la subtarea real del tablero principal
        $estadoTablero = $nuevoEstado === 'completada' ? 'terminada' : 'pendiente';
        $stmt = $this->conn->prepare("
            UPDATE subtareas SET estado = ?, completed_at = ? WHERE subtarea_recurrente_id = ?
        ");
        $stmt->bind_param('ssi', $estadoTablero, $completadaEn, $subtareaId);
        $stmt->execute();
        $stmt->close();

        return ['ok' => true, 'estado' => $nuevoEstado];
    }

    // ── CREAR SUBTAREA DEL CICLO (recurrente: plantilla + ciclo + tablero) ────

    /**
     * Crea una subtarea recurrente desde el detalle:
     *  - en la plantilla (los ciclos futuros la heredan)
     *  - en el ciclo actual
     *  - en la tarea materializada del tablero (si existe)
     */
    public function crearSubtareaCiclo(int $instanciaId, string $nombre, int $encargadoId = 0, int $creadoPor = 0): array
    {
        $nombre = trim($nombre);
        if ($nombre === '') return ['ok' => false, 'msg' => 'Nombre vacío'];

        $stmt = $this->conn->prepare("SELECT recurrente_id, encargado_id, fecha_termino FROM instancias_recurrentes WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $instanciaId);
        $stmt->execute();
        $inst = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$inst) return ['ok' => false, 'msg' => 'Instancia no encontrada'];

        $rid   = (int)$inst['recurrente_id'];
        $encId = $encargadoId > 0 ? $encargadoId : (int)$inst['encargado_id'];

        // Orden siguiente dentro del ciclo
        $res   = $this->conn->query("SELECT COALESCE(MAX(orden),0)+1 AS o FROM subtareas_recurrentes WHERE instancia_id = " . (int)$instanciaId);
        $orden = (int)($res->fetch_assoc()['o'] ?? 1);

        // 1) Plantilla — ciclos futuros la heredan
        $encPlantilla = $encargadoId > 0 ? $encargadoId : null;
        $stmt = $this->conn->prepare("
            INSERT INTO subtareas_recurrentes_plantilla (recurrente_id, nombre, encargado_id, orden, activo)
            VALUES (?, ?, ?, ?, 1)
        ");
        $stmt->bind_param('isii', $rid, $nombre, $encPlantilla, $orden);
        $stmt->execute();
        $stmt->close();

        // 2) Ciclo actual
        $stmt = $this->conn->prepare("
            INSERT INTO subtareas_recurrentes (instancia_id, recurrente_id, nombre, encargado_id, orden)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->bind_param('iisii', $instanciaId, $rid, $nombre, $encId, $orden);
        $stmt->execute();
        $subRecId = (int)$stmt->insert_id;
        $stmt->close();

        // 3) Tarea materializada del tablero (si existe)
        $tareaId = $this->tareaDeInstancia($instanciaId);
        if ($tareaId > 0) {
            $this->materializarSubtarea($tareaId, $subRecId, $nombre, $encId, $inst['fecha_termino'], $orden,
                $creadoPor > 0 ? $creadoPor : null);
        }

        return ['ok' => true, 'id' => $subRecId, 'nombre' => $nombre, 'encargado_id' => $encId];
    }

    // ── ACTIVAR / DESACTIVAR SUBTAREA DEL CICLO ───────────────────────────────

    /**
     * Alterna pendiente ↔ desactivada. Afecta:
     *  - el ciclo actual (estado)
     *  - la plantilla (activo — los ciclos futuros la omiten/incluyen)
     *  - la subtarea espejo del tablero (se elimina / se recrea)
     */
    public function toggleActivoSubtareaCiclo(int $subRecId): array
    {
        $stmt = $this->conn->prepare("
            SELECT sr.*, i.fecha_termino AS inst_fecha_termino
            FROM subtareas_recurrentes sr
            JOIN instancias_recurrentes i ON i.id = sr.instancia_id
            WHERE sr.id = ? LIMIT 1
        ");
        $stmt->bind_param('i', $subRecId);
        $stmt->execute();
        $sub = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$sub) return ['ok' => false, 'msg' => 'No encontrada'];

        $rid      = (int)$sub['recurrente_id'];
        $activar  = $sub['estado'] === 'desactivada';
        $nuevoEstado = $activar ? 'pendiente' : 'desactivada';

        // 1) Ciclo actual
        $stmt = $this->conn->prepare("
            UPDATE subtareas_recurrentes
            SET estado = ?, completada_en = NULL, completada_por = NULL
            WHERE id = ?
        ");
        $stmt->bind_param('si', $nuevoEstado, $subRecId);
        $stmt->execute();
        $stmt->close();

        // 2) Plantilla (match por nombre dentro del mismo recurrente)
        $activo = $activar ? 1 : 0;
        $stmt = $this->conn->prepare("
            UPDATE subtareas_recurrentes_plantilla SET activo = ? WHERE recurrente_id = ? AND nombre = ?
        ");
        $stmt->bind_param('iis', $activo, $rid, $sub['nombre']);
        $stmt->execute();
        $stmt->close();

        // 3) Espejo en el tablero principal
        if ($activar) {
            $tareaId = $this->tareaDeInstancia((int)$sub['instancia_id']);
            if ($tareaId > 0) {
                // Recrear solo si no existe ya
                $stmt = $this->conn->prepare("SELECT id FROM subtareas WHERE subtarea_recurrente_id = ? LIMIT 1");
                $stmt->bind_param('i', $subRecId);
                $stmt->execute();
                $ya = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$ya) {
                    $this->materializarSubtarea($tareaId, $subRecId, $sub['nombre'],
                        (int)$sub['encargado_id'], $sub['inst_fecha_termino'], (int)$sub['orden'], null);
                }
            }
        } else {
            // Eliminar la espejo (y su pivote)
            $stmt = $this->conn->prepare("SELECT id FROM subtareas WHERE subtarea_recurrente_id = ?");
            $stmt->bind_param('i', $subRecId);
            $stmt->execute();
            $espejos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            foreach ($espejos as $e) {
                $eid = (int)$e['id'];
                $this->conn->query("DELETE FROM subtarea_participantes WHERE id_subtarea = $eid");
                $this->conn->query("DELETE FROM subtareas WHERE id = $eid");
            }
        }

        return ['ok' => true, 'estado' => $nuevoEstado];
    }

    // ── ELIMINAR SUBTAREA DEL CICLO (permanente) ──────────────────────────────

    /**
     * Elimina una subtarea recurrente de forma permanente:
     *  - del ciclo actual
     *  - de la plantilla (los ciclos futuros ya no la incluyen)
     *  - de la tarea espejo del tablero principal (+ pivote)
     * Los ciclos históricos cerrados conservan su registro.
     */
    public function eliminarSubtareaCiclo(int $subRecId): array
    {
        $stmt = $this->conn->prepare("SELECT nombre, recurrente_id FROM subtareas_recurrentes WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $subRecId);
        $stmt->execute();
        $sub = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$sub) return ['ok' => false, 'msg' => 'No encontrada'];

        $rid = (int)$sub['recurrente_id'];

        // 1) Espejo en el tablero (subtareas + pivote)
        $stmt = $this->conn->prepare("SELECT id FROM subtareas WHERE subtarea_recurrente_id = ?");
        $stmt->bind_param('i', $subRecId);
        $stmt->execute();
        $espejos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($espejos as $e) {
            $eid = (int)$e['id'];
            $this->conn->query("DELETE FROM subtarea_participantes WHERE id_subtarea = $eid");
            $this->conn->query("DELETE FROM subtareas WHERE id = $eid");
        }

        // 2) Plantilla (ciclos futuros) — match por nombre
        $stmt = $this->conn->prepare("
            DELETE FROM subtareas_recurrentes_plantilla WHERE recurrente_id = ? AND nombre = ?
        ");
        $stmt->bind_param('is', $rid, $sub['nombre']);
        $stmt->execute();
        $stmt->close();

        // 3) Ciclo actual
        $stmt = $this->conn->prepare("DELETE FROM subtareas_recurrentes WHERE id = ?");
        $stmt->bind_param('i', $subRecId);
        $stmt->execute();
        $ok = $stmt->affected_rows > 0;
        $stmt->close();

        return ['ok' => $ok];
    }

    // ── REASIGNAR ENCARGADO DE SUBTAREA DEL CICLO ─────────────────────────────

    /**
     * Cambia el encargado de una subtarea recurrente. Afecta:
     *  - el ciclo actual
     *  - la plantilla (los ciclos futuros nacen con el nuevo encargado)
     *  - la subtarea espejo del tablero (asignado_a + pivote)
     */
    public function reasignarSubtareaCiclo(int $subRecId, int $nuevoEncId): array
    {
        if ($nuevoEncId <= 0) return ['ok' => false, 'msg' => 'Encargado inválido'];

        $stmt = $this->conn->prepare("SELECT nombre, recurrente_id FROM subtareas_recurrentes WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $subRecId);
        $stmt->execute();
        $sub = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$sub) return ['ok' => false, 'msg' => 'No encontrada'];

        $rid = (int)$sub['recurrente_id'];

        // 1) Ciclo actual
        $stmt = $this->conn->prepare("UPDATE subtareas_recurrentes SET encargado_id = ? WHERE id = ?");
        $stmt->bind_param('ii', $nuevoEncId, $subRecId);
        $stmt->execute();
        $stmt->close();

        // 2) Plantilla (ciclos futuros)
        $stmt = $this->conn->prepare("
            UPDATE subtareas_recurrentes_plantilla SET encargado_id = ? WHERE recurrente_id = ? AND nombre = ?
        ");
        $stmt->bind_param('iis', $nuevoEncId, $rid, $sub['nombre']);
        $stmt->execute();
        $stmt->close();

        // 3) Espejo en el tablero: asignado_a + pivote de participantes
        $stmt = $this->conn->prepare("SELECT id FROM subtareas WHERE subtarea_recurrente_id = ?");
        $stmt->bind_param('i', $subRecId);
        $stmt->execute();
        $espejos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($espejos as $e) {
            $eid = (int)$e['id'];

            $stmt = $this->conn->prepare("UPDATE subtareas SET asignado_a = ? WHERE id = ?");
            $stmt->bind_param('ii', $nuevoEncId, $eid);
            $stmt->execute();
            $stmt->close();

            $stmt = $this->conn->prepare("DELETE FROM subtarea_participantes WHERE id_subtarea = ?");
            $stmt->bind_param('i', $eid);
            $stmt->execute();
            $stmt->close();

            $stmt = $this->conn->prepare("INSERT INTO subtarea_participantes (id_subtarea, id_usuario) VALUES (?, ?)");
            $stmt->bind_param('ii', $eid, $nuevoEncId);
            $stmt->execute();
            $stmt->close();
        }

        return ['ok' => true];
    }

    // ── LISTADO DE USUARIOS ASIGNABLES ────────────────────────────────────────

    public function getUsuariosAsignables(): array
    {
        $rid = (int)($_SESSION['rol_id'] ?? 0);
        $uid = (int)($_SESSION['usuario_id'] ?? 0);

        if ($rid === 1) {
            $res = $this->conn->query("SELECT id, nombre FROM usuarios ORDER BY nombre ASC");
        } else {
            $stmt = $this->conn->prepare("SELECT id, nombre FROM usuarios WHERE id = ? OR leader_id = ? ORDER BY nombre ASC");
            $stmt->bind_param('ii', $uid, $uid);
            $stmt->execute();
            $res = $stmt->get_result();
        }
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }

    // ── ELIMINAR INSTANCIA ────────────────────────────────────────────────────

    public function eliminarInstancia(int $instanciaId): bool
    {
        // Eliminar la tarea materializada en el tablero principal (y sus participantes)
        $tareaId = $this->tareaDeInstancia($instanciaId);
        if ($tareaId > 0) {
            // Pivote de subtareas (sin FK — limpiar antes del cascade)
            $stmt = $this->conn->prepare("
                DELETE sp FROM subtarea_participantes sp
                JOIN subtareas s ON s.id = sp.id_subtarea
                WHERE s.tarea_id = ?
            ");
            $stmt->bind_param('i', $tareaId);
            $stmt->execute();
            $stmt->close();

            $stmt = $this->conn->prepare("DELETE FROM tarea_participantes WHERE tarea_id = ?");
            $stmt->bind_param('i', $tareaId);
            $stmt->execute();
            $stmt->close();

            // FK CASCADE elimina también las subtareas espejo
            $stmt = $this->conn->prepare("DELETE FROM tareas WHERE id = ?");
            $stmt->bind_param('i', $tareaId);
            $stmt->execute();
            $stmt->close();
        }

        // Eliminar subtareas primero (FK)
        $stmt = $this->conn->prepare("DELETE FROM subtareas_recurrentes WHERE instancia_id = ?");
        $stmt->bind_param('i', $instanciaId);
        $stmt->execute();
        $stmt->close();

        // Eliminar participantes de la instancia
        $stmt = $this->conn->prepare("DELETE FROM participantes_instancias_recurrentes WHERE instancia_id = ?");
        $stmt->bind_param('i', $instanciaId);
        $stmt->execute();
        $stmt->close();

        $stmt = $this->conn->prepare("DELETE FROM instancias_recurrentes WHERE id = ?");
        $stmt->bind_param('i', $instanciaId);
        $stmt->execute();
        $ok = $stmt->affected_rows > 0;
        $stmt->close();
        return $ok;
    }

    /**
     * Elimina la tarea recurrente COMPLETA: la plantilla y TODOS sus ciclos
     * (pasados, cerrados y el actual), con sus tareas materializadas en el
     * tablero. A diferencia de eliminarInstancia() (que solo borra un ciclo
     * puntual), esto hace que la tarea recurrente deje de existir del todo
     * y no vuelva a generar ciclos nuevos.
     */
    public function eliminarPlantilla(int $recurrenteId): bool
    {
        $stmt = $this->conn->prepare("SELECT id FROM instancias_recurrentes WHERE recurrente_id = ?");
        $stmt->bind_param('i', $recurrenteId);
        $stmt->execute();
        $instancias = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($instancias as $inst) {
            $this->eliminarInstancia((int)$inst['id']);
        }

        $stmt = $this->conn->prepare("DELETE FROM participantes_recurrentes WHERE recurrente_id = ?");
        $stmt->bind_param('i', $recurrenteId);
        $stmt->execute();
        $stmt->close();

        $stmt = $this->conn->prepare("DELETE FROM subtareas_recurrentes_plantilla WHERE recurrente_id = ?");
        $stmt->bind_param('i', $recurrenteId);
        $stmt->execute();
        $stmt->close();

        $stmt = $this->conn->prepare("DELETE FROM tareas_recurrentes WHERE id = ?");
        $stmt->bind_param('i', $recurrenteId);
        $stmt->execute();
        $ok = $stmt->affected_rows > 0;
        $stmt->close();

        return $ok;
    }

    // ── ESTADÍSTICAS DEL MÓDULO (para panel) ─────────────────────────────────

    public function getStats(): array
    {
        $uid = (int)($_SESSION['usuario_id'] ?? 0);
        $rid = (int)($_SESSION['rol_id']     ?? 0);

        $where = $rid === 3 ? "AND i.encargado_id = $uid" : '';

        $sql = "
            SELECT
                COUNT(*) AS total,
                SUM(i.estado = 'vencida') AS vencidas,
                SUM(i.estado IN ('pendiente','en_curso') AND i.fecha_termino >= CURDATE()) AS activas,
                SUM(i.estado = 'cerrada') AS cerradas
            FROM instancias_recurrentes i
            JOIN tareas_recurrentes tr ON tr.id = i.recurrente_id AND tr.activo = 1
            WHERE i.estado != 'cerrada' $where
        ";
        $res = $this->conn->query($sql);
        return $res ? $res->fetch_assoc() : [];
    }

    // ════════════════════════════════════════════════════════════════════════
    // SECCIÓN 3.1 · CATÁLOGO DE PAQUETES DE TAREAS RECURRENTES
    // ════════════════════════════════════════════════════════════════════════
    // Un paquete es una plantilla de subtareas reutilizable (Contabilidad,
    // Remuneraciones, Patente Municipal, Impuestos Mensuales...). Administrable:
    // se pueden crear paquetes nuevos y editar/agregar/quitar sus subtareas.

    /** Lista los paquetes (solo activos por defecto) con su cantidad de subtareas. */
    public function listarPaquetes(bool $soloActivos = true): array
    {
        $where = $soloActivos ? 'WHERE p.activo = 1' : '';
        $sql = "
            SELECT p.*,
                   (SELECT COUNT(*) FROM paquetes_recurrentes_subtareas ps
                    WHERE ps.paquete_id = p.id AND ps.activo = 1) AS total_subtareas
            FROM paquetes_recurrentes p
            $where
            ORDER BY p.nombre ASC
        ";
        $res = $this->conn->query($sql);
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }

    /** Un paquete con sus subtareas (activas), en orden. */
    public function getPaquete(int $id): ?array
    {
        $stmt = $this->conn->prepare("SELECT * FROM paquetes_recurrentes WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $paquete = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$paquete) return null;

        $stmt = $this->conn->prepare("
            SELECT * FROM paquetes_recurrentes_subtareas
            WHERE paquete_id = ? AND activo = 1
            ORDER BY orden ASC
        ");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $paquete['subtareas'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $paquete;
    }

    /**
     * Crea un paquete nuevo con sus subtareas iniciales. Retorna el id creado.
     * El paquete es solo un catálogo de subtareas — la periodicidad la define
     * siempre la tarea recurrente a la que se aplica, no el paquete.
     */
    public function crearPaquete(string $nombre, ?string $descripcion, array $subtareas, int $creadoPor): int
    {
        $nombre = trim($nombre);
        if ($nombre === '') return 0;

        $stmt = $this->conn->prepare("
            INSERT INTO paquetes_recurrentes (nombre, descripcion, creado_por)
            VALUES (?, ?, ?)
        ");
        $stmt->bind_param('ssi', $nombre, $descripcion, $creadoPor);
        $stmt->execute();
        $paqueteId = (int)$stmt->insert_id;
        $stmt->close();

        if ($paqueteId <= 0) return 0;

        $orden = 1;
        foreach ($subtareas as $nombreSub) {
            $nombreSub = trim($nombreSub);
            if ($nombreSub === '') continue;
            $stmt = $this->conn->prepare("
                INSERT INTO paquetes_recurrentes_subtareas (paquete_id, nombre, orden) VALUES (?, ?, ?)
            ");
            $stmt->bind_param('isi', $paqueteId, $nombreSub, $orden);
            $stmt->execute();
            $stmt->close();
            $orden++;
        }

        return $paqueteId;
    }

    /** Edita nombre/descripción de un paquete existente. */
    public function editarPaquete(int $id, string $nombre, ?string $descripcion): bool
    {
        $nombre = trim($nombre);
        if ($nombre === '' || $id <= 0) return false;

        $stmt = $this->conn->prepare("
            UPDATE paquetes_recurrentes SET nombre = ?, descripcion = ? WHERE id = ?
        ");
        $stmt->bind_param('ssi', $nombre, $descripcion, $id);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    /** Activa/desactiva el paquete completo (deja de ofrecerse al crear, sin borrar histórico). */
    public function toggleActivoPaquete(int $id): array
    {
        $stmt = $this->conn->prepare("SELECT activo FROM paquetes_recurrentes WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) return ['ok' => false, 'msg' => 'No encontrado'];

        $nuevo = $row['activo'] ? 0 : 1;
        $stmt = $this->conn->prepare("UPDATE paquetes_recurrentes SET activo = ? WHERE id = ?");
        $stmt->bind_param('ii', $nuevo, $id);
        $stmt->execute();
        $stmt->close();

        return ['ok' => true, 'activo' => (bool)$nuevo];
    }

    /** Elimina un paquete y sus subtareas del catálogo (no afecta plantillas ya creadas). */
    public function eliminarPaquete(int $id): bool
    {
        $stmt = $this->conn->prepare("DELETE FROM paquetes_recurrentes_subtareas WHERE paquete_id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();

        $stmt = $this->conn->prepare("DELETE FROM paquetes_recurrentes WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $ok = $stmt->affected_rows > 0;
        $stmt->close();
        return $ok;
    }

    /** Agrega una subtarea suelta al catálogo de un paquete existente. */
    public function agregarSubtareaPaquete(int $paqueteId, string $nombre): array
    {
        $nombre = trim($nombre);
        if ($nombre === '' || $paqueteId <= 0) return ['ok' => false, 'msg' => 'Datos inválidos'];

        $res = $this->conn->query("
            SELECT COALESCE(MAX(orden),0)+1 AS o FROM paquetes_recurrentes_subtareas WHERE paquete_id = " . (int)$paqueteId
        );
        $orden = (int)($res->fetch_assoc()['o'] ?? 1);

        $stmt = $this->conn->prepare("
            INSERT INTO paquetes_recurrentes_subtareas (paquete_id, nombre, orden) VALUES (?, ?, ?)
        ");
        $stmt->bind_param('isi', $paqueteId, $nombre, $orden);
        $stmt->execute();
        $id = (int)$stmt->insert_id;
        $stmt->close();

        return ['ok' => $id > 0, 'id' => $id, 'nombre' => $nombre];
    }

    /** Edita el texto de una subtarea del catálogo. */
    public function editarSubtareaPaquete(int $subId, string $nombre): bool
    {
        $nombre = trim($nombre);
        if ($nombre === '' || $subId <= 0) return false;
        $stmt = $this->conn->prepare("UPDATE paquetes_recurrentes_subtareas SET nombre = ? WHERE id = ?");
        $stmt->bind_param('si', $nombre, $subId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    /** Quita (desactiva) una subtarea del catálogo del paquete — no la ofrece más, sin tocar plantillas ya aplicadas. */
    public function eliminarSubtareaPaquete(int $subId): bool
    {
        $stmt = $this->conn->prepare("DELETE FROM paquetes_recurrentes_subtareas WHERE id = ?");
        $stmt->bind_param('i', $subId);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}

// ── PUENTE: CERRAR CICLO RECURRENTE DESDE EL TABLERO PRINCIPAL ──────────────

/**
 * Si la tarea pertenece a un ciclo recurrente, cierra la instancia
 * y genera el siguiente ciclo (que se materializa como nueva tarea).
 * Llamar después de marcar una tarea como Terminado en el tablero.
 */
function recurrentes_cerrar_por_tarea(mysqli $conn, int $tarea_id, int $usuario_id): void
{
    $stmt = $conn->prepare("SELECT instancia_recurrente_id FROM tareas WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $tarea_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $instId = (int)($row['instancia_recurrente_id'] ?? 0);
    if ($instId <= 0) return;

    (new RecurrentesModel($conn))->cerrarInstancia($instId, $usuario_id, 'Cerrada desde el tablero principal');
}

/**
 * Espeja el estado de una subtarea del tablero hacia su subtarea recurrente.
 * Llamar después de cambiar el estado de una subtarea en el tablero principal.
 */
function recurrentes_sync_subtarea(mysqli $conn, int $subtarea_id, int $usuario_id): void
{
    $stmt = $conn->prepare("SELECT subtarea_recurrente_id, estado FROM subtareas WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $subtarea_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $srid = (int)($row['subtarea_recurrente_id'] ?? 0);
    if ($srid <= 0) return;

    $nuevo = ($row['estado'] === 'terminada') ? 'completada' : 'pendiente';
    $completadaEn = $nuevo === 'completada' ? date('Y-m-d H:i:s') : null;
    $completadaPor = $nuevo === 'completada' ? $usuario_id : null;

    $stmt = $conn->prepare("
        UPDATE subtareas_recurrentes
        SET estado = ?, completada_en = ?, completada_por = ?
        WHERE id = ? AND estado != 'desactivada'
    ");
    $stmt->bind_param('ssii', $nuevo, $completadaEn, $completadaPor, $srid);
    $stmt->execute();
    $stmt->close();
}
