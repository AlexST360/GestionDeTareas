<?php
// ============================================================
// MAILER — Envío de correos vía SMTP (cPanel fuentesglobal.cl)
// ============================================================

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception as MailException;

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

// ------------------------------------------------------------
// Configuración SMTP — lee desde .env (mismo patrón que config/config.php)
// ------------------------------------------------------------
if (!isset($_ENV['MAIL_HOST'])) {
    $_envFile = __DIR__ . '/../../.env';
    if (file_exists($_envFile)) {
        foreach (file($_envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $_line) {
            if (str_starts_with(trim($_line), '#') || !str_contains($_line, '=')) continue;
            [$_k, $_v] = explode('=', $_line, 2);
            $_ENV[trim($_k)] = trim($_v);
        }
    }
}

define('MAIL_HOST',     $_ENV['MAIL_HOST'] ?? '');
define('MAIL_PORT',     (int)($_ENV['MAIL_PORT'] ?? 465));
define('MAIL_USER',     $_ENV['MAIL_USER'] ?? '');
define('MAIL_PASS',     $_ENV['MAIL_PASS'] ?? '');
define('MAIL_FROM',     $_ENV['MAIL_FROM'] ?? '');
define('MAIL_FROM_NAME',$_ENV['MAIL_FROM_NAME'] ?? 'Sistema');

// ------------------------------------------------------------
// Función base: enviar un correo
// $to   = ['email@correo.cl' => 'Nombre', ...]
// ------------------------------------------------------------
function _mailer_log(string $msg): void {
    $f = __DIR__ . '/../../mailer.log';
    file_put_contents($f, date('[Y-m-d H:i:s] ') . $msg . PHP_EOL, FILE_APPEND | LOCK_EX);
    error_log($msg);
}

function mail_enviar(array $to, string $asunto, string $cuerpo_html): bool {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = MAIL_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = MAIL_USER;
        $mail->Password   = MAIL_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = MAIL_PORT;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);

        foreach ($to as $email => $nombre) {
            $mail->addAddress($email, $nombre);
        }

        $mail->isHTML(true);
        $mail->Subject = $asunto;
        $mail->Body    = $cuerpo_html;
        $mail->AltBody = strip_tags($cuerpo_html);

        $mail->send();
        _mailer_log('[MAILER OK] Asunto: "' . $asunto . '" | Destinatarios: ' . implode(', ', array_keys($to)));
        return true;
    } catch (MailException $e) {
        _mailer_log('[MAILER ERROR] ' . $mail->ErrorInfo . ' | Asunto: "' . $asunto . '" | Destinatarios: ' . implode(', ', array_keys($to)));
        return false;
    }
}

