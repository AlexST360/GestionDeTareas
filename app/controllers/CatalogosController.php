<?php
// ============================================================
// CatalogosController.php
// Admin/Líder: CRUD simple de Proyectos y Grupos
// ============================================================

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/acl.php';
require_once __DIR__ . '/../models/CatalogosModel.php';
require_once __DIR__ . '/../core/Controller.php';

require_login();
require_role([1,2]);

$action = $_GET['action'] ?? 'list';

class CatalogosController extends Controller
{
  public function list($conn, $msg = null, $err = null)
  {
    $proyectos = proyectos_listar($conn, false);
    $grupos    = grupos_listar($conn, false);

    $this->view('catalogos/index', compact('proyectos', 'grupos', 'msg', 'err'));
  }
}

$controller = new CatalogosController();

if ($action === 'list') {
  $controller->list($conn, $_GET['msg'] ?? null, $_GET['err'] ?? null);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  error_app("Método no permitido", "Solicitud inválida.", 405);
}

if (!csrf_check($_POST['csrf'] ?? '')) error_app('CSRF inválido', 'Solicitud inválida.', 403);

if ($action === 'create_project') {
  $nombre = limpiar($_POST['nombre'] ?? '');
  if ($nombre === '') {
    header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&err=Nombre%20inv%C3%A1lido");
    exit;
  }

  $ok = proyecto_crear($conn, $nombre);
  header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&msg=" . ($ok ? "Proyecto%20creado" : "No%20se%20pudo%20crear"));
  exit;
}

if ($action === 'create_group') {
  $nombre = limpiar($_POST['nombre'] ?? '');
  if ($nombre === '') {
    header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&err=Nombre%20inv%C3%A1lido");
    exit;
  }

  $ok = grupo_crear($conn, $nombre);
  header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&msg=" . ($ok ? "Grupo%20creado" : "No%20se%20pudo%20crear"));
  exit;
}

if ($action === 'toggle_project') {
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);
  proyecto_toggle($conn, $id);
  header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&msg=Estado%20de%20proyecto%20actualizado");
  exit;
}

if ($action === 'toggle_group') {
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);
  grupo_toggle($conn, $id);
  header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&msg=Estado%20de%20grupo%20actualizado");
  exit;
}

if ($action === 'edit_project') {
  $id     = (int)($_POST['id'] ?? 0);
  $nombre = limpiar($_POST['nombre'] ?? '');
  if ($id <= 0 || $nombre === '') {
    header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&err=Datos+inv%C3%A1lidos");
    exit;
  }
  $ok = proyecto_editar($conn, $id, $nombre);
  header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&msg=" . ($ok ? "Proyecto+actualizado" : "No+se+pudo+actualizar"));
  exit;
}

if ($action === 'edit_group') {
  $id     = (int)($_POST['id'] ?? 0);
  $nombre = limpiar($_POST['nombre'] ?? '');
  if ($id <= 0 || $nombre === '') {
    header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&err=Datos+inv%C3%A1lidos");
    exit;
  }
  $ok = grupo_editar($conn, $id, $nombre);
  header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&msg=" . ($ok ? "Grupo+actualizado" : "No+se+pudo+actualizar"));
  exit;
}

// Verificación AJAX — ¿tiene tareas activas?
if ($action === 'check_project' && $_SERVER['REQUEST_METHOD'] === 'GET') {
  $id = (int)($_GET['id'] ?? 0);
  $stmt = $conn->prepare("SELECT COUNT(*) FROM tareas WHERE proyecto_id=? AND estado != 'Terminado'");
  $stmt->bind_param("i", $id);
  $stmt->execute();
  $stmt->bind_result($cnt);
  $stmt->fetch();
  $stmt->close();
  header('Content-Type: application/json');
  echo json_encode(['activas' => (int)$cnt]);
  exit;
}

if ($action === 'check_group' && $_SERVER['REQUEST_METHOD'] === 'GET') {
  $id = (int)($_GET['id'] ?? 0);
  $stmt = $conn->prepare("SELECT COUNT(*) FROM tareas WHERE grupo_id=? AND estado != 'Terminado'");
  $stmt->bind_param("i", $id);
  $stmt->execute();
  $stmt->bind_result($cnt);
  $stmt->fetch();
  $stmt->close();
  header('Content-Type: application/json');
  echo json_encode(['activas' => (int)$cnt]);
  exit;
}

if ($action === 'delete_project') {
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);
  $ok = proyecto_eliminar($conn, $id);
  if ($ok) {
    header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&msg=Proyecto+eliminado");
  } else {
    header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&err=No+se+puede+eliminar%3A+tiene+tareas+asociadas");
  }
  exit;
}

if ($action === 'delete_group') {
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);
  $ok = grupo_eliminar($conn, $id);
  if ($ok) {
    header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&msg=Grupo+eliminado");
  } else {
    header("Location: /SystemFntsBro/app/controllers/CatalogosController.php?action=list&err=No+se+puede+eliminar%3A+tiene+tareas+asociadas");
  }
  exit;
}

http_response_code(404);
echo "Acción no válida.";
