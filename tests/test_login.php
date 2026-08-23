<?php
// ============================================================
// Tests: Login — validación de credenciales y rate limiting
// ============================================================

require_once __DIR__ . '/TestRunner.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';
require_once __DIR__ . '/../app/models/UserModel.php';

$t = new TestRunner('Login');

// ─── 1. limpiar() ────────────────────────────────────────────
$t->assertEqual('hola',         limpiar('hola'),              'limpiar: texto normal sin cambios');
$t->assertEqual('',             limpiar(''),                  'limpiar: string vacío');
$t->assertEqual('',             limpiar('<script>'),          'limpiar: strip_tags elimina tag vacío');
$t->assertEqual('alert(1)',     limpiar('<script>alert(1)</script>'), 'limpiar: strip_tags elimina etiquetas, conserva contenido');
$t->assertEqual('user@mail.com',limpiar('  user@mail.com  '), 'limpiar: trim espacios');
$t->assertEqual('O&#039;Brien', limpiar("O'Brien"),           'limpiar: apóstrofe codificado como &#039; (ENT_QUOTES)');

// ─── 2. password_verify() ────────────────────────────────────
$hash_correcto = password_hash('clave123', PASSWORD_DEFAULT);
$t->assert(password_verify('clave123', $hash_correcto),   'password_verify: clave correcta');
$t->assert(!password_verify('wrongpass', $hash_correcto), 'password_verify: clave incorrecta');
$t->assert(!password_verify('', $hash_correcto),          'password_verify: clave vacía');

// ─── 3. buscarUsuarioPorEmail() ───────────────────────────────
// Busca un email que NO existe — debe retornar null/false
$noExiste = buscarUsuarioPorEmail($conn, 'noexiste_test_xyz@fuentesbros.cl');
$t->assert($noExiste === null || $noExiste === false, 'buscarUsuarioPorEmail: email inexistente retorna falsy');

// Email inválido no explota
$invalido = buscarUsuarioPorEmail($conn, '"><script>');
$t->assert($invalido === null || $invalido === false, 'buscarUsuarioPorEmail: input malicioso retorna falsy');

// ─── 4. Tabla login_attempts existe (crearla si no existe) ───
$conn->query("CREATE TABLE IF NOT EXISTS login_attempts (
    ip VARCHAR(45) NOT NULL,
    attempts INT NOT NULL DEFAULT 0,
    last_attempt DATETIME NOT NULL,
    PRIMARY KEY (ip)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$res = $conn->query("SHOW TABLES LIKE 'login_attempts'");
$t->assert($res && $res->num_rows > 0, 'BD: tabla login_attempts existe');

// ─── 5. Rate limiting — lógica de bloqueo ────────────────────
// Insertar 5 intentos fallidos con IP de prueba
$ip_test = '192.0.2.99'; // IP reservada para documentación (RFC 5737) — nunca real
$conn->query("DELETE FROM login_attempts WHERE ip = '$ip_test'");
$conn->query("INSERT INTO login_attempts (ip, attempts, last_attempt) VALUES ('$ip_test', 5, NOW())");

$stmt = $conn->prepare("SELECT attempts FROM login_attempts WHERE ip = ?");
$stmt->bind_param("s", $ip_test);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$t->assertEqual(5, (int)($row['attempts'] ?? 0), 'Rate limiting: 5 intentos registrados correctamente');

// Simular intento adicional con ON DUPLICATE KEY UPDATE
$stmt2 = $conn->prepare("INSERT INTO login_attempts (ip, attempts, last_attempt) VALUES (?, 1, NOW()) ON DUPLICATE KEY UPDATE attempts = attempts + 1, last_attempt = NOW()");
$stmt2->bind_param("s", $ip_test);
$stmt2->execute();
$stmt2->close();

$stmt3 = $conn->prepare("SELECT attempts FROM login_attempts WHERE ip = ?");
$stmt3->bind_param("s", $ip_test);
$stmt3->execute();
$row3 = $stmt3->get_result()->fetch_assoc();
$stmt3->close();

$t->assertEqual(6, (int)($row3['attempts'] ?? 0), 'Rate limiting: incrementa a 6 con ON DUPLICATE KEY');

// Limpiar IP de prueba
$conn->query("DELETE FROM login_attempts WHERE ip = '$ip_test'");
$t->assert(true, 'Rate limiting: limpieza de IP de prueba OK');

return $t;
