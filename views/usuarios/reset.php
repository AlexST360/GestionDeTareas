<?php
if (session_status() === PHP_SESSION_NONE) session_start();

// Solo el administrador puede acceder
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'admin') {
  header('Location: /SystemFntsBro/views/login.php');
  exit;
}

include __DIR__ . '/../layouts/header.php';
?>
<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title"><i class="fa fa-key"></i> Restablecer contraseña</h1>
      <p class="page-subtitle">Establece una nueva contraseña para el usuario</p>
    </div>
    <div class="page-actions">
      <a href="/SystemFntsBro/app/controllers/UsuariosController.php?action=list" class="btn btn-secondary">
        <i class="fa fa-arrow-left"></i> Volver
      </a>
    </div>
  </div>

<section class="reset-form">
  <div class="form-card">
    <p class="info">
      Estás restableciendo la contraseña del usuario:
      <strong><?= htmlspecialchars($usuario['nombre']) ?></strong><br>
      <span class="email"><?= htmlspecialchars($usuario['email']) ?></span>
    </p>

    <form method="POST" action="/SystemFntsBro/app/controllers/UsuariosController.php?action=reset_save">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="id" value="<?= (int)$usuario['id'] ?>">

      <div class="form-group">
        <label>Nueva contraseña</label>

        <div class="password-wrapper" style="position:relative;">
          <input
            type="password"
            name="password"
            id="password"
            required
            autocomplete="new-password"
            placeholder="Mínimo 10 caracteres, con mayúscula, número y símbolo."
            style="padding-right:44px;"
          >
          <button
            type="button"
            id="togglePassword"
            class="toggle-password"
            aria-label="Mostrar u ocultar contraseña"
            title="Mostrar/Ocultar"
            style="position:absolute; right:8px; top:50%; transform:translateY(-50%); border:0; background:transparent; cursor:pointer; color:rgba(255,255,255,.55); font-size:16px;"
          >
            <i class="fa-solid fa-eye"></i>
          </button>
        </div>

        <div id="passRules">
          <div data-rule="len"><i class="fa fa-circle-xmark rule-icon"></i> Mínimo 10 caracteres</div>
          <div data-rule="upper"><i class="fa fa-circle-xmark rule-icon"></i> Al menos una letra mayúscula</div>
          <div data-rule="digit"><i class="fa fa-circle-xmark rule-icon"></i> Al menos un número</div>
          <div data-rule="special"><i class="fa fa-circle-xmark rule-icon"></i> Al menos un carácter especial</div>
        </div>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary" id="submitBtn" disabled>
          <i class="fa fa-save"></i> Guardar nueva contraseña
        </button>
      </div>
    </form>
  </div>
</section>

</div><!-- /page-wrap -->


<script>
document.addEventListener("DOMContentLoaded", function () {
  const btn      = document.getElementById("togglePassword");
  const input    = document.getElementById("password");
  const rulesBox = document.getElementById("passRules");
  const submit   = document.getElementById("submitBtn");

  if (btn && input) {
    btn.addEventListener("click", function () {
      const isPassword = input.type === "password";
      input.type = isPassword ? "text" : "password";
      this.innerHTML = isPassword
        ? '<i class="fa-solid fa-eye-slash"></i>'
        : '<i class="fa-solid fa-eye"></i>';
    });
  }

  const rules = {
    len:     p => p.length >= 10,
    upper:   p => /[A-Z]/.test(p),
    digit:   p => /\d/.test(p),
    special: p => /[^a-zA-Z0-9]/.test(p),
  };

  function evaluate(p) {
    let allOk = true;
    Object.entries(rules).forEach(([key, fn]) => {
      const el = rulesBox.querySelector('[data-rule="' + key + '"]');
      if (!el) return;
      const ok = fn(p);
      el.classList.toggle('ok', ok);
      if (!ok) allOk = false;
    });
    if (submit) submit.disabled = !allOk;
  }

  if (input && rulesBox) {
    input.addEventListener('input', () => evaluate(input.value));
    evaluate(input.value || '');
  }
});
</script>

<?php include __DIR__ . '/../layouts/footer.php'; ?>
