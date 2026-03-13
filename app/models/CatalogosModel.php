<?php
// ===============================
// CATALOGOS (Proyectos / Grupos)
// Normalizado (trim + espacios + evita vacíos)
// ===============================

/**
 * Normaliza un nombre:
 * - trim
 * - colapsa espacios múltiples a uno
 * - deja string limpio
 */
function catalogo_normalizar_nombre(string $nombre): string {
  $nombre = trim($nombre);
  // reemplaza 2+ espacios (o tabs) por 1 espacio
  $nombre = preg_replace('/\s+/', ' ', $nombre);
  return trim($nombre);
}

function proyectos_listar($conn, $solo_activos = true) {
  $sql = "SELECT id, nombre, activo FROM proyectos";
  if ($solo_activos) $sql .= " WHERE activo = 1";
  $sql .= " ORDER BY nombre ASC";
  $res = $conn->query($sql);
  return $res ? $res : false;
}

function grupos_listar($conn, $solo_activos = true) {
  $sql = "SELECT id, nombre, activo FROM grupos";
  if ($solo_activos) $sql .= " WHERE activo = 1";
  $sql .= " ORDER BY nombre ASC";
  $res = $conn->query($sql);
  return $res ? $res : false;
}

function proyecto_crear($conn, $nombre) {
  $nombre = catalogo_normalizar_nombre((string)$nombre);
  if ($nombre === '') return false;

  $stmt = $conn->prepare("INSERT IGNORE INTO proyectos (nombre) VALUES (?)");
  if (!$stmt) return false;

  $stmt->bind_param("s", $nombre);
  $ok = $stmt->execute();
  $stmt->close();
  return $ok;
}

function grupo_crear($conn, $nombre) {
  $nombre = catalogo_normalizar_nombre((string)$nombre);
  if ($nombre === '') return false;

  $stmt = $conn->prepare("INSERT IGNORE INTO grupos (nombre) VALUES (?)");
  if (!$stmt) return false;

  $stmt->bind_param("s", $nombre);
  $ok = $stmt->execute();
  $stmt->close();
  return $ok;
}

function proyecto_toggle($conn, $id) {
  $id = (int)$id;
  if ($id <= 0) return false;

  $stmt = $conn->prepare("UPDATE proyectos SET activo = IF(activo=1,0,1) WHERE id=?");
  if (!$stmt) return false;

  $stmt->bind_param("i", $id);
  $ok = $stmt->execute();
  $stmt->close();
  return $ok;
}

function grupo_toggle($conn, $id) {
  $id = (int)$id;
  if ($id <= 0) return false;

  $stmt = $conn->prepare("UPDATE grupos SET activo = IF(activo=1,0,1) WHERE id=?");
  if (!$stmt) return false;

  $stmt->bind_param("i", $id);
  $ok = $stmt->execute();
  $stmt->close();
  return $ok;
}

function proyecto_por_id($conn, int $id) {
  $stmt = $conn->prepare("SELECT id, nombre, activo FROM proyectos WHERE id=? LIMIT 1");
  $stmt->bind_param("i", $id);
  $stmt->execute();
  $res = $stmt->get_result();
  return $res ? $res->fetch_assoc() : null;
}

function grupo_por_id($conn, int $id) {
  $stmt = $conn->prepare("SELECT id, nombre, activo FROM grupos WHERE id=? LIMIT 1");
  $stmt->bind_param("i", $id);
  $stmt->execute();
  $res = $stmt->get_result();
  return $res ? $res->fetch_assoc() : null;
}
