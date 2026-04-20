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
    header("Location: /taskflow/app/controllers/CatalogosController.php?action=list&err=Nombre%20inv%C3%A1lido");
    exit;
  }

  $ok = proyecto_crear($conn, $nombre);
  header("Location: /taskflow/app/controllers/CatalogosController.php?action=list&msg=" . ($ok ? "Proyecto%20creado" : "No%20se%20pudo%20crear"));
  exit;
}

if ($action === 'create_group') {
  $nombre = limpiar($_POST['nombre'] ?? '');
  if ($nombre === '') {
    header("Location: /taskflow/app/controllers/CatalogosController.php?action=list&err=Nombre%20inv%C3%A1lido");
    exit;
  }

  $ok = grupo_crear($conn, $nombre);
  header("Location: /taskflow/app/controllers/CatalogosController.php?action=list&msg=" . ($ok ? "Grupo%20creado" : "No%20se%20pudo%20crear"));
  exit;
}

if ($action === 'toggle_project') {
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);
  proyecto_toggle($conn, $id);
  header("Location: /taskflow/app/controllers/CatalogosController.php?action=list&msg=Estado%20de%20proyecto%20actualizado");
  exit;
}

if ($action === 'toggle_group') {
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) error_app("ID inválido", "Solicitud incorrecta.", 400);
  grupo_toggle($conn, $id);
  header("Location: /taskflow/app/controllers/CatalogosController.php?action=list&msg=Estado%20de%20grupo%20actualizado");
  exit;
}

http_response_code(404);
echo "Acción no válida.";
