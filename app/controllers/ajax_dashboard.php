<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../helpers/functions.php';

header('Content-Type: application/json');

echo json_encode([
    'activas'    => tareas_contar_activas(),
    'vencen'     => tareas_por_vencer(),
    'completadas'=> tareas_contar_estado('Terminado') + tareas_contar_estado('Listo'),
]);
exit;
