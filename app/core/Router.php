<?php
// ============================================================
// Router.php
// Sistema de ruteo centralizado del Sistema Fuentes Bros
// ============================================================
// Este archivo recibe las peticiones desde index.php y decide
// qué controlador y qué acción ejecutar, siguiendo la estructura
// del patrón MVC utilizado en el proyecto.
// ============================================================

class Router
{
    public static function handle($conn)
    {
        // --------------------------------------------------------
        // 1. Obtener la ruta solicitada (sin el dominio ni los parámetros GET)
        // --------------------------------------------------------
        $uri = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');

        // --------------------------------------------------------
        // 2. Si el sistema está en una carpeta (ejemplo: sistemafbros/),
        //    eliminamos ese prefijo para trabajar con rutas internas limpias.
        // --------------------------------------------------------
        $uri = preg_replace('#^sistemafbros/#', '', $uri);

        // --------------------------------------------------------
        // 3. Si no se pasa ninguna ruta, se redirige al panel principal
        // --------------------------------------------------------
        if ($uri === '' || $uri === 'index.php') {
            header('Location: /SystemFntsBro/views/panel.php');
            exit;
        }

        // --------------------------------------------------------
        // 4. Separar la ruta en partes: controlador / acción / id (opcional)
        // --------------------------------------------------------
        $segments = explode('/', $uri);
        $controllerName = ucfirst($segments[0]) . 'Controller'; // Ejemplo: tareas → TareasController
        $action = $segments[1] ?? 'list';                      // Acción por defecto: list
        $id = $segments[2] ?? null;                            // Parámetro opcional (ej. edit/3)

        // --------------------------------------------------------
        // 5. Localizar el archivo del controlador
        // --------------------------------------------------------
        $controllerPath = __DIR__ . '/../controllers/' . $controllerName . '.php';

        // Si el controlador no existe, mostrar error 404
        if (!file_exists($controllerPath)) {
            http_response_code(404);
            echo "<h2>404 - Controlador no encontrado: $controllerName</h2>";
            exit;
        }

        // --------------------------------------------------------
        // 6. Incluir el controlador y verificar la clase
        // --------------------------------------------------------
        require_once $controllerPath;

        if (!class_exists($controllerName)) {
            http_response_code(500);
            echo "<h2>Error interno: clase $controllerName no encontrada.</h2>";
            exit;
        }

        // Crear instancia del controlador
        $controller = new $controllerName();

        // --------------------------------------------------------
        // 7. Verificar que la acción exista dentro del controlador
        // --------------------------------------------------------
        if (!method_exists($controller, $action)) {
            http_response_code(404);
            echo "<h3>404 - Acción no encontrada: $action()</h3>";
            exit;
        }

        // --------------------------------------------------------
        // 8. Ejecutar la acción solicitada
        // --------------------------------------------------------
        // Se le pasa la conexión a la base de datos y el ID opcional.
        $controller->$action($conn, $id);
    }
}
