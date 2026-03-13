<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (isset($_SESSION['usuario'])) {
    header('Location: /SystemFntsBro/views/panel.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Acceso | Fuentes Bros</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <!-- Fuente corporativa Jost -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Jost:wght@300;400;500;600;700&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="/SystemFntsBro/assets/css/panel-theme.css?v=26">
  <link rel="stylesheet" href="/SystemFntsBro/assets/css/login-theme.css?v=39">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>
  <div class="login-wrap">

    <!-- Panel izquierdo — navy oscuro con líneas animadas -->
    <div class="login-left">

      <!-- Líneas animadas de fondo -->
      <div class="login-geo" aria-hidden="true">
        <div class="geo-line l1"></div>
        <div class="geo-line l2"></div>
        <div class="geo-line l3"></div>
        <div class="geo-line l4"></div>
        <div class="geo-line l5"></div>
        <div class="geo-line l6"></div>
        <div class="geo-glow-tr"></div>
        <div class="geo-glow-bl"></div>
      </div>

      <!-- Logo corporativo — absoluto arriba centrado -->
      <div class="login-brand">
        <img
          src="/SystemFntsBro/assets/img/fuentesbros.jpg"
          alt="Fuentes Bros — Auditores & Consultores"
          class="login-logo-img"
        >
      </div>

      <div class="login-tagline">Sistema de<br>gestión <span>interno</span></div>
      <div class="login-desc">Plataforma centralizada para el seguimiento de tareas, clientes y cumplimientos tributarios.</div>

    </div>

    <!-- Panel derecho — blanco -->
    <div class="login-right">
      <div class="login-form-wrap">

        <div class="login-form-title">Bienvenido</div>
        <div class="login-form-sub">Acceso de usuarios internos</div>

        <?php if (!empty($error)): ?>
          <div class="alerta"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="/SystemFntsBro/app/controllers/LoginController.php">

          <div class="campo">
            <label><i class="fa fa-envelope"></i> Correo electrónico</label>
            <input type="email" name="email" placeholder="usuario@fuentesbros.cl" required>
          </div>

          <div class="campo">
            <label><i class="fa fa-lock"></i> Contraseña</label>
            <div class="password-wrapper">
              <input
                type="password"
                name="password"
                id="password"
                placeholder="••••••••"
                required
              >
              <button
                type="button"
                id="togglePassword"
                class="toggle-password"
                aria-label="Mostrar u ocultar contraseña"
              >
                <i class="fa-solid fa-eye"></i>
              </button>
            </div>
          </div>

          <button type="submit" class="boton-login">
            <i class="fa fa-arrow-right-to-bracket"></i> Ingresar
          </button>
        </form>

        <div class="login-footer">Fuentes Bros &copy; <?php echo date('Y'); ?> &middot; Sistema Interno</div>
      </div>
    </div>

  </div>

  <script>
  document.addEventListener("DOMContentLoaded", function () {
    const btn   = document.getElementById("togglePassword");
    const input = document.getElementById("password");
    btn.addEventListener("click", function () {
      const isPassword = input.type === "password";
      input.type = isPassword ? "text" : "password";
      this.innerHTML = isPassword
        ? '<i class="fa-solid fa-eye-slash"></i>'
        : '<i class="fa-solid fa-eye"></i>';
    });
  });
  </script>
</body>
</html>
