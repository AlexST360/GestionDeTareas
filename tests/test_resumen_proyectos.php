<?php
// ============================================================
// TEST: Resumen de proyectos (tarjetas en tablero de tareas)
// Verifica que solo aparecen proyectos con tareas activas
// y que los conteos de vencidas/importantes/normales son correctos
// Acceso solo desde localhost
// ============================================================
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
    http_response_code(403); exit('Forbidden');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/models/TareasModel.php';

$ok   = 0;
$fail = 0;
$log  = [];

function t(string $nombre, bool $resultado, string $detalle = ''): void {
    global $ok, $fail, $log;
    if ($resultado) { $ok++; $log[] = ['ok', $nombre, $detalle]; }
    else            { $fail++; $log[] = ['fail', $nombre, $detalle]; }
}

// ════════════════════════════════════════════════════════════════
// GRUPO 1: SQL directo — lógica de la query
// ════════════════════════════════════════════════════════════════

// 1.1 La query excluye Terminado y Listo
$sql_check = "SELECT COUNT(*) AS c FROM tareas
              WHERE proyecto_nombre IS NOT NULL AND proyecto_nombre <> ''
                AND estado IN ('Terminado','Listo')";
$r = $conn->query($sql_check);
$terminadas_total = (int)($r ? $r->fetch_assoc()['c'] : 0);

$res = tareas_resumen_proyectos($conn, 100);
$proyectos = [];
if ($res) while ($row = $res->fetch_assoc()) $proyectos[] = $row;

// Reconstruir conteo directo sin filtro para comparar
$sql_all = "SELECT COUNT(*) AS c FROM tareas
            WHERE proyecto_nombre IS NOT NULL AND proyecto_nombre <> ''
              AND estado NOT IN ('Terminado','Listo')";
$r2 = $conn->query($sql_all);
$activas_total = (int)($r2 ? $r2->fetch_assoc()['c'] : 0);

$suma_proyectos = array_sum(array_column($proyectos, 'total'));
t('Query: total en tarjetas == total tareas activas en BD',
    $suma_proyectos === $activas_total,
    "tarjetas={$suma_proyectos} bd_activas={$activas_total} bd_terminadas={$terminadas_total}");

// 1.2 Ningún proyecto tiene total = 0
$con_cero = array_filter($proyectos, fn($p) => (int)$p['total'] === 0);
t('Query: ningún proyecto con total=0 (HAVING total > 0)',
    empty($con_cero),
    count($con_cero).' proyectos con 0');

// 1.3 Columnas necesarias presentes
if (!empty($proyectos)) {
    $cols = array_keys($proyectos[0]);
    foreach (['proyecto_nombre','total','vencidas','importantes','normales'] as $col) {
        t("Query: columna '{$col}' presente", in_array($col, $cols), implode(', ', $cols));
    }
} else {
    foreach (['proyecto_nombre','total','vencidas','importantes','normales'] as $col) {
        t("Query: columna '{$col}' presente (skip — sin proyectos activos)", true, 'sin datos');
    }
}

// 1.4 vencidas e importantes son dimensiones independientes (una tarea puede ser vencida Y importante)
// Solo verificamos que ninguna columna supera el total del proyecto
$sobre_total = [];
foreach ($proyectos as $p) {
    $total = (int)$p['total'];
    if ((int)$p['vencidas'] > $total || (int)$p['importantes'] > $total || (int)$p['normales'] > $total) {
        $sobre_total[] = "{$p['proyecto_nombre']}: v={$p['vencidas']} i={$p['importantes']} n={$p['normales']} total={$total}";
    }
}
t('Query: ninguna columna de badges supera el total del proyecto',
    empty($sobre_total),
    implode(' | ', $sobre_total));

// 1.5 vencidas nunca negativo
$neg = array_filter($proyectos, fn($p) => (int)$p['vencidas'] < 0);
t('Query: vencidas >= 0 en todos', empty($neg), count($neg).' negativos');

// 1.6 normales nunca negativo
$neg = array_filter($proyectos, fn($p) => (int)$p['normales'] < 0);
t('Query: normales >= 0 en todos', empty($neg), count($neg).' negativos');

