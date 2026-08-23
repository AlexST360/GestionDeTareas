<?php
// ============================================================
// MODELO DE TAREAS (estable / sin catálogos duplicados)
// - Estados TAREA (case-sensitive): Asignado | En curso | Listo | Terminado
// - Estados SUBTAREA: pendiente | en_curso | terminada
// ============================================================

// ------------------------------------------------------------
// LISTAR TAREAS (búsqueda simple)
// ------------------------------------------------------------
function tareas_listar($conn, $q = null) {
  $sql = "SELECT * FROM tareas WHERE 1=1";
  $types = "";
  $params = [];

  if ($q) {
    $sql .= " AND (descripcion LIKE ? OR grupo LIKE ? OR proyecto_nombre LIKE ?)";
    $types = "sss";
    $like = "%$q%";
    $params = [$like, $like, $like];
  }

  $sql .= " ORDER BY fecha_termino IS NULL, fecha_termino ASC, id DESC";

  $stmt = $conn->prepare($sql);
  if ($types) $stmt->bind_param($types, ...$params);
  $stmt->execute();
  return $stmt->get_result();
}

// ------------------------------------------------------------
// OBTENER TAREA POR ID
// ------------------------------------------------------------
function tarea_por_id($conn, $id) {
    $sql = "
        SELECT
            t.*,
            u_asig.nombre   AS asignado_nombre,
            u_cierre.nombre AS cierre_manual_por_nombre
        FROM tareas t
        LEFT JOIN usuarios u_asig
            ON u_asig.id = t.asignado_a
        LEFT JOIN usuarios u_cierre
            ON u_cierre.id = t.cierre_manual_por
        WHERE t.id = ?
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) return null;

    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}



// ------------------------------------------------------------
// CREAR TAREA (devuelve ID o false)
// ------------------------------------------------------------
function tarea_crear($conn, $data) {
  $stmt = $conn->prepare(
    "INSERT INTO tareas
     (proyecto_nombre, proyecto_id, descripcion, grupo, grupo_id, fecha_inicio, fecha_termino, estado, prioridad, asignado_a, creado_por)
     VALUES (?,?,?,?,?,?,?,?,?,?,?)"
  );

  $asignado_a  = isset($data['asignado_a']) ? (int)$data['asignado_a'] : null;
  $proyecto_id = !empty($data['proyecto_id']) ? (int)$data['proyecto_id'] : null;
  $grupo_id    = !empty($data['grupo_id']) ? (int)$data['grupo_id'] : null;
  $creado_por  = !empty($data['creado_por']) ? (int)$data['creado_por'] : null;

  $stmt->bind_param(
    "sississssii",
    $data['proyecto_nombre'],
    $proyecto_id,
    $data['descripcion'],
    $data['grupo'],
    $grupo_id,
    $data['fecha_inicio'],
    $data['fecha_termino'],
    $data['estado'],
    $data['prioridad'],
    $asignado_a,
    $creado_por
  );

  $ok = $stmt->execute();
  if (!$ok) return false;

  $new_id = $conn->insert_id;
  return ($new_id > 0) ? (int)$new_id : false;
}

// ------------------------------------------------------------
// ACTUALIZAR TAREA
// ------------------------------------------------------------
function tarea_actualizar($conn, $id, $data) {
  $stmt = $conn->prepare(
    "UPDATE tareas SET
       proyecto_nombre=?, proyecto_id=?, descripcion=?, grupo=?, grupo_id=?,
       fecha_inicio=?, fecha_termino=?, estado=?, prioridad=?, asignado_a=?
     WHERE id=?"
  );

  $asignado_a  = isset($data['asignado_a']) ? (int)$data['asignado_a'] : null;
  $proyecto_id = !empty($data['proyecto_id']) ? (int)$data['proyecto_id'] : null;
  $grupo_id    = !empty($data['grupo_id']) ? (int)$data['grupo_id'] : null;

  $id = (int)$id;

  $stmt->bind_param(
    "sississssii",
    $data['proyecto_nombre'],
    $proyecto_id,
    $data['descripcion'],
    $data['grupo'],
    $grupo_id,
    $data['fecha_inicio'],
    $data['fecha_termino'],
    $data['estado'],
    $data['prioridad'],
    $asignado_a,
    $id
  );

  return $stmt->execute();
}

