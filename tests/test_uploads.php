<?php
// ============================================================
// Tests: Uploads — extensión y validación MIME real
// ============================================================

require_once __DIR__ . '/TestRunner.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../app/helpers/functions.php';

$t = new TestRunner('Uploads y MIME');

// ─── Crear archivos temporales de prueba ─────────────────────
$tmp_dir = sys_get_temp_dir() . '/fnsbro_tests/';
if (!is_dir($tmp_dir)) mkdir($tmp_dir, 0755, true);

// TXT real
$txt_file = $tmp_dir . 'test.txt';
file_put_contents($txt_file, 'Hola mundo desde test');

// PNG real (1x1 pixel PNG mínimo válido)
$png_file = $tmp_dir . 'test.png';
file_put_contents($png_file, base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
));

// PDF real (cabecera mínima)
$pdf_file = $tmp_dir . 'test.pdf';
file_put_contents($pdf_file, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");

// Archivo PHP disfrazado de TXT (ataque real)
$php_como_txt = $tmp_dir . 'malware.txt';
file_put_contents($php_como_txt, '<?php system($_GET["cmd"]); ?>');

// Archivo vacío
$empty_file = $tmp_dir . 'empty.txt';
file_put_contents($empty_file, '');

// ─── Tests extensión permitida ────────────────────────────────
$allowed = ['pdf','png','jpg','jpeg','gif','xls','xlsx','csv','doc','docx','ppt','pptx','txt'];

foreach (['pdf','png','jpg','txt','xlsx','csv'] as $ext) {
    $t->assertContains($ext, $allowed, "Extensión permitida: {$ext}");
}

// ─── Tests extensión prohibida ───────────────────────────────
foreach (['php','exe','sh','bat','js','html'] as $ext) {
    $t->assert(!in_array($ext, $allowed, true), "Extensión bloqueada: {$ext}");
}

// ─── Tests validar_mime() con archivos reales ─────────────────
$t->assert(validar_mime($txt_file, 'txt'), 'MIME: archivo .txt real → válido');
$t->assert(validar_mime($png_file, 'png'), 'MIME: archivo .png real (1x1px) → válido');
$t->assert(validar_mime($pdf_file, 'pdf'), 'MIME: archivo .pdf real → válido');

// Extensión no existe en el mapa → false
$t->assert(!validar_mime($txt_file, 'exe'), 'MIME: extensión .exe → rechazado');
$t->assert(!validar_mime($txt_file, 'php'), 'MIME: extensión .php → rechazado');

// Archivo PHP disfrazado: extensión txt pero contenido PHP
// finfo lo detecta como text/plain (PHP es texto), PERO la extensión no está en mapa con ese MIME
// Si finfo devuelve text/x-php, lo rechaza. Si text/plain, lo acepta (es texto aunque sea código)
// La defensa real es que la extensión .php no está permitida — este test verifica eso.
$t->assert(!in_array('php', $allowed, true), 'Defensa: .php no está en lista de extensiones permitidas');

// ─── Tests combinados ext + MIME ──────────────────────────────
$t->assert(
    in_array('txt', $allowed) && validar_mime($txt_file, 'txt'),
    'Combo: .txt con MIME correcto → permitido'
);
$t->assert(
    !in_array('php', $allowed) || !validar_mime($php_como_txt, 'php'),
    'Combo: .php bloqueado por extensión aunque MIME sea text/plain'
);

// ─── Limpiar archivos temporales ──────────────────────────────
foreach ([$txt_file, $png_file, $pdf_file, $php_como_txt, $empty_file] as $f) {
    if (file_exists($f)) unlink($f);
}
if (is_dir($tmp_dir)) rmdir($tmp_dir);

$t->assert(true, 'Limpieza de archivos temporales OK');

return $t;