// ════════════════════════════════════════════════════════════════
// GRUPO 2: Verificación cruzada con BD
// ════════════════════════════════════════════════════════════════

// 2.1 Proyectos con SOLO tareas terminadas NO aparecen
$sql_solo_term = "SELECT proyecto_nombre FROM tareas
                  WHERE proyecto_nombre IS NOT NULL AND proyecto_nombre <> ''
                  GROUP BY proyecto_nombre
                  HAVING SUM(estado NOT IN ('Terminado','Listo')) = 0";
$r3 = $conn->query($sql_solo_term);
$solo_terminados = [];
if ($r3) while ($row = $r3->fetch_assoc()) $solo_terminados[] = $row['proyecto_nombre'];

$nombres_tarjetas = array_column($proyectos, 'proyecto_nombre');
$aparecen_mal = array_intersect($solo_terminados, $nombres_tarjetas);
t('BD: proyectos con solo tareas terminadas no aparecen en tarjetas',
    empty($aparecen_mal),
    implode(', ', $aparecen_mal));

// 2.2 El conteo de vencidas de cada proyecto coincide con BD directa
$errores_vencidas = [];
foreach ($proyectos as $p) {
    $nombre = $p['proyecto_nombre'];
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM tareas
         WHERE proyecto_nombre = ?
           AND estado NOT IN ('Terminado','Listo')
           AND fecha_termino IS NOT NULL
           AND fecha_termino < CURDATE()"
    );
    $stmt->bind_param('s', $nombre);
    $stmt->execute();
    $esperado = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    if ($esperado !== (int)$p['vencidas']) {
        $errores_vencidas[] = "{$nombre}: esperado={$esperado} obtenido={$p['vencidas']}";
    }
}
t('BD: conteo vencidas coincide con BD directa en todos los proyectos',
    empty($errores_vencidas),
    implode(' | ', $errores_vencidas));

// 2.3 El conteo de importantes coincide con BD directa
$errores_imp = [];
foreach ($proyectos as $p) {
    $nombre = $p['proyecto_nombre'];
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM tareas
         WHERE proyecto_nombre = ?
           AND estado NOT IN ('Terminado','Listo')
           AND prioridad IN ('Importante','Alta','Urgente')"
    );
    $stmt->bind_param('s', $nombre);
    $stmt->execute();
    $esperado = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    if ($esperado !== (int)$p['importantes']) {
        $errores_imp[] = "{$nombre}: esperado={$esperado} obtenido={$p['importantes']}";
    }
}
t('BD: conteo importantes coincide con BD directa en todos los proyectos',
    empty($errores_imp),
    implode(' | ', $errores_imp));

// 2.4 El conteo de normales coincide con BD directa
$errores_norm = [];
foreach ($proyectos as $p) {
    $nombre = $p['proyecto_nombre'];
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM tareas
         WHERE proyecto_nombre = ?
           AND estado NOT IN ('Terminado','Listo')
           AND prioridad NOT IN ('Importante','Alta','Urgente')"
    );
    $stmt->bind_param('s', $nombre);
    $stmt->execute();
    $esperado = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
    if ($esperado !== (int)$p['normales']) {
        $errores_norm[] = "{$nombre}: esperado={$esperado} obtenido={$p['normales']}";
    }
}
t('BD: conteo normales coincide con BD directa en todos los proyectos',
    empty($errores_norm),
    implode(' | ', $errores_norm));

// 2.5 Función devuelve mysqli_result (no false)
$res2 = tareas_resumen_proyectos($conn, 1);
t('BD: tareas_resumen_proyectos() devuelve mysqli_result', $res2 instanceof mysqli_result,
    gettype($res2));

// 2.6 Límite se respeta
$res3 = tareas_resumen_proyectos($conn, 2);
$filas = [];
if ($res3) while ($r = $res3->fetch_assoc()) $filas[] = $r;
t('BD: límite 2 devuelve máximo 2 filas', count($filas) <= 2, 'count='.count($filas));