// ------------------------------------------------------------
// ELIMINAR TAREA
// ------------------------------------------------------------
function tarea_eliminar($conn, $id) {
  $stmt = $conn->prepare("DELETE FROM tareas WHERE id=?");
  $stmt->bind_param("i", $id);
  return $stmt->execute();
}

// ------------------------------------------------------------
// RESUMEN DE PROYECTOS (para la vista de "Proyectos")
// ------------------------------------------------------------
function tareas_resumen_proyectos($conn, $limit = 8, $rid = 1, $uid = 0) {
  $where  = ["proyecto_nombre IS NOT NULL", "proyecto_nombre <> ''", "estado NOT IN ('Terminado')"];
  $params = [];
  $types  = '';

  // Misma lógica de visibilidad que TareasController::list()
  if ($rid === 3 && $uid > 0) {
    $where[] = "(asignado_a = ? OR id IN (SELECT tarea_id FROM tarea_participantes WHERE usuario_id = ?))";
    $types  .= 'ii';
    $params[] = $uid;
    $params[] = $uid;
  } elseif ($rid === 2 && $uid > 0) {
    $where[] = "(asignado_a IN (SELECT id FROM usuarios WHERE leader_id = ? OR id = ?)
                 OR id IN (SELECT tp.tarea_id FROM tarea_participantes tp
                           JOIN usuarios u2 ON u2.id = tp.usuario_id
                           WHERE u2.leader_id = ? OR u2.id = ?))";
    $types  .= 'iiii';
    $params[] = $uid; $params[] = $uid;
    $params[] = $uid; $params[] = $uid;
  }

  $types  .= 'i';
  $params[] = $limit;

  $sql = "SELECT
            proyecto_nombre,
            MAX(proyecto_id) AS proyecto_id,
            COUNT(*) AS total,
            SUM(CASE WHEN fecha_termino IS NOT NULL AND fecha_termino < CURDATE()
                     THEN 1 ELSE 0 END) AS vencidas,
            SUM(CASE WHEN fecha_termino IS NOT NULL AND fecha_termino >= CURDATE()
                     THEN 1 ELSE 0 END) AS a_tiempo
          FROM tareas
          WHERE " . implode(' AND ', $where) . "
          GROUP BY proyecto_nombre
          HAVING total > 0
          ORDER BY vencidas DESC, total DESC, proyecto_nombre ASC
          LIMIT ?";

  $stmt = $conn->prepare($sql);
  if (!empty($params)) $stmt->bind_param($types, ...$params);
  $stmt->execute();
  return $stmt->get_result();
}

// ============================================================
// COMENTARIOS
// ============================================================

function comentarios_listar_modelo($conn, $tarea_id) {
  $stmt = $conn->prepare(
    "SELECT id, tarea_id, usuario_id, usuario, comentario, fecha, parent_id
     FROM comentarios
     WHERE tarea_id = ?
     ORDER BY
       (parent_id IS NOT NULL),  -- primero comentarios padre
       parent_id ASC,            -- luego agrupa respuestas
       fecha ASC, id ASC         -- orden natural
    "
  );
  $stmt->bind_param("i", $tarea_id);
  $stmt->execute();
  return $stmt->get_result(); //  sigue devolviendo mysqli_result
}


function comentario_crear_modelo($conn, $tarea_id, $usuario_nombre, $comentario) {
  $stmt = $conn->prepare(
    "INSERT INTO comentarios (tarea_id, usuario, comentario)
     VALUES (?,?,?)"
  );
  $stmt->bind_param("iss", $tarea_id, $usuario_nombre, $comentario);
  return $stmt->execute();
}

