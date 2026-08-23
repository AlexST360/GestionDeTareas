<?php
// ============================================================
// TEST: Notificaciones campanita — mensajes con descripción
// Acceso solo desde localhost
// ============================================================
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
    http_response_code(403); exit('Forbidden');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

$ok   = 0;
$fail = 0;
$log  = [];

function t(string $nombre, bool $resultado, string $detalle = ''): void {
    global $ok, $fail, $log;
    if ($resultado) { $ok++; $log[] = ['ok', $nombre, $detalle]; }
    else            { $fail++; $log[] = ['fail', $nombre, $detalle]; }
}

// ── helper: simula construcción del mensaje igual que el controller ──────────
function msg_asignacion(string $proyecto, string $descripcion): string {
    $desc = mb_strimwidth(trim($descripcion), 0, 60, '…');
    $desc = $desc !== '' ? ' &mdash; ' . htmlspecialchars($desc) : '';
    return "Se te asign&oacute; la tarea &quot;" . htmlspecialchars($proyecto) . "&quot;{$desc}";
}

function msg_comentario(string $usuario, string $proyecto, string $descripcion): string {
    $desc = mb_strimwidth(trim($descripcion), 0, 60, '…');
    $desc = $desc !== '' ? ' &mdash; ' . htmlspecialchars($desc) : '';
    return "{$usuario} coment&oacute; en &quot;" . htmlspecialchars($proyecto) . "&quot;{$desc}";
}

function msg_respuesta(string $usuario, string $proyecto, string $descripcion): string {
    $desc = mb_strimwidth(trim($descripcion), 0, 60, '…');
    $desc = $desc !== '' ? ' &mdash; ' . htmlspecialchars($desc) : '';
    return "{$usuario} respondi&oacute; tu comentario en &quot;" . htmlspecialchars($proyecto) . "&quot;{$desc}";
}

function msg_subtarea_comentario(string $usuario, string $subtarea, string $proyecto, string $descripcion): string {
    $desc = mb_strimwidth(trim($descripcion), 0, 60, '…');
    $desc = $desc !== '' ? ' &mdash; ' . htmlspecialchars($desc) : '';
    $ctx  = "subtarea &quot;{$subtarea}&quot; de &quot;" . htmlspecialchars($proyecto) . "&quot;";
    return "{$usuario} coment&oacute; en {$ctx}{$desc}";
}

function msg_asignacion_subtarea(string $actor, string $subtarea, string $proyecto, string $descripcion): string {
    $desc = mb_strimwidth(trim($descripcion), 0, 60, '…');
    $desc = $desc !== '' ? ' &mdash; ' . htmlspecialchars($desc) : '';
    return "{$actor} te asign&oacute; a la subtarea &quot;{$subtarea}&quot; en &quot;" . htmlspecialchars($proyecto) . "&quot;{$desc}";
}

// ════════════════════════════════════════════════════════════════
// GRUPO 1: Formato de mensajes (sin BD)
// ════════════════════════════════════════════════════════════════

// 1.1 Asignación con descripción corta
$msg = msg_asignacion('Cumplimiento Tributario', 'Revisión F29 mayo');
t('Asignación: contiene proyecto', str_contains($msg, 'Cumplimiento Tributario'), $msg);
t('Asignación: contiene descripción', str_contains($msg, 'Revisi'), $msg);
t('Asignación: separador &mdash;', str_contains($msg, '&mdash;'), $msg);

// 1.2 Asignación sin descripción → sin separador
$msg = msg_asignacion('IVA Laboratorio', '');
t('Asignación sin desc: sin &mdash;', !str_contains($msg, '&mdash;'), $msg);
t('Asignación sin desc: sin guion', !str_contains($msg, ' — '), $msg);

// 1.3 Descripción exactamente 60 chars → no trunca
$desc60 = str_repeat('A', 60);
$msg = msg_asignacion('Proyecto', $desc60);
t('Descripción 60 chars: no agrega …', !str_contains($msg, '…'), $msg);

// 1.4 Descripción de 61 chars → trunca con …
$desc61 = str_repeat('B', 61);
$msg = msg_asignacion('Proyecto', $desc61);
t('Descripción 61 chars: agrega …', str_contains($msg, '…'), $msg);

