<?php
// ============================================================
// MODELO DE USUARIOS - Sistema Fuentes Bros
// ============================================================

// Listar todos los usuarios (admin)
function usuarios_listar($conn) {
    return $conn->query("SELECT id, nombre, email, rol, creado_en FROM usuarios ORDER BY id DESC");
}

// Obtener usuario por ID
function usuario_por_id($conn, $id) {
    $stmt = $conn->prepare("SELECT * FROM usuarios WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

// Crear usuario
function usuario_crear($conn, $data) {
    $stmt = $conn->prepare("INSERT INTO usuarios (nombre, email, password, rol, requiere_cambio) VALUES (?,?,?,?,0)");
    if (!$stmt) return false;
    $stmt->bind_param(
        "ssss",
        $data['nombre'],
        $data['email'],
        $data['password'], // hash
        $data['rol']
    );
    try {
        return $stmt->execute();
    } catch (Throwable $e) {
        error_log('[UsuariosModel] usuario_crear: ' . $e->getMessage());
        return false;
    }
}

// Actualizar usuario (sin tocar password)
function usuario_actualizar($conn, $id, $data) {
    $stmt = $conn->prepare("UPDATE usuarios SET nombre=?, email=?, rol=? WHERE id=?");
    if (!$stmt) return false;
    $stmt->bind_param("sssi", $data['nombre'], $data['email'], $data['rol'], $id);
    try {
        return $stmt->execute();
    } catch (Throwable $e) {
        error_log('[UsuariosModel] usuario_actualizar: ' . $e->getMessage());
        return false;
    }
}

// Actualizar solo la contraseña
function usuario_actualizar_password($conn, $id, $hash) {
    $stmt = $conn->prepare("UPDATE usuarios SET password=?, requiere_cambio=0 WHERE id=?");
    if (!$stmt) return false;
    $stmt->bind_param("si", $hash, $id);
    try {
        return $stmt->execute();
    } catch (Throwable $e) {
        error_log('[UsuariosModel] usuario_actualizar_password: ' . $e->getMessage());
        return false;
    }
}

// Verificar si un usuario tiene dependencias que impiden eliminarlo.
// Retorna string con el motivo si hay bloqueo, o null si se puede eliminar.
function usuario_bloqueo_eliminar($conn, $id): ?string {
    // Tareas activas asignadas (FK RESTRICT) — excluye Terminado
    $st = $conn->prepare("SELECT COUNT(*) FROM tareas WHERE asignado_a = ? AND estado != 'Terminado'");
    if ($st) {
        $st->bind_param("i", $id);
        $st->execute();
        $st->bind_result($cnt);
        $st->fetch();
        $st->close();
        if ($cnt > 0) {
            return "El usuario tiene {$cnt} tarea(s) activa(s) asignada(s). Reasígnalas o márcalas como Terminado antes de eliminarlo.";
        }
    }

    // Usuario es líder de otros (FK RESTRICT)
    $st2 = $conn->prepare("SELECT COUNT(*) FROM usuarios WHERE leader_id = ?");
    if ($st2) {
        $st2->bind_param("i", $id);
        $st2->execute();
        $st2->bind_result($cnt2);
        $st2->fetch();
        $st2->close();
        if ($cnt2 > 0) {
            return "El usuario es líder de {$cnt2} usuario(s). Cambia su líder antes de eliminarlo.";
        }
    }

    return null;
}

// Desasociar al usuario de sus tareas terminadas (SET NULL en asignado_a)
// para que la FK no bloquee el DELETE. Solo toca tareas Terminado.
function usuario_limpiar_tareas_terminadas($conn, $id): bool {
    $st = $conn->prepare("UPDATE tareas SET asignado_a = NULL WHERE asignado_a = ? AND estado = 'Terminado'");
    if (!$st) return false;
    $st->bind_param("i", $id);
    $ok = $st->execute();
    $st->close();
    return $ok;
}

// Eliminar usuario
function usuario_eliminar($conn, $id) {
    $stmt = $conn->prepare("DELETE FROM usuarios WHERE id=?");
    if (!$stmt) return false;
    $stmt->bind_param("i", $id);
    try {
        return $stmt->execute();
    } catch (Throwable $e) {
        error_log('[UsuariosModel] usuario_eliminar: ' . $e->getMessage());
        return false;
    }
}