function comentario_eliminar($conn, $id, $tarea_id) {
  $stmt = $conn->prepare("DELETE FROM comentarios WHERE id=? AND tarea_id=?");
  $stmt->bind_param("ii", $id, $tarea_id);
  return $stmt->execute();
}

// ============================================================
// ADJUNTOS
// ============================================================

function adjuntos_listar($conn, $tarea_id) {
  $stmt = $conn->prepare(
    "SELECT * FROM adjuntos
     WHERE tarea_id=?
     ORDER BY fecha_subida DESC, id DESC"
  );
  $stmt->bind_param("i", $tarea_id);
  $stmt->execute();
  return $stmt->get_result();
}

function adjunto_registrar($conn, array $data) {
  $stmt = $conn->prepare(
    "INSERT INTO adjuntos
     (tarea_id, nombre_original, nombre_guardado, tipo, tamano)
     VALUES (?,?,?,?,?)"
  );
  $stmt->bind_param(
    "isssi",
    $data['tarea_id'],
    $data['nombre_original'],
    $data['nombre_guardado'],
    $data['tipo'],
    $data['tamano']
  );
  return $stmt->execute();
}

function adjunto_por_id($conn, $id) {
  $stmt = $conn->prepare("SELECT * FROM adjuntos WHERE id=?");
  $stmt->bind_param("i", $id);
  $stmt->execute();
  return $stmt->get_result()->fetch_assoc();
}

function adjunto_eliminar_registro($conn, $id, $tarea_id) {
  $stmt = $conn->prepare("DELETE FROM adjuntos WHERE id=? AND tarea_id=?");
  $stmt->bind_param("ii", $id, $tarea_id);
  return $stmt->execute();
}

// ── Adjuntos de subtarea ─────────────────────────────────
function adjuntos_listar_subtarea($conn, $tarea_id, $subtarea_id) {
  $stmt = $conn->prepare(
    "SELECT * FROM adjuntos
     WHERE tarea_id=? AND subtarea_id=?
     ORDER BY fecha_subida DESC, id DESC"
  );
  $stmt->bind_param("ii", $tarea_id, $subtarea_id);
  $stmt->execute();
  return $stmt->get_result();
}

function adjunto_registrar_subtarea($conn, array $data) {
  $stmt = $conn->prepare(
    "INSERT INTO adjuntos
     (tarea_id, subtarea_id, nombre_original, nombre_guardado, tipo, tamano)
     VALUES (?,?,?,?,?,?)"
  );
  $stmt->bind_param(
    "iisssi",
    $data['tarea_id'],
    $data['subtarea_id'],
    $data['nombre_original'],
    $data['nombre_guardado'],
    $data['tipo'],
    $data['tamano']
  );
  return $stmt->execute();
}

function adjunto_subtarea_por_id($conn, $id, $subtarea_id) {
  $stmt = $conn->prepare("SELECT * FROM adjuntos WHERE id=? AND subtarea_id=?");
  $stmt->bind_param("ii", $id, $subtarea_id);
  $stmt->execute();
  return $stmt->get_result()->fetch_assoc();
}

function adjunto_subtarea_eliminar($conn, $id, $subtarea_id) {
  $stmt = $conn->prepare("DELETE FROM adjuntos WHERE id=? AND subtarea_id=?");
  $stmt->bind_param("ii", $id, $subtarea_id);
  return $stmt->execute();
}

// ============================================================
// PARTICIPANTES
// ============================================================

function tarea_participantes_ids($conn, int $tarea_id): array {
  $stmt = $conn->prepare("SELECT usuario_id FROM tarea_participantes WHERE tarea_id=?");
  if (!$stmt) return [];
  $stmt->bind_param("i", $tarea_id);
  $stmt->execute();
  $res = $stmt->get_result();
  $stmt->close();

  $ids = [];
  if ($res) {
    while ($r = $res->fetch_assoc()) $ids[] = (int)$r['usuario_id'];
  }
  return $ids;
}

