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
    $stmt->bind_param(
        "ssss",
        $data['nombre'],
        $data['email'],
        $data['password'], // hash
        $data['rol']
    );
    return $stmt->execute();
}

// Actualizar usuario (sin tocar password)
function usuario_actualizar($conn, $id, $data) {
    $stmt = $conn->prepare("UPDATE usuarios SET nombre=?, email=?, rol=? WHERE id=?");
    $stmt->bind_param("sssi", $data['nombre'], $data['email'], $data['rol'], $id);
    return $stmt->execute();
}

// Actualizar solo la contraseña
function usuario_actualizar_password($conn, $id, $hash) {
    $stmt = $conn->prepare("UPDATE usuarios SET password=?, requiere_cambio=0 WHERE id=?");
    $stmt->bind_param("si", $hash, $id);
    return $stmt->execute();
}

// Eliminar usuario
function usuario_eliminar($conn, $id) {
    $stmt = $conn->prepare("DELETE FROM usuarios WHERE id=?");
    $stmt->bind_param("i", $id);
    return $stmt->execute();
}