// 2.7 Orden: proyectos con vencidas primero
if (count($proyectos) >= 2) {
    $orden_ok = true;
    for ($i = 0; $i < count($proyectos) - 1; $i++) {
        if ((int)$proyectos[$i]['vencidas'] < (int)$proyectos[$i+1]['vencidas']) {
            $orden_ok = false;
            break;
        }
    }
    t('BD: orden correcto — proyectos con más vencidas primero', $orden_ok,
        implode(' → ', array_map(fn($p) => "{$p['proyecto_nombre']}(v={$p['vencidas']})", $proyectos)));
} else {
    t('BD: orden (skip — menos de 2 proyectos activos)', true, 'sin datos suficientes');
}

// ════════════════════════════════════════════════════════════════
// GRUPO 3: Integridad de datos en vista list.php
// ════════════════════════════════════════════════════════════════

// 3.1 proyecto_nombre no es null ni vacío en ninguna tarjeta
$sin_nombre = array_filter($proyectos, fn($p) => empty(trim($p['proyecto_nombre'] ?? '')));
t('Vista: ninguna tarjeta con proyecto_nombre vacío', empty($sin_nombre), count($sin_nombre).' sin nombre');

// 3.2 total siempre > 0 (ya cubierto en 1.2, pero validamos desde datos reales)
$cero = array_filter($proyectos, fn($p) => (int)$p['total'] <= 0);
t('Vista: total siempre > 0 en datos reales', empty($cero), count($cero).' con total<=0');

// 3.3 Números nunca negativos en ninguna columna
$neg_any = array_filter($proyectos, fn($p) =>
    (int)$p['total'] < 0 || (int)$p['vencidas'] < 0 ||
    (int)$p['importantes'] < 0 || (int)$p['normales'] < 0
);
t('Vista: ningún valor negativo en conteos', empty($neg_any), count($neg_any).' con negativos');

// ════════════════════════════════════════════════════════════════
// RESUMEN
// ════════════════════════════════════════════════════════════════
$total = $ok + $fail;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Test Resumen Proyectos</title>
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
<h1>Test: Resumen de Proyectos</h1>
<div class="sub">tareas_resumen_proyectos() + vista list.php — <?= date('Y-m-d H:i:s') ?></div>

<div class="summary">
  Resultado: <span class="ok-count"><?= $ok ?> OK</span> &nbsp;/&nbsp;
  <span class="fail-count"><?= $fail ?> FAIL</span> &nbsp;/&nbsp; <?= $total ?> total
  <?php if ($fail === 0): ?>
    &nbsp;— <span style="color:#10b981">✓ Todo pasa</span>
  <?php else: ?>
    &nbsp;— <span style="color:#e84545">✗ Hay fallos</span>
  <?php endif; ?>
</div>

<?php if (!empty($proyectos)): ?>
<details style="margin-bottom:20px;">
  <summary style="cursor:pointer;color:var(--accent,#2ec4b6);font-size:13px;margin-bottom:8px;">
    Ver datos actuales (<?= count($proyectos) ?> proyectos activos)
  </summary>
  <table style="margin-top:8px;">
    <thead><tr><th>Proyecto</th><th>Total</th><th>Vencidas</th><th>Importantes</th><th>Normales</th></tr></thead>
    <tbody>
      <?php foreach ($proyectos as $p): ?>
      <tr>
        <td><?= htmlspecialchars($p['proyecto_nombre']) ?></td>
        <td><?= (int)$p['total'] ?></td>
        <td style="color:<?= (int)$p['vencidas']>0?'#e84545':'#10b981' ?>"><?= (int)$p['vencidas'] ?></td>
        <td style="color:<?= (int)$p['importantes']>0?'#f59e0b':'#8899bb' ?>"><?= (int)$p['importantes'] ?></td>
        <td><?= (int)$p['normales'] ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</details>
<?php endif; ?>

<table>
  <thead><tr><th>#</th><th>Estado</th><th>Test</th><th>Detalle</th></tr></thead>
  <tbody>
    <?php $i = 1; $grupo_ant = ''; foreach ($log as [$estado, $nombre, $detalle]):
      $grupo = match(true) {
        str_starts_with($nombre, 'BD:')    => 'GRUPO 2: Verificación BD cruzada',
        str_starts_with($nombre, 'Vista:') => 'GRUPO 3: Integridad vista',
        default                             => 'GRUPO 1: Lógica SQL',
      };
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
