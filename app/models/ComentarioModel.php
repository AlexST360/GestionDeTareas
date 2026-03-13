<?php

// Crear comentario nuevo
function crearComentario(mysqli $conn, int $tareaId, ?int $usuarioId, string $usuarioNombre, string $comentario): bool {
    $sql = "INSERT INTO comentarios (tarea_id, usuario_id, usuario, comentario)
            VALUES (?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }

    // i = int, i = int, s = string, s = string
    $stmt->bind_param('iiss', $tareaId, $usuarioId, $usuarioNombre, $comentario);
    return $stmt->execute();
}

// Obtener comentarios por tarea
function obtenerComentariosPorTarea(mysqli $conn, int $tareaId) {
    $sql = "SELECT id, tarea_id, usuario_id, usuario, comentario, fecha
            FROM comentarios
            WHERE tarea_id = ?
            ORDER BY fecha ASC";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('i', $tareaId);
    $stmt->execute();
    return $stmt->get_result();
}
