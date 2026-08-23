<?php
// ============================================================
// TEST: Filtros tablero principal (TareasController::list)
// Acceso solo desde localhost
// ============================================================
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
    http_response_code(403); exit('Forbidden');
}

require_once __DIR__ . '/../config/config.php';

$ok   = 0;
$fail = 0;
$log  = [];

function test(string $nombre, bool $resultado, string $detalle = ''): void {
    global $ok, $fail, $log;
    if ($resultado) {
        $ok++;
        $log[] = ['ok', $nombre, $detalle];
    } else {
        $fail++;
        $log[] = ['fail', $nombre, $detalle];
    }
}

// ── helper: construir WHERE igual que el controller ───────────────────────────
function build_query(array $get, int $rid = 1, int $uid = 1): array {
    $q     = $get['q'] ?? null;
    $view  = $get['view'] ?? 'activas';
    $where = [];
    $params = [];
    $types  = '';

    if ($view === 'terminadas') {
        $where[] = "t.estado = 'Terminado'";
    } else {
        $where[] = "t.estado != 'Terminado'";
        $view = 'activas';
    }

    if ($rid === 3) {
        $where[] = "(t.asignado_a = ? OR t.id IN (SELECT tarea_id FROM tarea_participantes WHERE usuario_id = ?))";
        $types .= "ii"; $params[] = $uid; $params[] = $uid;
    } elseif ($rid === 2) {
        $where[] = "(t.asignado_a IN (SELECT id FROM usuarios WHERE leader_id = ? OR id = ?) OR t.id IN (SELECT tp.tarea_id FROM tarea_participantes tp JOIN usuarios u2 ON u2.id = tp.usuario_id WHERE u2.leader_id = ? OR u2.id = ?))";
        $types .= "iiii"; $params[] = $uid; $params[] = $uid; $params[] = $uid; $params[] = $uid;
    }

    if ($q) {
        $like = "%$q%";
        $where[] = "(t.proyecto_nombre LIKE ? OR t.descripcion LIKE ? OR t.grupo LIKE ?)";
        $types .= "sss"; $params[] = $like; $params[] = $like; $params[] = $like;
    }

    $filtro_encargado = (int)($get['filtro_encargado'] ?? 0);
    if ($filtro_encargado > 0) {
        $where[] = "t.asignado_a = ?";
        $types .= "i"; $params[] = $filtro_encargado;
    }

    $filtro_grupo = trim($get['filtro_grupo'] ?? '');
    if ($filtro_grupo !== '') {
        $where[] = "t.grupo = ?";
        $types .= "s"; $params[] = $filtro_grupo;
    }

    $estados_validos = ['Pendiente', 'Asignado', 'En curso', 'Listo', 'Pausado'];
    $filtro_estado = trim($get['filtro_estado'] ?? '');
    if ($view === 'activas' && $filtro_estado !== '' && in_array($filtro_estado, $estados_validos, true)) {
        $where[] = "t.estado = ?";
        $types .= "s"; $params[] = $filtro_estado;
    }

    $filtro_anio = (int)($get['filtro_anio'] ?? 0);
    if ($filtro_anio > 2000) {
        $where[] = "YEAR(t.fecha_termino) = ?";
        $types .= "i"; $params[] = $filtro_anio;
    }

    $sql = "SELECT t.*, u.nombre AS asignado_nombre FROM tareas t LEFT JOIN usuarios u ON u.id = t.asignado_a";
    if (!empty($where)) $sql .= " WHERE " . implode(" AND ", $where);
    $sql .= " ORDER BY t.fecha_termino ASC, t.id DESC";

    return ['sql' => $sql, 'types' => $types, 'params' => $params, 'view' => $view];
}