function tarea_participantes_set($conn, int $tarea_id, array $usuario_ids): bool {
  $clean = [];
  foreach ($usuario_ids as $id) {
    $id = (int)$id;
    if ($id > 0) $clean[$id] = true;
  }
  $ids = array_keys($clean);

  $stmt = $conn->prepare("DELETE FROM tarea_participantes WHERE tarea_id=?");
  if (!$stmt) return false;
  $stmt->bind_param("i", $tarea_id);
  $stmt->execute();
  $stmt->close();

  if (empty($ids)) return true;

  $stmt = $conn->prepare("INSERT INTO tarea_participantes (tarea_id, usuario_id) VALUES (?, ?)");
  if (!$stmt) return false;

  foreach ($ids as $uid) {
    $stmt->bind_param("ii", $tarea_id, $uid);
    if (!$stmt->execute()) { $stmt->close(); return false; }
  }
  $stmt->close();
  return true;
}

// ============================================================
// SUBTAREAS (Checklist dentro de tarea)
// ============================================================

// ✅ Trae también el nombre del creador (por si se usa fuera del SubtareasModel)
function subtareas_listar_por_tarea($conn, int $tarea_id) {
  $sql = "
    SELECT
      s.*,
      u.nombre AS creado_por_nombre,
      (
        SELECT GROUP_CONCAT(u2.nombre ORDER BY u2.nombre SEPARATOR ', ')
        FROM subtarea_participantes sp
        JOIN usuarios u2 ON u2.id = sp.id_usuario
        WHERE sp.id_subtarea = s.id
      ) AS asignado_nombre
    FROM subtareas s
    LEFT JOIN usuarios u ON u.id = s.creado_por
    WHERE s.tarea_id=?
    ORDER BY s.orden ASC, s.id ASC
  ";
  $stmt = $conn->prepare($sql);
  if (!$stmt) return false;
  $stmt->bind_param("i", $tarea_id);
  $stmt->execute();
  return $stmt->get_result();
}

