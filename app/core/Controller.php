<?php
/**
 * Controller base para cargar vistas de manera consistente.
 */
class Controller
{
    /**
     * Renderiza una vista desde /views, pasando datos como variables locales.
     * Ej: $this->view('tareas/list', ['tareas' => $tareas]);
     */
    protected function view(string $ruta, array $data = []): void
    {
        // convierte ['tareas' => $tareas] en $tareas
        if (!empty($data)) {
            extract($data, EXTR_SKIP);
        }

        // rutas absolutas a layouts comunes para que siempre existan
        $viewsRoot = __DIR__ . '/../../views/';
        $header = $viewsRoot . 'layouts/header.php';
        $footer = $viewsRoot . 'layouts/footer.php';
        $vista  = $viewsRoot . $ruta . '.php';

        // incluye header si existe
        if (file_exists($header)) {
            include $header;
        }

        // incluye la vista solicitada
        if (file_exists($vista)) {
            include $vista;
        } else {
            http_response_code(404);
            echo "<div style='padding:20px;color:#fff;background:#7f1d1d;border:1px solid #b91c1c;border-radius:8px'>
                    Vista no encontrada: <code>{$ruta}.php</code>
                  </div>";
        }

        // incluye footer si existe
        if (file_exists($footer)) {
            include $footer;
        }
    }

    /**
     * Redirección segura.
     */
    protected function redirect(string $path): void
    {
        if (!headers_sent()) {
            header("Location: {$path}");
            exit;
        }
        // fallback si ya hubo salida
        echo "<script>location.href=" . json_encode($path) . ";</script>";
        exit;
    }

    /**
     * Verifica sesión; si no hay usuario, envía a login.
     * Puedes llamarlo al inicio de acciones que requieran login.
     */
    protected function requireLogin(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['usuario_data'])) {
            $this->redirect('/SystemFntsBro/views/login.php');
        }
    }
}
