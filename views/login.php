<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (isset($_SESSION['usuario_data'])) {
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
  <link rel="stylesheet" href="/SystemFntsBro/assets/css/login-theme.css?v=42">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>
  <div class="login-wrap">

    <!-- Panel izquierdo — navy oscuro con líneas animadas -->
    <div class="login-left">

      <canvas id="netCanvas" aria-hidden="true"></canvas>

      <!-- Logo corporativo — absoluto arriba centrado -->
      <div class="login-brand">
        <img
          src="/SystemFntsBro/assets/img/fuentesbros.jpg"
          alt="Fuentes Bros — Auditores & Consultores"
          class="login-logo-img"
        >
      </div>

      <div class="login-tagline">Gestión interna<br><span>Fuentes Bros</span></div>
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
  /* ── Toggle contraseña ── */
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

  /* ── Red derecha ── */
  (function(){
    const cv = document.getElementById('netCanvas');
    if (!cv) return;
    const cx = cv.getContext('2d');
    let W, H, nodes = [];

    const COUNT    = 38;
    const LINK     = 130;
    const SPEED    = 0.20;
    const X_START  = 0.58;   /* la red empieza aquí (fracción del ancho) */

    function rand(a,b){ return Math.random()*(b-a)+a; }

    function mk(){
      const big = Math.random() < 0.18;
      return {
        x:  rand(W * X_START, W * 0.97),
        y:  rand(H * 0.08,    H * 0.92),
        vx: rand(-SPEED, SPEED) || 0.1,
        vy: rand(-SPEED, SPEED) || 0.1,
        r:  big ? rand(3.5, 6) : rand(1.2, 2.8),
        big,
        bp: rand(0, Math.PI*2),
        bs: rand(0.005, 0.014),
      };
    }

    function resize(){
      const p = cv.parentElement;
      W = cv.width  = p.offsetWidth;
      H = cv.height = p.offsetHeight;
      nodes = Array.from({length: COUNT}, mk);
    }

    function draw(){
      cx.clearRect(0, 0, W, H);

      /* mover — rebotan dentro de la zona derecha */
      for(const n of nodes){
        n.x += n.vx; n.y += n.vy; n.bp += n.bs;
        if(n.x < W * X_START || n.x > W) n.vx *= -1;
        if(n.y < 0 || n.y > H)           n.vy *= -1;
      }

      /* líneas */
      for(let i=0; i<nodes.length; i++){
        for(let j=i+1; j<nodes.length; j++){
          const a=nodes[i], b=nodes[j];
          const dx=a.x-b.x, dy=a.y-b.y;
          const d=Math.sqrt(dx*dx+dy*dy);
          if(d>=LINK) continue;
          const t = 1 - d/LINK;
          cx.strokeStyle = `rgba(70,200,255,${t*t*0.85})`;
          cx.lineWidth   = t * 1.8 + 0.2;
          cx.beginPath(); cx.moveTo(a.x,a.y); cx.lineTo(b.x,b.y); cx.stroke();
        }
      }

      /* nodos */
      for(const n of nodes){
        const b = 0.40 + 0.60*((Math.sin(n.bp)+1)/2);
        cx.shadowColor = n.big ? 'rgba(46,196,182,1)' : 'rgba(90,205,255,0.90)';
        cx.shadowBlur  = n.big ? n.r*7 : n.r*5;
        cx.fillStyle   = `rgba(230,252,255,${b})`;
        cx.beginPath();
        cx.arc(n.x, n.y, n.r*0.52, 0, Math.PI*2);
        cx.fill();
      }
      cx.shadowBlur = 0;

      /* degradado izquierdo — la red se desvanece hacia el centro */
      const fade = cx.createLinearGradient(W*X_START, 0, W*(X_START+0.14), 0);
      fade.addColorStop(0, 'rgba(35,62,126,1)');
      fade.addColorStop(1, 'rgba(35,62,126,0)');
      cx.fillStyle = fade;
      cx.fillRect(0, 0, W*(X_START+0.18), H);

      requestAnimationFrame(draw);
    }

    resize();
    window.addEventListener('resize', resize);
    requestAnimationFrame(draw);
  })();
  </script>
</body>
</html>
