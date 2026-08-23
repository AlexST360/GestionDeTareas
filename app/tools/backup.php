<?php
// ============================================================
// Backup Automático - Sistema Fuentes Bros (versión extendida compatible)
// ============================================================
// - Basado en tu versión funcional actual
// - Respaldos diarios y mensuales
// - Rotación automática de 30 días
// - Registro de logs detallado
// ============================================================

// ── Acceso restringido: solo Admin autenticado o CLI ──────────
if (PHP_SAPI !== 'cli') {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $rolId = (int)($_SESSION['rol_id'] ?? 0);
    if ($rolId !== 1) {
        http_response_code(403);
        exit('Acceso denegado.');
    }
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/SystemFntsBro/config/config.php';
date_default_timezone_set('America/Santiago');

// ---------------- CONFIGURACIÓN ----------------
$backupRoot     = __DIR__ . '/../../backups/';
$dailyDir       = $backupRoot . 'diarios/';
$monthlyDir     = $backupRoot . 'mensuales/';
$logsDir        = $backupRoot . 'logs/';
$uploadsDir     = __DIR__ . '/../../uploads/';
$retentionDays  = 30;

// ---------------- CREAR ESTRUCTURA ----------------
foreach ([$backupRoot, $dailyDir, $monthlyDir, $logsDir] as $dir) {
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $htaccess = $dir . '.htaccess';
    if (!file_exists($htaccess)) {
        file_put_contents($htaccess, "Options -Indexes\n<FilesMatch \"\\.php$\">\nDeny from all\n</FilesMatch>\n");
    }
}

echo "<h2>Respaldo iniciado...</h2><pre>";

// ============================================================
// RESPALDO DE BASE DE DATOS
// ============================================================

if (!isset($conn) || $conn->connect_error) {
    die("Error de conexión a la base de datos.\n");
}

// Carpeta diaria con fecha y hora
$folderName = date('Y-m-d_His');
$folderPath = $dailyDir . $folderName . '/';
mkdir($folderPath, 0755, true);

$dbFile = $folderPath . 'db_fuentesg_sistema.sql';
$tables = [];
$res = $conn->query("SHOW TABLES");
while ($row = $res->fetch_row()) $tables[] = $row[0];

$sqlBackup = "-- Backup generado " . date('Y-m-d H:i:s') . "\n\n";

foreach ($tables as $table) {
    $create = $conn->query("SHOW CREATE TABLE `$table`")->fetch_assoc();
    $sqlBackup .= "\nDROP TABLE IF EXISTS `$table`;\n" . $create['Create Table'] . ";\n\n";

    $rows = $conn->query("SELECT * FROM `$table`");
    while ($r = $rows->fetch_assoc()) {
        $cols = array_map(fn($v) => '`' . $v . '`', array_keys($r));
        $vals = array_map(fn($v) => ($v === null ? 'NULL' : "'" . $conn->real_escape_string($v) . "'"), array_values($r));
        $sqlBackup .= "INSERT INTO `$table` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
    }
}

file_put_contents($dbFile, $sqlBackup);
echo "[OK] Base de datos exportada: $dbFile\n";

// ============================================================
// RESPALDO DE ARCHIVOS /uploads
// ============================================================

$zipFile = $folderPath . 'uploads_backup.zip';
$zip = new ZipArchive();

if ($zip->open($zipFile, ZipArchive::CREATE) === TRUE) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($uploadsDir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $relativePath = substr($file->getRealPath(), strlen($uploadsDir));
            $zip->addFile($file->getRealPath(), $relativePath);
        }
    }
    $zip->close();
    echo "[OK] Archivos comprimidos: $zipFile\n";
} else {
    echo "[ERROR] No se pudo crear el archivo ZIP.\n";
}

// ============================================================
// RESPALDO MENSUAL (solo el día 1 de cada mes)
// ============================================================

if (date('j') == 1) {
    $monthName = date('Y-m');
    $monthlyZip = $monthlyDir . "backup_mensual_{$monthName}.zip";

    $zip = new ZipArchive();
    if ($zip->open($monthlyZip, ZipArchive::CREATE) === TRUE) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($folderPath, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $relativePath = substr($file->getRealPath(), strlen($folderPath));
                $zip->addFile($file->getRealPath(), $relativePath);
            }
        }
        $zip->close();
        echo "[OK] Backup mensual creado: $monthlyZip\n";
    } else {
        echo "[ERROR] No se pudo crear el backup mensual.\n";
    }
}

// ============================================================
// LIMPIEZA AUTOMÁTICA (elimina backups diarios > 30 días)
// ============================================================

foreach (glob($dailyDir . '*') as $dir) {
    if (is_dir($dir)) {
        $age = (time() - filemtime($dir)) / (60 * 60 * 24);
        if ($age > $retentionDays) {
            exec('rm -rf ' . escapeshellarg($dir));
            echo "[INFO] Backup antiguo eliminado: $dir\n";
        }
    }
}

// ============================================================
// LOGS AUTOMÁTICOS
// ============================================================

$logFile = $logsDir . 'backup.log';
$fecha = date('Y-m-d H:i:s');
$tamanoSQL = file_exists($dbFile) ? filesize($dbFile) : 0;
$tamanoZIP = file_exists($zipFile) ? filesize($zipFile) : 0;
$tipoEjecucion = (php_sapi_name() === 'cli') ? 'CRON' : 'MANUAL';

$logEntry = "[$fecha][$tipoEjecucion] Carpeta: $folderName | SQL: "
    . round($tamanoSQL / 1024, 1) . " KB | ZIP: "
    . round($tamanoZIP / 1024, 1) . " KB\n";

file_put_contents($logFile, $logEntry, FILE_APPEND);
echo "[INFO] Registro añadido a backups/logs/backup.log\n";

echo "\nRespaldo completado correctamente.\n</pre>";
?>
