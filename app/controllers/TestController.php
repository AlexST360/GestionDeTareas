<?php
require_once __DIR__ . '/../core/Controller.php';

class TestController extends Controller {
    public function ping()
    {
        // NO cambia tus layouts ni vistas actuales, solo muestra un bloque de prueba
        $this->view('login'); // por ejemplo, reutiliza /views/login.php
    }
}

// ejecución manual si lo visitas con ?action=ping
if (php_sapi_name() !== 'cli') {
    $ctrl = new TestController();
    $ctrl->ping();
}