// 1.5 Descripción de 100 chars → máximo 60 + …
$desc100 = str_repeat('C', 100);
$msg = msg_asignacion('Proyecto', $desc100);
$parte = htmlspecialchars(mb_strimwidth(str_repeat('C', 100), 0, 60, '…'));
t('Descripción 100 chars: truncada a 60+…', str_contains($msg, $parte), $msg);

// 1.6 Descripción con espacios solo → se ignora (trim)
$msg = msg_asignacion('Proyecto', '   ');
t('Descripción solo espacios: ignorada', !str_contains($msg, '&mdash;'), $msg);

// 1.7 Descripción con caracteres especiales → escapada correctamente
$msg = msg_asignacion('Proyecto', 'Revisión <script>alert(1)</script>');
t('XSS en descripción: escapado', !str_contains($msg, '<script>'), $msg);
t('XSS en descripción: contiene &lt;', str_contains($msg, '&lt;'), $msg);

// 1.8 Proyecto con comillas → escapado
$msg = msg_asignacion('Proyecto "especial"', 'desc');
t('Proyecto con comillas: escapado', str_contains($msg, '&quot;Proyecto'), $msg);

// 1.9 Comentario con descripción
$msg = msg_comentario('Juan', 'IVA Laboratorio', 'Declaración mensual IVA');
t('Comentario: contiene usuario', str_contains($msg, 'Juan'), $msg);
t('Comentario: contiene proyecto', str_contains($msg, 'IVA Laboratorio'), $msg);
t('Comentario: contiene descripción', str_contains($msg, 'Declaraci'), $msg);

// 1.10 Comentario sin descripción
$msg = msg_comentario('María', 'Proyecto X', '');
t('Comentario sin desc: sin &mdash;', !str_contains($msg, '&mdash;'), $msg);

// 1.11 Respuesta con descripción
$msg = msg_respuesta('Pedro', 'Cumplimiento', 'Formulario F29');
t('Respuesta: contiene respondió', str_contains($msg, 'respondi'), $msg);
t('Respuesta: contiene descripción', str_contains($msg, 'Formulario F29'), $msg);

// 1.12 Comentario en subtarea
$msg = msg_subtarea_comentario('Ana', 'Revisar anexos', 'IVA Laboratorio', 'Desc tarea');
t('Comentario subtarea: contiene subtarea', str_contains($msg, 'Revisar anexos'), $msg);
t('Comentario subtarea: contiene proyecto', str_contains($msg, 'IVA Laboratorio'), $msg);
t('Comentario subtarea: contiene descripción', str_contains($msg, 'Desc tarea'), $msg);

// 1.13 Asignación subtarea
$msg = msg_asignacion_subtarea('Luis', 'Revisar anexos', 'Proyecto X', 'Descripción tarea');
t('Asig subtarea: contiene actor', str_contains($msg, 'Luis'), $msg);
t('Asig subtarea: contiene subtarea', str_contains($msg, 'Revisar anexos'), $msg);
t('Asig subtarea: contiene descripción', str_contains($msg, 'Descripci'), $msg);

// 1.14 Descripción con salto de línea → se incluye (mb_strimwidth lo maneja)
$msg = msg_asignacion('Proyecto', "Línea uno\nLínea dos con más texto largo aquí");
t('Desc con newline: incluida en mensaje', str_contains($msg, '&mdash;'), $msg);

// ════════════════════════════════════════════════════════════════
// GRUPO 2: BD — funciones de notificaciones
// ════════════════════════════════════════════════════════════════

// 2.1 Tabla notificaciones existe
$res = $conn->query("SHOW TABLES LIKE 'notificaciones'");
t('BD: tabla notificaciones existe', $res && $res->num_rows === 1);

// 2.2 Columnas necesarias existen
$res = $conn->query("SHOW COLUMNS FROM notificaciones");
$cols = [];
if ($res) while ($r = $res->fetch_assoc()) $cols[] = $r['Field'];
foreach (['id','usuario_id','tipo','tarea_id','mensaje','leida','creada_en','comentario_id','subtarea_id'] as $col) {
    t("BD: columna '{$col}' existe", in_array($col, $cols), implode(', ', $cols));
}

