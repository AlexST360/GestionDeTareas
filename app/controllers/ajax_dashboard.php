<?php
session_start();
require_once __DIR__ . '/../helpers/functions.php';

header('Content-Type: application/json');

// Devuelve los conteos actuales
echo json_encode([
    'activas'    => tareas_contar_estado('En curso'),
    'vencen'     => tareas_por_vencer(),
    'completadas'=> tareas_contar_estado('Terminado') + tareas_contar_estado('Listo')
]);
exit;
?>