// ------------------------------------------------------------
// Obtener email y nombre de un usuario por ID
// ------------------------------------------------------------
function mail_usuario_por_id($conn, int $id): ?array {
    $stmt = $conn->prepare("SELECT nombre, email FROM usuarios WHERE id=? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row || empty($row['email'])) return null;
    return $row;
}

// ------------------------------------------------------------
// Notificación: tarea asignada
// Se llama cuando se crea o edita una tarea
// $tarea         = array con datos de la tarea
// $asignado_id   = ID del usuario asignado principal
// $participantes = array de IDs de participantes
// $actor_id      = ID del usuario que está creando la tarea
// ------------------------------------------------------------
function mail_notificar_tarea_asignada($conn, array $tarea, int $asignado_id, array $participantes, int $actor_id): void {
    _mailer_log('[MAILER INIT] notificar_tarea_asignada | asignado_id=' . $asignado_id . ' | actor_id=' . $actor_id . ' | participantes=' . implode(',', $participantes) . ' | proyecto=' . ($tarea['proyecto_nombre'] ?? '?'));

    // Recopilar destinatarios únicos — todos los involucrados sin excepción
    $destinatarios_ids = [];

    if ($asignado_id > 0) {
        $destinatarios_ids[$asignado_id] = true;
    }
    foreach ($participantes as $pid) {
        $pid = (int)$pid;
        if ($pid > 0) {
            $destinatarios_ids[$pid] = true;
        }
    }

    if (empty($destinatarios_ids)) {
        _mailer_log('[MAILER SKIP] destinatarios_ids vacío — nadie a quien enviar');
        return;
    }

    // Construir lista de destinatarios con email
    $to = [];
    foreach (array_keys($destinatarios_ids) as $uid) {
        $u = mail_usuario_por_id($conn, $uid);
        if ($u) {
            $to[$u['email']] = $u['nombre'];
        } else {
            _mailer_log('[MAILER WARN] usuario_id=' . $uid . ' no encontrado o sin email');
        }
    }

    if (empty($to)) {
        _mailer_log('[MAILER SKIP] lista $to vacía después de buscar emails');
        return;
    }

    $proyecto  = htmlspecialchars($tarea['proyecto_nombre'] ?? 'Sin proyecto');
    $descripcion = htmlspecialchars($tarea['descripcion'] ?? '');
    $prioridad = htmlspecialchars($tarea['prioridad'] ?? 'Normal');
    $estado    = htmlspecialchars($tarea['estado'] ?? '');
    $f_inicio  = $tarea['fecha_inicio']  ? date('d/m/Y', strtotime($tarea['fecha_inicio']))  : '—';
    $f_termino = $tarea['fecha_termino'] ? date('d/m/Y', strtotime($tarea['fecha_termino'])) : '—';
    $url       = 'https://fuentesglobal.cl/SystemFntsBro/views/login.php';

    $colores_prioridad = [
        'Alta'       => '#e84545',
        'Importante' => '#f59e0b',
        'Normal'     => '#3b82f6',
        'Baja'       => '#8899bb',
    ];
    $color_prioridad = $colores_prioridad[$tarea['prioridad'] ?? 'Normal'] ?? '#3b82f6';

    $html = "
    <div style='font-family:Arial,sans-serif;max-width:600px;margin:0 auto;background:#f4f7fb;padding:24px;border-radius:8px;'>
        <div style='background:#1a2b5e;padding:20px 24px;border-radius:8px 8px 0 0;'>
            <span style='color:#2ec4b6;font-size:20px;font-weight:700;'>Sistema Fuentes Bros</span>
        </div>
        <div style='background:#ffffff;padding:28px 24px;border-radius:0 0 8px 8px;border:1px solid #D8E2EE;'>
            <h2 style='color:#0f1e3d;font-size:18px;margin:0 0 16px;'>Se te asignó una tarea</h2>

            <table style='width:100%;border-collapse:collapse;font-size:14px;color:#0f1e3d;'>
                <tr>
                    <td style='padding:8px 0;color:#4a5f82;width:120px;'>Proyecto</td>
                    <td style='padding:8px 0;font-weight:600;'>{$proyecto}</td>
                </tr>
                <tr>
                    <td style='padding:8px 0;color:#4a5f82;'>Descripción</td>
                    <td style='padding:8px 0;'>{$descripcion}</td>
                </tr>
                <tr>
                    <td style='padding:8px 0;color:#4a5f82;'>Estado</td>
                    <td style='padding:8px 0;'>{$estado}</td>
                </tr>
                <tr>
                    <td style='padding:8px 0;color:#4a5f82;'>Prioridad</td>
                    <td style='padding:8px 0;'>
                        <span style='background:{$color_prioridad};color:#fff;padding:2px 10px;border-radius:4px;font-size:12px;'>{$prioridad}</span>
                    </td>
                </tr>
                <tr>
                    <td style='padding:8px 0;color:#4a5f82;'>Inicio</td>
                    <td style='padding:8px 0;'>{$f_inicio}</td>
                </tr>
                <tr>
                    <td style='padding:8px 0;color:#4a5f82;'>Término</td>
                    <td style='padding:8px 0;'>{$f_termino}</td>
                </tr>
            </table>

            <div style='margin-top:24px;'>
                <a href='{$url}'
                   style='background:#2ec4b6;color:#fff;padding:10px 22px;border-radius:6px;text-decoration:none;font-size:14px;font-weight:600;display:inline-block;'>
                    Ver tarea
                </a>
            </div>

            <p style='margin-top:24px;font-size:12px;color:#8899bb;'>
                Este es un correo automático del Sistema Fuentes Bros. No responder a este mensaje.
            </p>
        </div>
    </div>";

    $asunto = "Nueva tarea asignada: {$proyecto}";
    mail_enviar($to, $asunto, $html);
}