// ── helper: ejecutar query en BD ──────────────────────────────────────────────
function run_query($conn, array $q): array|false {
    $stmt = $conn->prepare($q['sql']);
    if (!$stmt) return false;
    if (!empty($q['params'])) {
        $stmt->bind_param($q['types'], ...$q['params']);
    }
    if (!$stmt->execute()) { $stmt->close(); return false; }
    $res = $stmt->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

// ════════════════════════════════════════════════════════════════
// GRUPO 1: Construcción de queries (sin BD)
// ════════════════════════════════════════════════════════════════

// 1.1 Sin filtros → solo WHERE estado != Terminado
$q = build_query([]);
test('Sin filtros: WHERE contiene estado != Terminado',
    str_contains($q['sql'], "t.estado != 'Terminado'"),
    $q['sql']);

test('Sin filtros: types vacío y params vacío',
    $q['types'] === '' && empty($q['params']),
    "types={$q['types']} params=".count($q['params']));

// 1.2 Vista terminadas
$q = build_query(['view' => 'terminadas']);
test('Vista terminadas: WHERE estado = Terminado',
    str_contains($q['sql'], "t.estado = 'Terminado'") && !str_contains($q['sql'], "!= 'Terminado'"),
    $q['sql']);

// 1.3 Filtro encargado válido
$q = build_query(['filtro_encargado' => '5']);
test('Filtro encargado: agrega t.asignado_a = ?',
    str_contains($q['sql'], 't.asignado_a = ?') && in_array(5, $q['params']),
    "params=".implode(',', $q['params']));
test('Filtro encargado: types tiene i al final',
    str_ends_with($q['types'], 'i'),
    "types={$q['types']}");

// 1.4 Filtro encargado = 0 → no agrega condición WHERE extra (solo aparece en JOIN)
$q = build_query(['filtro_encargado' => '0']);
test('Filtro encargado=0: no agrega WHERE extra (WHERE count = 1)',
    substr_count($q['sql'], 'WHERE') === 1
    && !str_contains($q['sql'], 'asignado_a = ?')
    && $q['types'] === '',
    "types={$q['types']} sql={$q['sql']}");

// 1.5 Filtro encargado negativo → no agrega
$q = build_query(['filtro_encargado' => '-3']);
test('Filtro encargado negativo: ignorado (no asignado_a = ?)',
    !str_contains($q['sql'], 'asignado_a = ?'),
    $q['sql']);

// 1.6 Filtro grupo con valor
$q = build_query(['filtro_grupo' => 'Cliente ABC']);
test('Filtro grupo: agrega t.grupo = ?',
    str_contains($q['sql'], 't.grupo = ?') && in_array('Cliente ABC', $q['params']),
    "params=".implode(',', $q['params']));

// 1.7 Filtro grupo vacío → no agrega
$q = build_query(['filtro_grupo' => '']);
test('Filtro grupo vacío: ignorado',
    !str_contains($q['sql'], 't.grupo = ?'),
    $q['sql']);

// 1.8 Filtro estado válido (activas)
foreach (['Pendiente', 'Asignado', 'En curso', 'Listo', 'Pausado'] as $est) {
    $q = build_query(['filtro_estado' => $est]);
    test("Filtro estado '$est': agrega t.estado = ?",
        str_contains($q['sql'], 't.estado = ?') && in_array($est, $q['params']),
        "params=".implode(',', $q['params']));
}

// 1.9 Filtro estado = Terminado → bloqueado (whitelist)
$q = build_query(['filtro_estado' => 'Terminado']);
test('Filtro estado=Terminado: bloqueado por whitelist',
    !in_array('Terminado', $q['params']),
    "params=".implode(',', $q['params']));

// 1.10 Filtro estado en vista terminadas → ignorado aunque sea válido
$q = build_query(['view' => 'terminadas', 'filtro_estado' => 'Listo']);
test('Filtro estado ignorado en vista terminadas',
    !in_array('Listo', $q['params']),
    "params=".implode(',', $q['params']));

// 1.11 Filtro año válido
$q = build_query(['filtro_anio' => '2025']);
test('Filtro año 2025: agrega YEAR(t.fecha_termino) = ?',
    str_contains($q['sql'], 'YEAR(t.fecha_termino) = ?') && in_array(2025, $q['params']),
    "params=".implode(',', $q['params']));

// 1.12 Filtro año inválido (< 2000)
$q = build_query(['filtro_anio' => '1999']);
test('Filtro año 1999: ignorado',
    !str_contains($q['sql'], 'YEAR'),
    $q['sql']);

// 1.13 Filtro año = 0
$q = build_query(['filtro_anio' => '0']);
test('Filtro año 0: ignorado',
    !str_contains($q['sql'], 'YEAR'),
    $q['sql']);

// 1.14 Filtro año string basura
$q = build_query(['filtro_anio' => 'abc']);
test('Filtro año string: ignorado (cast a 0)',
    !str_contains($q['sql'], 'YEAR'),
    $q['sql']);

// 1.15 Búsqueda texto
$q = build_query(['q' => 'proyecto test']);
test('Búsqueda q: agrega 3 LIKE con t.*',
    str_contains($q['sql'], 't.proyecto_nombre LIKE ?')
    && str_contains($q['sql'], 't.descripcion LIKE ?')
    && str_contains($q['sql'], 't.grupo LIKE ?'),
    $q['sql']);
test('Búsqueda q: 3 params con %proyecto test%',
    count(array_filter($q['params'], fn($p) => $p === '%proyecto test%')) === 3,
    "params=".implode(',', $q['params']));

// 1.16 Combinación completa: encargado + grupo + estado + año + q
$q = build_query([
    'filtro_encargado' => '7',
    'filtro_grupo'     => 'Grupo X',
    'filtro_estado'    => 'En curso',
    'filtro_anio'      => '2024',
    'q'                => 'test',
]);
test('Combinación completa: todos los WHERE presentes',
    str_contains($q['sql'], 'asignado_a = ?')
    && str_contains($q['sql'], 't.grupo = ?')
    && str_contains($q['sql'], 't.estado = ?')
    && str_contains($q['sql'], 'YEAR(t.fecha_termino) = ?')
    && str_contains($q['sql'], 'LIKE ?'),
    $q['sql']);
test('Combinación completa: types = ssssi + extras',
    str_contains($q['types'], 'i')   // encargado
    && str_contains($q['types'], 's'), // grupo/estado/q
    "types={$q['types']}");
test('Combinación completa: params count correcto (1+3+1+1+1=7)',
    count($q['params']) === 7,
    "count=".count($q['params'])." params=".implode(',', $q['params']));

// 1.17 SQL injection en filtro_grupo
$q = build_query(['filtro_grupo' => "'; DROP TABLE tareas; --"]);
test('Inyección SQL en filtro_grupo: va como param (no en SQL literal)',
    str_contains($q['sql'], 't.grupo = ?')
    && !str_contains($q['sql'], 'DROP TABLE'),
    $q['sql']);

// 1.18 Inyección en filtro_estado: no en whitelist → ignorado
$q = build_query(['filtro_estado' => "'; DROP TABLE tareas; --"]);
test('Inyección SQL en filtro_estado: bloqueada por whitelist',
    !str_contains($q['sql'], 'DROP TABLE') && !in_array("'; DROP TABLE tareas; --", $q['params']),
    $q['sql']);

// 1.19 Rol usuario (rid=3): agrega visibilidad propia
$q = build_query([], 3, 42);
test('Rol usuario (3): agrega condición de visibilidad propia',
    str_contains($q['sql'], 't.asignado_a = ?') && in_array(42, $q['params']),
    "params=".implode(',', $q['params']));

// 1.20 Rol líder (rid=2): agrega visibilidad de equipo
$q = build_query([], 2, 10);
test('Rol líder (2): agrega condición de equipo con leader_id',
    str_contains($q['sql'], 'leader_id = ?') && in_array(10, $q['params']),
    "params=".implode(',', $q['params']));

// 1.21 Rol admin (rid=1): sin restricción de visibilidad
$q = build_query([], 1, 1);
test('Rol admin (1): sin condición de visibilidad (solo estado)',
    substr_count($q['sql'], 'WHERE') === 1
    && !str_contains($q['sql'], 'leader_id'),
    $q['sql']);

// ════════════════════════════════════════════════════════════════
// GRUPO 2: Ejecución real contra BD
// ════════════════════════════════════════════════════════════════

// 2.1 Sin filtros → ejecuta sin error
$q = build_query([]);
$rows = run_query($conn, $q);
test('BD: sin filtros ejecuta sin error', $rows !== false, $conn->error);
test('BD: sin filtros devuelve array', is_array($rows), gettype($rows));

// 2.2 Vista terminadas
$q = build_query(['view' => 'terminadas']);
$rows_term = run_query($conn, $q);
test('BD: vista terminadas ejecuta sin error', $rows_term !== false, $conn->error);
// Verificar que todos los resultados son Terminado
$mal = array_filter($rows_term ?: [], fn($r) => $r['estado'] !== 'Terminado');
test('BD: vista terminadas solo devuelve Terminado', empty($mal), count($mal)." filas con estado incorrecto");

// 2.3 Vista activas: ningún resultado debe ser Terminado
$q = build_query([]);
$rows_act = run_query($conn, $q);
$mal = array_filter($rows_act ?: [], fn($r) => $r['estado'] === 'Terminado');
test('BD: vista activas no devuelve Terminado', empty($mal), count($mal)." filas Terminado en activas");

// 2.4 Filtro año actual → ejecuta
$q = build_query(['filtro_anio' => (string)date('Y')]);
$rows = run_query($conn, $q);
test('BD: filtro año actual ejecuta sin error', $rows !== false, $conn->error);

// 2.5 Filtro encargado = 1 → ejecuta
$q = build_query(['filtro_encargado' => '1']);
$rows = run_query($conn, $q);
test('BD: filtro encargado=1 ejecuta sin error', $rows !== false, $conn->error);
// Todos los resultados deben tener asignado_a = 1
$mal = array_filter($rows ?: [], fn($r) => (int)$r['asignado_a'] !== 1);
test('BD: filtro encargado=1 solo devuelve tareas de ese encargado', empty($mal),
    count($mal)." filas con encargado distinto");

// 2.6 Filtro estado = Asignado → ejecuta y filtra bien
$q = build_query(['filtro_estado' => 'Asignado']);
$rows = run_query($conn, $q);
test('BD: filtro estado=Asignado ejecuta sin error', $rows !== false, $conn->error);
$mal = array_filter($rows ?: [], fn($r) => $r['estado'] !== 'Asignado');
test('BD: filtro estado=Asignado solo devuelve ese estado', empty($mal),
    count($mal)." filas con estado incorrecto");

// 2.7 Combinación encargado + año → ejecuta sin error
$q = build_query(['filtro_encargado' => '1', 'filtro_anio' => (string)date('Y')]);
$rows = run_query($conn, $q);
test('BD: combinación encargado+año ejecuta sin error', $rows !== false, $conn->error);

// 2.8 Query selects de filtros
$res = $conn->query("SELECT id, nombre FROM usuarios ORDER BY nombre ASC");
test('BD: query usuarios_filtro ejecuta', $res !== false, $conn->error);

$res2 = $conn->query("SELECT DISTINCT grupo FROM tareas WHERE grupo IS NOT NULL AND grupo != '' ORDER BY grupo ASC");
test('BD: query grupos_filtro ejecuta', $res2 !== false, $conn->error);

// ════════════════════════════════════════════════════════════════
// RESUMEN
// ════════════════════════════════════════════════════════════════
$total = $ok + $fail;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Test Filtros Tablero</title>
<style>
  body { font-family: 'Courier New', monospace; background: #0f1e3d; color: #e0e8ff; padding: 24px; }
  h1 { color: #2ec4b6; margin-bottom: 4px; }
  .sub { color: #4a5f82; font-size: 13px; margin-bottom: 24px; }
  .summary { background: #1a2b5e; border-radius: 8px; padding: 16px 20px; margin-bottom: 24px; font-size: 15px; }
  .ok-count { color: #10b981; font-weight: bold; font-size: 22px; }
  .fail-count { color: #e84545; font-weight: bold; font-size: 22px; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th { text-align: left; padding: 8px 12px; background: #1a2b5e; color: #8899bb; font-weight: 600; letter-spacing: .5px; }
  td { padding: 7px 12px; border-bottom: 1px solid #1a2b5e; vertical-align: top; }
  tr.ok td:first-child { color: #10b981; }
  tr.fail td:first-child { color: #e84545; font-weight: bold; }
  .detail { color: #4a5f82; font-size: 11px; word-break: break-all; max-width: 500px; }
  .group-header { background: #111d3a; color: #2ec4b6; font-size: 12px; letter-spacing: 1px; }
</style>
</head>
<body>
<h1>Test: Filtros Tablero Principal</h1>
<div class="sub">TareasController::list() — <?= date('Y-m-d H:i:s') ?></div>

<div class="summary">
  Resultado: <span class="ok-count"><?= $ok ?> OK</span> &nbsp;/&nbsp;
  <span class="fail-count"><?= $fail ?> FAIL</span> &nbsp;/&nbsp; <?= $total ?> total
  <?php if ($fail === 0): ?>
    &nbsp;— <span style="color:#10b981">✓ Todo pasa</span>
  <?php else: ?>
    &nbsp;— <span style="color:#e84545">✗ Hay fallos</span>
  <?php endif; ?>
</div>

<table>
  <thead><tr><th>#</th><th>Estado</th><th>Test</th><th>Detalle</th></tr></thead>
  <tbody>
    <?php $i = 1; $grupo_ant = ''; foreach ($log as [$estado, $nombre, $detalle]): ?>
      <?php
        // Detectar grupo por prefijo
        $grupo = str_starts_with($nombre, 'BD:') ? 'GRUPO 2: Ejecución BD' : 'GRUPO 1: Construcción query';
        if ($grupo !== $grupo_ant): $grupo_ant = $grupo; ?>
        <tr><td colspan="4" class="group-header">&nbsp;<?= $grupo ?></td></tr>
      <?php endif; ?>
      <tr class="<?= $estado ?>">
        <td><?= $i++ ?></td>
        <td><?= $estado === 'ok' ? '✓ OK' : '✗ FAIL' ?></td>
        <td><?= htmlspecialchars($nombre) ?></td>
        <td class="detail"><?= htmlspecialchars($detalle) ?></td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</body>
</html>
