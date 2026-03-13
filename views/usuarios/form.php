<?php
if (session_status() === PHP_SESSION_NONE) session_start();

// Solo el administrador puede acceder (robusto)
$rolSesion = $_SESSION['rol'] ?? ($_SESSION['usuario']['rol'] ?? null);
if ($rolSesion !== 'admin') {
  header('Location: /SystemFntsBro/views/login.php');
  exit;
}

// Flash (viene del controller)
$error   = $error   ?? '';
$success = $success ?? '';
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

include __DIR__ . '/../layouts/header.php';

$editing = !empty($usuario['id']);
$action  = $editing ? 'update' : 'store';
?>
<div class="page-wrap">

  <div class="page-header">
    <div>
      <h1 class="page-title">
        <i class="fa <?= $editing ? 'fa-user-pen' : 'fa-user-plus' ?>"></i>
        <?= $editing ? 'Editar usuario' : 'Nuevo usuario' ?>
      </h1>
      <p class="page-subtitle"><?= $editing ? 'Modifica los datos del usuario' : 'Registra un nuevo usuario en el sistema' ?></p>
    </div>
    <div class="page-actions">
      <a href="/SystemFntsBro/app/controllers/UsuariosController.php?action=list" class="btn btn-secondary">
        <i class="fa fa-arrow-left"></i> Volver
      </a>
    </div>
  </div>

  <?php if (!empty($error)): ?>
    <div class="page-alert error">
      <i class="fa fa-triangle-exclamation"></i> <?= h($error) ?>
    </div>
  <?php endif; ?>

  <?php if (!empty($success)): ?>
    <div class="page-alert success">
      <i class="fa fa-circle-check"></i> <?= h($success) ?>
    </div>
  <?php endif; ?>

<section class="usuarios-form">
  <div class="form-card">
    <form method="POST" action="/SystemFntsBro/app/controllers/UsuariosController.php?action=<?= $action ?>">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= (int)$usuario['id'] ?>">
      <?php endif; ?>

      <div class="form-grid">
        <div class="form-group">
          <label>Nombre completo</label>
          <input type="text" name="nombre" required
                 value="<?= h($usuario['nombre'] ?? '') ?>"
                 placeholder="Ej: Juan Pérez">
        </div>

        <div class="form-group">
          <label>Correo electrónico</label>
          <input type="email" name="email" required
                 value="<?= h($usuario['email'] ?? '') ?>"
                 placeholder="usuario@empresa.cl">
        </div>

        <div class="form-group">
          <label>Rol</label>
          <select name="rol" required>
            <option value="usuario" <?= (($usuario['rol'] ?? '') === 'usuario') ? 'selected' : '' ?>>Usuario</option>
            <option value="lider"   <?= (($usuario['rol'] ?? '') === 'lider')   ? 'selected' : '' ?>>Líder</option>
            <option value="admin"   <?= (($usuario['rol'] ?? '') === 'admin')   ? 'selected' : '' ?>>Administrador</option>
          </select>
        </div>

        <?php if (!$editing): ?>
        <div class="form-group">
          <label>Contraseña (temporal o definitiva)</label>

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
        <?php endif; ?>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary">
          <i class="fa fa-save"></i> <?= $editing ? 'Guardar cambios' : 'Crear usuario' ?>
        </button>
      </div>
    </form>
  </div>
</section>

</div><!-- /page-wrap -->

<?php if (!$editing): ?>
<script>
document.addEventListener("DOMContentLoaded", function () {
  const btn = document.getElementById("togglePassword");
  const input = document.getElementById("password");
  const rulesBox = document.getElementById("passRules");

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

  if (input && rulesBox) {
    function evaluate(p) {
      Object.entries(rules).forEach(([key, fn]) => {
        const el = rulesBox.querySelector('[data-rule="' + key + '"]');
        if (el) el.classList.toggle('ok', fn(p));
      });
    }
    input.addEventListener('input', () => evaluate(input.value));
    evaluate(input.value || '');
  }
});
</script>
<?php endif; ?>

<?php include __DIR__ . '/../layouts/footer.php'; ?>

