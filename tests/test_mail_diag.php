<?php
// ================================================================
// DIAGNÓSTICO DE CORREOS — Solo acceso local
// Abre: http://localhost/SystemFntsBro/tests/test_mail_diag.php
// ================================================================
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'])) {
    http_response_code(403); exit('Acceso denegado.');
}

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/mailer.php';

$paso = $_GET['paso'] ?? '1';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Diagnóstico Correos</title>
<style>
body{font-family:monospace;background:#f4f7fb;padding:30px;color:#0f1e3d;}
h1{color:#1a2b5e;font-size:20px;}
h2{color:#1a2b5e;font-size:15px;border-bottom:2px solid #2ec4b6;padding-bottom:6px;margin-top:28px;}
.ok{color:#10b981;font-weight:700;}
.err{color:#e84545;font-weight:700;}
.warn{color:#f59e0b;font-weight:700;}
.box{background:#fff;border:1px solid #D8E2EE;border-radius:8px;padding:16px 20px;margin:10px 0;}
.row{padding:6px 0;border-bottom:1px solid #f0f2f8;display:flex;gap:16px;}
.row:last-child{border-bottom:none;}
.label{color:#4a5f82;min-width:200px;}
table{border-collapse:collapse;width:100%;}
td,th{padding:8px 12px;border:1px solid #D8E2EE;font-size:13px;}
th{background:#EEF2F7;color:#1a2b5e;}
a.btn{display:inline-block;padding:8px 18px;background:#2ec4b6;color:#fff;border-radius:6px;text-decoration:none;margin:6px 4px;font-size:13px;}
a.btn.navy{background:#1a2b5e;}
pre{background:#1a2b5e;color:#2ec4b6;padding:14px;border-radius:6px;overflow-x:auto;font-size:12px;}
</style>
</head>
<body>
<h1>🔍 Diagnóstico de Correos — Fuentes Bros</h1>
<p>
  <a class="btn" href="?paso=1">Paso 1: Usuarios en BD</a>
  <a class="btn" href="?paso=2">Paso 2: Test SMTP directo</a>
  <a class="btn" href="?paso=3">Paso 3: Simular creación de tarea</a>
  <a class="btn navy" href="?paso=4">Paso 4: Enviar correo real a un usuario</a>
</p>

<?php if ($paso === '1'): ?>
<!-- ═══ PASO 1: VER USUARIOS Y EMAILS ═══ -->
<h2>Paso 1 — Usuarios registrados y sus emails</h2>
<div class="box">
<?php
$res = $conn->query("SELECT id, nombre, email, rol FROM usuarios ORDER BY id ASC");
if (!$res || $res->num_rows === 0) {
    echo '<p class="err">No hay usuarios en la BD.</p>';
} else {
    echo '<table><tr><th>ID</th><th>Nombre</th><th>Email</th><th>Rol</th><th>Email válido?</th></tr>';
    while ($u = $res->fetch_assoc()) {
        $emailOk = !empty($u['email']) && filter_var($u['email'], FILTER_VALIDATE_EMAIL);
        $flag = $emailOk ? '<span class="ok">✓ OK</span>' : '<span class="err">✗ VACÍO o INVÁLIDO</span>';
        echo '<tr>';
        echo '<td>'.(int)$u['id'].'</td>';
        echo '<td>'.htmlspecialchars($u['nombre']).'</td>';
        echo '<td>'.htmlspecialchars($u['email'] ?? '(vacío)').'</td>';
        echo '<td>'.htmlspecialchars($u['rol']).'</td>';
        echo '<td>'.$flag.'</td>';
        echo '</tr>';
    }
    echo '</table>';
}
?>
</div>
<p><strong>Diagnóstico:</strong> Si algún usuario tiene email vacío o inválido, el correo se silencia y nunca llega. Corrígelo en Usuarios.</p>

<?php elseif ($paso === '2'): ?>
<!-- ═══ PASO 2: TEST SMTP ═══ -->
<h2>Paso 2 — Test SMTP (conexión al servidor de correo)</h2>
<div class="box">
<?php
// Revisar que PHPMailer esté
$phpmailerPath = __DIR__ . '/../app/helpers/PHPMailer/PHPMailer.php';
if (!file_exists($phpmailerPath)) {
    echo '<p class="err">✗ PHPMailer no encontrado en: '.$phpmailerPath.'</p>';
} else {
    echo '<p class="ok">✓ PHPMailer encontrado</p>';
}

// Revisar constantes
$checks = [
    'MAIL_HOST'      => defined('MAIL_HOST')      ? MAIL_HOST      : 'NO DEFINIDA',
    'MAIL_PORT'      => defined('MAIL_PORT')      ? MAIL_PORT      : 'NO DEFINIDA',
    'MAIL_USER'      => defined('MAIL_USER')      ? MAIL_USER      : 'NO DEFINIDA',
    'MAIL_FROM'      => defined('MAIL_FROM')      ? MAIL_FROM      : 'NO DEFINIDA',
    'MAIL_FROM_NAME' => defined('MAIL_FROM_NAME') ? MAIL_FROM_NAME : 'NO DEFINIDA',
];
echo '<table><tr><th>Constante</th><th>Valor</th></tr>';
foreach ($checks as $k => $v) {
    $ok = ($v !== 'NO DEFINIDA');
    echo '<tr><td>'.$k.'</td><td>'.($ok ? '<span class="ok">'.$v.'</span>' : '<span class="err">'.$v.'</span>').'</td></tr>';
}
echo '</table>';
?>
</div>

<h2>Test de envío SMTP real (a ti mismo)</h2>
<div class="box">
<?php
$testTo = ['huronfelix18@gmail.com' => 'Admin Test'];
$html = '<p style="font-family:Arial;color:#1a2b5e;">Correo de prueba SMTP desde el sistema. Si ves esto, <strong>SMTP funciona</strong>.</p>';
$ok = mail_enviar($testTo, 'Test SMTP — Fuentes Bros', $html);
if ($ok) {
    echo '<p class="ok">✓ Correo enviado a huronfelix18@gmail.com — revisa tu bandeja (y spam)</p>';
} else {
    echo '<p class="err">✗ Falló el envío — revisa el error_log de PHP</p>';
}
?>
</div>

<?php elseif ($paso === '3'): ?>
<!-- ═══ PASO 3: SIMULAR FLUJO mail_notificar_tarea_asignada ═══ -->
<h2>Paso 3 — Simular flujo completo: creación de tarea</h2>
<?php
// Buscar usuarios con email válido
$res = $conn->query("SELECT id, nombre, email, rol FROM usuarios WHERE email IS NOT NULL AND email != '' ORDER BY id ASC");
$usuarios = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
?>
<div class="box">
<p>Usuarios disponibles para la prueba:</p>
<table>
<tr><th>ID</th><th>Nombre</th><th>Email</th><th>Rol</th></tr>
<?php foreach ($usuarios as $u): ?>
<tr>
  <td><?= (int)$u['id'] ?></td>
  <td><?= htmlspecialchars($u['nombre']) ?></td>
  <td><?= htmlspecialchars($u['email']) ?></td>
  <td><?= htmlspecialchars($u['rol']) ?></td>
</tr>
<?php endforeach; ?>
</table>
</div>

<?php if (empty($usuarios)): ?>
<p class="err">No hay usuarios con email. Eso explica por qué no llegan correos.</p>
<?php else:
    // Actor = primer lider, Asignado = primer usuario distinto del actor
    $actor    = null;
    $asignado = null;
    foreach ($usuarios as $u) {
        if (!$actor && $u['rol'] === 'lider') $actor = $u;
    }
    if (!$actor) $actor = $usuarios[0]; // fallback
    foreach ($usuarios as $u) {
        if (!$asignado && (int)$u['id'] !== (int)$actor['id']) $asignado = $u;
    }
    if (!$asignado) $asignado = $usuarios[0];

    $tarea_fake = [
        'proyecto_nombre' => 'Prueba Diagnóstico',
        'descripcion'     => 'Tarea de prueba — verifica que el correo llegue',
        'prioridad'       => 'Normal',
        'estado'          => 'Asignado',
        'fecha_inicio'    => date('Y-m-d'),
        'fecha_termino'   => date('Y-m-d', strtotime('+7 days')),
    ];

    echo '<h2>Resultado de simulación</h2>';
    echo '<div class="box">';
    echo '<div class="row"><span class="label">Actor (lider que crea):</span><span>'.$actor['nombre'].' (ID '.$actor['id'].') — '.$actor['email'].'</span></div>';
    echo '<div class="row"><span class="label">Asignado (distinto):</span><span>'.$asignado['nombre'].' (ID '.$asignado['id'].') — '.$asignado['email'].'</span></div>';
    echo '<div class="row"><span class="label">Participantes:</span><span>(ninguno)</span></div>';
    echo '</div>';

    // Trazar manualmente qué haría mail_notificar_tarea_asignada
    echo '<h2>Trazado manual del flujo</h2>';
    echo '<div class="box">';
    $asignado_id = (int)$asignado['id'];
    $actor_id    = (int)$actor['id'];
    echo '<div class="row"><span class="label">$asignado_id:</span><span>'.$asignado_id.'</span></div>';
    echo '<div class="row"><span class="label">$actor_id:</span><span>'.$actor_id.'</span></div>';
    echo '<div class="row"><span class="label">Son distintos:</span><span>'.($asignado_id !== $actor_id ? '<span class="ok">SI</span>' : '<span class="err">NO — aquí falla</span>').'</span></div>';

    // Verificar que mail_usuario_por_id funciona
    $stmt = $conn->prepare("SELECT nombre, email FROM usuarios WHERE id=? LIMIT 1");
    $stmt->bind_param("i", $asignado_id);
    $stmt->execute();
    $uRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($uRow && !empty($uRow['email'])) {
        echo '<div class="row"><span class="label">mail_usuario_por_id('.$asignado_id.'):</span><span class="ok">✓ '.$uRow['nombre'].' &lt;'.$uRow['email'].'&gt;</span></div>';
    } else {
        echo '<div class="row"><span class="label">mail_usuario_por_id('.$asignado_id.'):</span><span class="err">✗ No retorna datos — aquí falla</span></div>';
    }
    echo '</div>';

    // Llamar función real y capturar lo que pasa
    echo '<h2>Enviando correo real ahora (asignado = '.$asignado['nombre'].')...</h2>';
    mail_notificar_tarea_asignada(
        $conn,
        $tarea_fake,
        $asignado_id,
        [],
        $actor_id
    );

    // Detectar dónde está el error_log real
    $logCandidates = [
        __DIR__ . '/../error_log',
        ini_get('error_log'),
        'C:/xampp/php/logs/php_error_log',
        'C:/xampp/apache/logs/error.log',
    ];
    echo '<h2>Log del mailer</h2>';
    $found = false;
    foreach ($logCandidates as $logFile) {
        if ($logFile && file_exists($logFile)) {
            $lines    = file($logFile);
            $last50   = array_slice($lines, -50);
            $mailerLines = array_filter($last50, fn($l) => str_contains($l, 'MAILER'));
            echo '<div class="box"><p>📄 Log: <code>'.htmlspecialchars($logFile).'</code></p>';
            if (!empty($mailerLines)) {
                echo '<pre>';
                foreach ($mailerLines as $l) echo htmlspecialchars($l);
                echo '</pre>';
                $found = true;
            } else {
                echo '<p class="warn">Sin entradas MAILER aquí.</p>';
            }
            echo '</div>';
        }
    }
    if (!$found) {
        echo '<div class="box">';
        echo '<p class="warn">No se encontró log con entradas MAILER. PHP error_log configurado en: <code>'.htmlspecialchars(ini_get('error_log') ?: '(ninguno)').'</code></p>';
        // Forzar un log ahora mismo
        error_log('[MAILER-TEST] Prueba de log desde test_mail_diag.php — '.date('Y-m-d H:i:s'));
        echo '<p>Se escribió una línea de prueba al log. Ruta PHP error_log: <code>'.htmlspecialchars(ini_get('error_log') ?: 'no configurado').'</code></p>';
        echo '</div>';
    }
endif; ?>

<?php elseif ($paso === '4'): ?>
<!-- ═══ PASO 4: ENVIAR A USUARIO ESPECÍFICO ═══ -->
<h2>Paso 4 — Enviar correo a cada usuario con email</h2>
<div class="box">
<?php
$res = $conn->query("SELECT id, nombre, email FROM usuarios WHERE email IS NOT NULL AND email != '' ORDER BY id ASC");
$usuarios = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];

if (empty($usuarios)) {
    echo '<p class="err">No hay usuarios con email.</p>';
} else {
    foreach ($usuarios as $u) {
        if (!filter_var($u['email'], FILTER_VALIDATE_EMAIL)) {
            echo '<p class="warn">✗ Email inválido para '.$u['nombre'].': '.htmlspecialchars($u['email']).'</p>';
            continue;
        }
        $to = [$u['email'] => $u['nombre']];
        $html = '<div style="font-family:Arial;padding:20px;"><h2 style="color:#1a2b5e;">Prueba de correo</h2><p>Hola <strong>'.htmlspecialchars($u['nombre']).'</strong>, este es un correo de prueba del sistema Fuentes Bros.</p><p style="color:#4a5f82;font-size:13px;">Si recibes esto, el sistema puede enviarte correos correctamente.</p></div>';
        $ok = mail_enviar($to, 'Prueba — Sistema Fuentes Bros', $html);
        if ($ok) {
            echo '<p class="ok">✓ Enviado a '.htmlspecialchars($u['nombre']).' &lt;'.htmlspecialchars($u['email']).'&gt;</p>';
        } else {
            echo '<p class="err">✗ FALLÓ para '.htmlspecialchars($u['nombre']).' &lt;'.htmlspecialchars($u['email']).'&gt;</p>';
        }
    }
}
?>
</div>

<h2>Log del mailer (últimas 30 líneas)</h2>
<div class="box">
<?php
$logFile = __DIR__ . '/../error_log';
if (file_exists($logFile)) {
    $lines = file($logFile);
    $last30 = array_slice($lines, -30);
    $mailerLines = array_filter($last30, fn($l) => str_contains($l, 'MAILER'));
    if (!empty($mailerLines)) {
        echo '<pre>';
        foreach ($mailerLines as $l) echo htmlspecialchars($l);
        echo '</pre>';
    } else {
        echo '<p class="warn">No hay líneas MAILER en el log reciente.</p>';
    }
} else {
    echo '<p class="warn">No se encontró error_log en: '.$logFile.'</p>';
}
?>
</div>
<?php endif; ?>

</body>
</html>