function subtareas_stats($conn, int $tarea_id): array {
  $stmt = $conn->prepare("
    SELECT
      COUNT(*) AS total,
      SUM(CASE WHEN estado='terminada' THEN 1 ELSE 0 END) AS terminadas
    FROM subtareas
    WHERE tarea_id=?
  ");
  if (!$stmt) return ['total'=>0, 'terminadas'=>0];
  $stmt->bind_param("i", $tarea_id);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  return [
    'total' => (int)($row['total'] ?? 0),
    'terminadas' => (int)($row['terminadas'] ?? 0),
  ];
}

function subtarea_por_id($conn, int $id) {
  $stmt = $conn->prepare("SELECT * FROM subtareas WHERE id=?");
  if (!$stmt) return null;
  $stmt->bind_param("i", $id);
  $stmt->execute();
  return $stmt->get_result()->fetch_assoc();
}

function subtarea_obtener_tarea_id($conn, int $subtarea_id): ?int {
  $stmt = $conn->prepare("SELECT tarea_id FROM subtareas WHERE id=?");
  if (!$stmt) return null;
  $stmt->bind_param("i", $subtarea_id);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  return $row ? (int)$row['tarea_id'] : null;
}

//  FIX PRO: ahora acepta creado_por y lo inserta
function subtarea_crear($conn, int $tarea_id, string $titulo, ?string $descripcion = null, ?int $creado_por = null) {
  $titulo = trim($titulo);
  if ($titulo === '') return false;

  $stmtMax = $conn->prepare("SELECT COALESCE(MAX(orden),0)+1 AS next_orden FROM subtareas WHERE tarea_id=?");
  if (!$stmtMax) return false;
  $stmtMax->bind_param("i", $tarea_id);
  $stmtMax->execute();
  $next = (int)($stmtMax->get_result()->fetch_assoc()['next_orden'] ?? 1);
  $stmtMax->close();

  $cp = ($creado_por && $creado_por > 0) ? (int)$creado_por : null;

  $stmt = $conn->prepare("INSERT INTO subtareas (tarea_id, creado_por, titulo, descripcion, orden) VALUES (?,?,?,?,?)");
  if (!$stmt) return false;
  $stmt->bind_param("iissi", $tarea_id, $cp, $titulo, $descripcion, $next);

  $ok = $stmt->execute();
  $stmt->close();
  if (!$ok) return false;

  return (int)$conn->insert_id;
}

function subtarea_actualizar($conn, int $id, string $titulo, ?string $descripcion, string $estado): bool {
  $titulo = trim($titulo);
  if ($titulo === '') return false;

  $permitidos = ['pendiente','en_curso','terminada'];
  if (!in_array($estado, $permitidos, true)) $estado = 'pendiente';

  $completed_at = ($estado === 'terminada') ? date('Y-m-d H:i:s') : null;

  $stmt = $conn->prepare("UPDATE subtareas SET titulo=?, descripcion=?, estado=?, completed_at=? WHERE id=?");
  if (!$stmt) return false;
  $stmt->bind_param("ssssi", $titulo, $descripcion, $estado, $completed_at, $id);
  $ok = $stmt->execute();
  $stmt->close();
  return $ok;
}

function subtarea_cambiar_estado($conn, int $id, string $estado): bool {
  $permitidos = ['pendiente','en_curso','terminada'];
  if (!in_array($estado, $permitidos, true)) $estado = 'pendiente';

  $completed_at = ($estado === 'terminada') ? date('Y-m-d H:i:s') : null;

  $stmt = $conn->prepare("UPDATE subtareas SET estado=?, completed_at=? WHERE id=?");
  if (!$stmt) return false;
  $stmt->bind_param("ssi", $estado, $completed_at, $id);
  $ok = $stmt->execute();
  $stmt->close();
  return $ok;
}

function subtarea_eliminar($conn, int $id): bool {
  $stmt = $conn->prepare("DELETE FROM subtareas WHERE id=?");
  if (!$stmt) return false;
  $stmt->bind_param("i", $id);
  $ok = $stmt->execute();
  $stmt->close();
  return $ok;
}

function subtareas_reordenar($conn, int $tarea_id, array $ids_en_orden): bool {
  $orden = 1;
  $stmt = $conn->prepare("UPDATE subtareas SET orden=? WHERE id=? AND tarea_id=?");
  if (!$stmt) return false;

  foreach ($ids_en_orden as $sid) {
    $sid = (int)$sid;
    if ($sid <= 0) continue;
    $stmt->bind_param("iii", $orden, $sid, $tarea_id);
    if (!$stmt->execute()) { $stmt->close(); return false; }
    $orden++;
  }
  $stmt->close();
  return true;
}

// ============================================================
// LÓGICA CENTRAL: recalcular estado tarea por subtareas
// - Autocierra solo si cierre_manual=0
// ============================================================

function tarea_recalcular_progreso_y_estado($conn, int $tarea_id): void {
  //  Se mantiene por compatibilidad futura, pero NO cambia estado de la tarea.
  // Regla: la tarea principal se cierra SOLO con tarea_cerrar_manual() (botón Terminar tarea).
  return;
}


// ============================================================
// CIERRE MANUAL (Líder/Admin) - helpers
// ============================================================

function tarea_cerrar_manual($conn, int $tarea_id, int $user_id): bool {
  $now = date('Y-m-d H:i:s');
  $stmt = $conn->prepare("
    UPDATE tareas
    SET estado='Terminado',
        cierre_manual=1,
        cierre_manual_por=?,
        cierre_manual_en=?
    WHERE id=?
  ");
  if (!$stmt) return false;
  $stmt->bind_param("isi", $user_id, $now, $tarea_id);
  $ok = $stmt->execute();
  $stmt->close();
  return $ok;
}

function tarea_reabrir($conn, int $tarea_id): bool {
  $stmt = $conn->prepare("
    UPDATE tareas
    SET estado='En curso',
        cierre_manual=0,
        cierre_manual_por=NULL,
        cierre_manual_en=NULL
    WHERE id=?
  ");
  if (!$stmt) return false;
  $stmt->bind_param("i", $tarea_id);
  $ok = $stmt->execute();
  $stmt->close();
  return $ok;
}