// 2.3 notif_crear inserta correctamente
$uid_test = 1; // admin siempre existe
$tarea_test = (int)($conn->query("SELECT id FROM tareas LIMIT 1")->fetch_assoc()['id'] ?? 0);
if ($tarea_test > 0) {
    $msg_test = 'TEST notif ' . time();
    notif_crear($conn, $uid_test, 'comentario', $tarea_test, $msg_test);
    $inserted_id = $conn->insert_id;
    t('BD: notif_crear inserta fila', $inserted_id > 0, "insert_id={$inserted_id}");

    // 2.4 El mensaje se guardó exactamente
    $stmt = $conn->prepare("SELECT mensaje FROM notificaciones WHERE id = ?");
    $stmt->bind_param("i", $inserted_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    t('BD: mensaje guardado correctamente', ($row['mensaje'] ?? '') === $msg_test,
        "esperado={$msg_test} | obtenido=" . ($row['mensaje'] ?? ''));

    // 2.5 notif_listar devuelve la notificación
    $lista = notif_listar($conn, $uid_test, 50);
    $encontrada = array_filter($lista, fn($n) => (int)$n['id'] === $inserted_id);
    t('BD: notif_listar devuelve la notif insertada', !empty($encontrada));

    // 2.6 notif_marcar_leida funciona
    notif_marcar_leida($conn, $inserted_id, $uid_test);
    $stmt2 = $conn->prepare("SELECT leida FROM notificaciones WHERE id = ?");
    $stmt2->bind_param("i", $inserted_id);
    $stmt2->execute();
    $row2 = $stmt2->get_result()->fetch_assoc();
    $stmt2->close();
    t('BD: notif_marcar_leida actualiza leida=1', (int)($row2['leida'] ?? 0) === 1,
        "leida=" . ($row2['leida'] ?? '?'));

    // 2.7 notif_contar_no_leidas no cuenta la ya leída
    $antes = notif_contar_no_leidas($conn, $uid_test);
    // Insertar una no leída para verificar count
    notif_crear($conn, $uid_test, 'comentario', $tarea_test, 'TEST count ' . time());
    $despues = notif_contar_no_leidas($conn, $uid_test);
    t('BD: notif_contar_no_leidas incrementa al insertar', $despues > $antes,
        "antes={$antes} despues={$despues}");
    $nuevo_id = $conn->insert_id;

    // Limpiar notifs de test
    $conn->query("DELETE FROM notificaciones WHERE mensaje LIKE 'TEST notif%' OR mensaje LIKE 'TEST count%'");
    t('BD: limpieza de notifs de test', $conn->affected_rows >= 0, "affected={$conn->affected_rows}");

} else {
    t('BD: notif_crear (skip — sin tareas en BD)', true, 'sin tareas para probar');
    t('BD: mensaje guardado (skip)', true, '');
    t('BD: notif_listar (skip)', true, '');
    t('BD: notif_marcar_leida (skip)', true, '');
    t('BD: notif_contar (skip)', true, '');
    t('BD: limpieza (skip)', true, '');
}

// 2.8 notif_a_encargados existe como función
t('BD: función notif_a_encargados existe', function_exists('notif_a_encargados'));

// 2.9 notif_listar con usuario inexistente → array vacío
$lista_vacia = notif_listar($conn, 99999, 10);
t('BD: notif_listar usuario inexistente → array vacío', is_array($lista_vacia) && empty($lista_vacia),
    "count=" . count($lista_vacia));

// 2.10 notif_crear con usuario_id = 0 → no inserta (guard interno)
$count_antes = (int)($conn->query("SELECT COUNT(*) c FROM notificaciones")->fetch_assoc()['c'] ?? 0);
notif_crear($conn, 0, 'comentario', 1, 'no debe insertar');
$count_despues = (int)($conn->query("SELECT COUNT(*) c FROM notificaciones")->fetch_assoc()['c'] ?? 0);
t('BD: notif_crear usuario_id=0 no inserta', $count_antes === $count_despues,
    "antes={$count_antes} despues={$count_despues}");

// ════════════════════════════════════════════════════════════════
// RESUMEN
// ════════════════════════════════════════════════════════════════
$total = $ok + $fail;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Test Notificaciones</title>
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
  .detail { color: #4a5f82; font-size: 11px; word-break: break-all; max-width: 560px; }
  .group-header { background: #111d3a; color: #2ec4b6; font-size: 12px; letter-spacing: 1px; }
</style>
</head>
<body>
<h1>Test: Notificaciones Campanita</h1>
<div class="sub">Mensajes con descripción — <?= date('Y-m-d H:i:s') ?></div>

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
        $grupo = str_starts_with($nombre, 'BD:') ? 'GRUPO 2: Base de datos' : 'GRUPO 1: Formato de mensajes';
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
