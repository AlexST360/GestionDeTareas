<?php
// ============================================================
// Test Suite — Sistema Fuentes Bros
// Acceso: localhost/SystemFntsBro/tests/index.php
//  Solo accesible desde localhost
// ============================================================

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/TestRunner.php';

$suites_files = [
    'test_login.php',
    'test_permisos.php',
    'test_uploads.php',
];

/** @var TestRunner[] $suites */
$suites      = [];
$total_pass  = 0;
$total_fail  = 0;

foreach ($suites_files as $file) {
    $runner = require __DIR__ . '/' . $file;
    if ($runner instanceof TestRunner) {
        $suites[]    = $runner;
        $total_pass += $runner->getPassed();
        $total_fail += $runner->getFailed();
    }
}

$total      = $total_pass + $total_fail;
$all_passed = $total_fail === 0;
$pct        = $total > 0 ? round(($total_pass / $total) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Tests — Fuentes Bros</title>
<link href="https://fonts.googleapis.com/css2?family=Jost:wght@300;400;500;600;700&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body {
    font-family: 'Jost', sans-serif;
    background: #EEF2F7;
    color: #0f1e3d;
    padding: 32px;
    min-height: 100vh;
}
.header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 28px;
}
.header h1 { font-size: 22px; font-weight: 700; }
.header small { font-size: 13px; color: #4a5f82; font-family: 'DM Mono', monospace; }
.summary {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 28px;
}
.stat-card {
    background: #fff;
    border-radius: 10px;
    padding: 20px 24px;
    border: 1px solid #D8E2EE;
    text-align: center;
}
.stat-card .val {
    font-size: 36px;
    font-weight: 800;
    line-height: 1;
    margin-bottom: 4px;
}
.stat-card .lbl {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: #4a5f82;
}
.val.green  { color: #10b981; }
.val.red    { color: #e84545; }
.val.navy   { color: #1a2b5e; }
.progress-wrap { margin-bottom: 28px; }
.progress-bar-bg {
    background: #D8E2EE;
    border-radius: 99px;
    height: 10px;
    overflow: hidden;
}
.progress-bar-fill {
    height: 100%;
    border-radius: 99px;
    transition: width .4s;
}
.progress-label {
    font-size: 13px;
    color: #4a5f82;
    margin-top: 6px;
    text-align: right;
    font-family: 'DM Mono', monospace;
}
.suite-card {
    background: #fff;
    border-radius: 10px;
    border: 1px solid #D8E2EE;
    margin-bottom: 20px;
    overflow: hidden;
}
.suite-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 20px;
    background: #F8FAFC;
    border-bottom: 1px solid #D8E2EE;
}
.suite-name { font-size: 14px; font-weight: 700; }
.suite-count {
    font-size: 12px;
    font-family: 'DM Mono', monospace;
    color: #4a5f82;
}
.suite-count span.ok  { color: #10b981; font-weight: 700; }
.suite-count span.err { color: #e84545; font-weight: 700; }
.test-list { padding: 8px 0; }
.test-row {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 8px 20px;
    font-size: 13.5px;
    border-bottom: 1px solid #F0F4F8;
}
.test-row:last-child { border-bottom: none; }
.dot {
    width: 8px; height: 8px;
    border-radius: 50%;
    margin-top: 5px;
    flex-shrink: 0;
}
.dot.pass { background: #10b981; }
.dot.fail { background: #e84545; }
.test-name { flex: 1; color: #0f1e3d; }
.test-detail {
    font-size: 12px;
    color: #e84545;
    font-family: 'DM Mono', monospace;
    margin-top: 2px;
}
.badge-all-pass {
    display: inline-block;
    background: #D1FAF0;
    color: #10b981;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .8px;
    text-transform: uppercase;
    padding: 3px 10px;
    border-radius: 99px;
}
.badge-has-fail {
    display: inline-block;
    background: #FEE8E8;
    color: #e84545;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .8px;
    text-transform: uppercase;
    padding: 3px 10px;
    border-radius: 99px;
}
.run-again {
    margin-top: 24px;
    text-align: center;
}
.run-again a {
    display: inline-block;
    background: #2ec4b6;
    color: #fff;
    text-decoration: none;
    font-size: 13.5px;
    font-weight: 600;
    padding: 10px 24px;
    border-radius: 6px;
}
.run-again a:hover { background: #1fa99d; }
.ts {
    font-family: 'DM Mono', monospace;
    font-size: 12px;
    color: #8899bb;
}
</style>
</head>
<body>

<div class="header">
    <div>
        <h1>Suite de Tests — Sistema Fuentes Bros</h1>
        <span class="ts"><?= date('Y-m-d H:i:s') ?></span>
    </div>
    <?= $all_passed
        ? '<span class="badge-all-pass">✓ Todos pasaron</span>'
        : '<span class="badge-has-fail">✗ Hay fallos</span>' ?>
</div>

<div class="summary">
    <div class="stat-card">
        <div class="val navy"><?= $total ?></div>
        <div class="lbl">Total</div>
    </div>
    <div class="stat-card">
        <div class="val green"><?= $total_pass ?></div>
        <div class="lbl">Pasaron</div>
    </div>
    <div class="stat-card">
        <div class="val red"><?= $total_fail ?></div>
        <div class="lbl">Fallaron</div>
    </div>
</div>

<div class="progress-wrap">
    <div class="progress-bar-bg">
        <div class="progress-bar-fill" style="width:<?= $pct ?>%;background:<?= $all_passed ? '#10b981' : '#e84545' ?>"></div>
    </div>
    <div class="progress-label"><?= $pct ?>% (<?= $total_pass ?>/<?= $total ?>)</div>
</div>

<?php foreach ($suites as $suite): ?>
<div class="suite-card">
    <div class="suite-header">
        <span class="suite-name"><?= htmlspecialchars($suite->getSuite()) ?></span>
        <span class="suite-count">
            <span class="ok"><?= $suite->getPassed() ?> ✓</span>
            &nbsp;/&nbsp;
            <span class="err"><?= $suite->getFailed() ?> ✗</span>
            &nbsp;&mdash;&nbsp;<?= $suite->getTotal() ?> tests
        </span>
    </div>
    <div class="test-list">
        <?php foreach ($suite->getResults() as [$status, $name, $detail]): ?>
        <div class="test-row">
            <div class="dot <?= $status ?>"></div>
            <div>
                <div class="test-name"><?= htmlspecialchars($name) ?></div>
                <?php if ($detail): ?>
                    <div class="test-detail"><?= htmlspecialchars($detail) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>

<div class="run-again">
    <a href="?">↻ Correr de nuevo</a>
</div>

<div style="margin-top:28px;background:#fff;border-radius:10px;border:1px solid #D8E2EE;padding:20px 24px;">
    <div style="font-size:11px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:#4a5f82;margin-bottom:12px;">Tests adicionales (standalone)</div>
    <div style="display:flex;flex-direction:column;gap:8px;">
        <a href="test_filtros_tablero.php" target="_blank" style="font-size:13.5px;color:#1a2b5e;text-decoration:none;display:flex;align-items:center;gap:8px;"><span style="color:#2ec4b6;">→</span> Filtros tablero principal</a>
        <a href="test_notificaciones.php" target="_blank" style="font-size:13.5px;color:#1a2b5e;text-decoration:none;display:flex;align-items:center;gap:8px;"><span style="color:#2ec4b6;">→</span> Notificaciones campanita</a>
        <a href="test_resumen_proyectos.php" target="_blank" style="font-size:13.5px;color:#1a2b5e;text-decoration:none;display:flex;align-items:center;gap:8px;"><span style="color:#2ec4b6;">→</span> Resumen de proyectos (tarjetas)</a>
        <a href="test_resumen_grid.php?token=fbtest2026" target="_blank" style="font-size:13.5px;color:#1a2b5e;text-decoration:none;display:flex;align-items:center;gap:8px;"><span style="color:#2ec4b6;">→</span> Grid proyectos — límite 50 + filtro por rol</a>
    </div>
</div>

</body>
</html>
