<?php
// POST /api/solicitud/ en el hosting PHP (Raiola). Equivale a solicitudes/enviar.mjs + correo.mjs
// (Vercel): si cambias validación o plantillas en un lado, cámbialas también en el otro.
// Envía con mail() del propio hosting: confirmación al cliente y aviso interno. No guarda nada.
//
// Al compilar con SOLICITUDES_PHP=1, solicitudes/integration.mjs copia este archivo a
// dist/api/solicitud/ junto con empresa.json y config.php (SOLICITUDES_PARA / SOLICITUDES_DE).

declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex');

function responder(int $status, array $obj): never {
    http_response_code($status);
    echo json_encode($obj, JSON_UNESCAPED_UNICODE);
    exit;
}

$config = is_file(__DIR__ . '/config.php') ? require __DIR__ . '/config.php' : [];
$empresa = json_decode((string) @file_get_contents(__DIR__ . '/empresa.json'), true) ?: [];
$PARA = trim((string) ($config['para'] ?? ''));
$DE = trim((string) ($config['de'] ?? ''));

const ES_EMAIL = '/^[^\s@<>",;\']+@[^\s@<>",;\']+\.[^\s@<>",;\']+$/';
const LARGO = ['nombre' => 120, 'cargo' => 120, 'unidad' => 160, 'email' => 160, 'telefono' => 40, 'interes' => 120, 'curso' => 160, 'convocatoria' => 120, 'agentes' => 6, 'fecha' => 10, 'mensaje' => 3000, 'pagina' => 300];

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') responder(405, ['error' => 'Método no permitido']);

// Solo desde la propia web (el navegador manda Origin en los POST)
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '') !== $host) {
    responder(403, ['error' => 'Origen no permitido']);
}
if (!preg_match(ES_EMAIL, $PARA) || !preg_match(ES_EMAIL, $DE)) responder(503, ['error' => 'El envío no está configurado']);

$datos = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($datos)) responder(400, ['error' => 'Datos no válidos']);

// Trampas para bots: campo oculto relleno o envío en menos de 3 s. Se responde «ok» sin enviar.
if (!empty($datos['web']) || (is_numeric($datos['t'] ?? null) && $datos['t'] < 3000)) responder(200, ['ok' => true]);

// Límite por IP: 5 envíos cada 10 minutos (archivo temporal en el servidor)
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'sin-ip');
$marca = sys_get_temp_dir() . '/rivsan-solicitud-' . md5($ip);
$ahora = time();
$lista = array_values(array_filter(json_decode((string) @file_get_contents($marca), true) ?: [], fn($t) => $ahora - $t < 600));
$lista[] = $ahora;
@file_put_contents($marca, json_encode($lista), LOCK_EX);
if (count($lista) > 5) responder(429, ['error' => 'Demasiadas solicitudes. Inténtalo en unos minutos.']);

// Validación
date_default_timezone_set('Europe/Madrid');
$d = [];
foreach (LARGO as $k => $max) {
    $v = $datos[$k] ?? '';
    $d[$k] = mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max);
}
$d['email'] = mb_strtolower($d['email']);
if ($d['fecha'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['fecha'])) $d['fecha'] = '';
if ($d['agentes'] !== '' && !preg_match('/^\d+$/', $d['agentes'])) $d['agentes'] = '';
$errores = [];
foreach (['nombre', 'cargo', 'unidad'] as $k) if ($d[$k] === '') $errores[] = $k;
if (!preg_match(ES_EMAIL, $d['email'])) $errores[] = 'email';
if (($datos['privacidad'] ?? null) !== true) $errores[] = 'privacidad';
if ($d['fecha'] !== '' && $d['fecha'] <= date('Y-m-d')) $errores[] = 'fecha';
if ($errores) responder(422, ['error' => 'Revisa los campos marcados.', 'campos' => $errores]);

$ref = 'RS-' . gmdate('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$origen = ($https ? 'https' : 'http') . '://' . $host;

// ---------- Plantillas (mismas que solicitudes/correo.mjs) ----------
const C = ['fondo' => '#0b0b0b', 'tarjeta' => '#151515', 'caja' => '#1d1d1d', 'linea' => '#2c2c2c', 'texto' => '#f2f2f0', 'suave' => '#a3a39c', 'amarillo' => '#f7c400', 'negro' => '#231f20'];
const DISPLAY = "'Bebas Neue', Impact, 'Arial Narrow', sans-serif";
const CUERPO = "'Barlow', -apple-system, 'Segoe UI', Helvetica, Arial, sans-serif";
const MONO = "'IBM Plex Mono', 'SF Mono', Menlo, Consolas, monospace";

function esc(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }

function fechaLarga(string $iso): string {
    static $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    [$a, $m, $dd] = array_map('intval', explode('-', $iso));
    return "$dd de {$meses[$m - 1]} de $a";
}

function filas(array $d): array {
    $f = [
        ['Nombre', $d['nombre']],
        ['Cargo', $d['cargo']],
        ['Jefatura / Unidad', $d['unidad']],
        ['Email', $d['email']],
        ['Teléfono', $d['telefono']],
        [$d['curso'] ? 'Curso' : 'Interés', $d['curso'] ?: $d['interes']],
        ['Convocatoria', $d['convocatoria']],
        [$d['curso'] ? 'Plazas' : 'Agentes a formar', $d['agentes']],
        ['Fecha preferente', $d['fecha'] ? fechaLarga($d['fecha']) : ''],
        ['Mensaje', $d['mensaje']],
    ];
    return array_values(array_filter($f, fn($x) => $x[1] !== ''));
}

function marco(string $preheader, string $contenido, string $pie, string $origen): string {
    $C = C; $M = MONO; $D = DISPLAY; $B = CUERPO;
    $logo = esc($origen) . '/email/logo-rivsan.png';
    return <<<HTML
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="dark"><meta name="supported-color-schemes" content="dark">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Barlow:wght@400;600&family=IBM+Plex+Mono:wght@500&display=swap" rel="stylesheet">
<title>RIVSAN</title></head>
<body style="margin:0;padding:0;background:{$C['fondo']};">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{$preheader}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{$C['fondo']};">
<tr><td align="center" style="padding:32px 12px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;">
<tr><td style="background:{$C['tarjeta']};border-top:4px solid {$C['amarillo']};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
<tr><td style="padding:28px 36px 0;">
<img src="{$logo}" width="240" height="51" alt="RIVSAN · Formación táctica inmersiva" style="display:block;border:0;outline:none;width:240px;max-width:100%;height:auto;font:400 28px/1.2 {$D};letter-spacing:2px;color:{$C['texto']};">
</td></tr>
{$contenido}
</table>
</td></tr>
<tr><td style="padding:24px 8px 0;font:400 12px/1.6 {$B};color:#77776f;">{$pie}</td></tr>
</table>
</td></tr></table>
</body></html>
HTML;
}

function eyebrow(string $t): string {
    return '<p style="margin:0 0 14px;font:500 11px/1.4 ' . MONO . ';letter-spacing:2px;color:' . C['amarillo'] . ';text-transform:uppercase;">&#8212;&#8212; ' . $t . '</p>';
}

function tablaResumen(array $d): string {
    $C = C; $filas = '';
    foreach (filas($d) as $i => [$k, $v]) {
        $borde = $i ? "border-top:1px solid {$C['linea']};" : '';
        $filas .= '<tr><td style="padding:12px 18px;' . $borde . '">' . "\n"
            . '<span style="font:500 10px/1.4 ' . MONO . ';letter-spacing:1.5px;color:' . $C['suave'] . ';text-transform:uppercase;">' . esc($k) . "</span><br>\n"
            . '<span style="font:400 15px/1.5 ' . CUERPO . ';color:' . $C['texto'] . ';">' . str_replace("\n", '<br>', esc($v)) . '</span></td></tr>';
    }
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $C['caja'] . ';border:1px solid ' . $C['linea'] . ";\">\n$filas\n</table>";
}

function boton(string $href, string $texto): string {
    return '<table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="background:' . C['amarillo'] . ";\">\n"
        . '<a href="' . esc($href) . '" style="display:inline-block;padding:15px 26px;font:600 13px/1 ' . CUERPO . ';letter-spacing:2px;color:' . C['negro'] . ';text-decoration:none;text-transform:uppercase;">' . $texto . " &rarr;</a>\n</td></tr></table>";
}

function correoCliente(array $d, array $empresa, string $origen, string $ref): array {
    $C = C; $D = DISPLAY; $B = CUERPO; $M = MONO;
    $pasos = [
        ['Revisamos tu solicitud', 'Un responsable de formación de RIVSAN la estudia con los datos de tu unidad.'],
        ['Te llamamos', 'En menos de 48 horas laborables, para concretar objetivos, espacio disponible y fechas.'],
        ['Lo llevamos a tu jefatura', 'Desplegamos el sistema y tus agentes lo prueban. Sin obras y en menos de una hora.'],
    ];
    $sobre = $d['curso']
        ? 'el curso <strong style="color:' . $C['texto'] . ';">' . esc($d['curso']) . '</strong>'
        : '<strong style="color:' . $C['texto'] . ';">' . esc(mb_strtolower($d['interes'] ?: 'nuestras soluciones')) . '</strong>';
    $nombre = explode(' ', $d['nombre'])[0];
    $lista = '';
    foreach ($pasos as $i => [$t, $x]) {
        $n = $i + 1;
        $lista .= "<tr><td width=\"56\" valign=\"top\" style=\"padding:14px 0;border-bottom:1px solid {$C['linea']};font:400 32px/1 {$D};color:{$C['amarillo']};\">0{$n}</td>\n"
            . "<td valign=\"top\" style=\"padding:14px 0;border-bottom:1px solid {$C['linea']};\"><span style=\"font:600 15px/1.4 {$B};color:{$C['texto']};\">{$t}</span><br><span style=\"font:400 14px/1.5 {$B};color:{$C['suave']};\">{$x}</span></td></tr>";
    }
    $email = esc($empresa['email'] ?? '');
    $tel = esc($empresa['phone'] ?? '');
    $telHref = esc(preg_replace('/[^\d+]/', '', (string) ($empresa['phone'] ?? '')));
    $llama = $tel !== '' ? " o llama al <a href=\"tel:{$telHref}\" style=\"color:{$C['amarillo']};text-decoration:none;\">{$tel}</a>" : '';
    $contenido = "
<tr><td style=\"padding:36px 36px 8px;\">
" . eyebrow("Solicitud recibida · {$ref}") . "
<h1 style=\"margin:0;font:400 46px/1 {$D};letter-spacing:1px;color:{$C['texto']};text-transform:uppercase;\">Hemos recibido<br><span style=\"color:{$C['amarillo']};\">tu solicitud</span></h1>
<p style=\"margin:22px 0 0;font:400 16px/1.6 {$B};color:#d6d6d0;\">Hola, " . esc($nombre) . ":</p>
<p style=\"margin:12px 0 0;font:400 16px/1.6 {$B};color:#d6d6d0;\">Gracias por tu interés en {$sobre}. Ya tenemos todos los datos y nos pondremos en contacto contigo en <strong style=\"color:{$C['texto']};\">menos de 48 horas laborables</strong>.</p>
</td></tr>
<tr><td style=\"padding:28px 36px 0;\">
<p style=\"margin:0 0 12px;font:500 11px/1.4 {$M};letter-spacing:2px;color:{$C['suave']};text-transform:uppercase;\">Lo que nos has enviado</p>
" . tablaResumen($d) . "
</td></tr>
<tr><td style=\"padding:32px 36px 0;\">
<p style=\"margin:0 0 6px;font:500 11px/1.4 {$M};letter-spacing:2px;color:{$C['suave']};text-transform:uppercase;\">Qué pasa ahora</p>
<table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\">
{$lista}
</table>
</td></tr>
<tr><td style=\"padding:32px 36px 12px;\">" . boton("{$origen}/simulador/", 'Conoce el simulador') . "</td></tr>
<tr><td style=\"padding:16px 36px 36px;font:400 14px/1.6 {$B};color:{$C['suave']};\">¿Algo urgente? Escríbenos a <a href=\"mailto:{$email}\" style=\"color:{$C['amarillo']};text-decoration:none;\">{$email}</a>{$llama}.</td></tr>";
    $pie = esc($empresa['legalName'] ?? '') . ' · ' . esc($empresa['street'] ?? '') . ' · ' . esc($empresa['postalCode'] ?? '') . ' ' . esc($empresa['city'] ?? '') . "<br>
Recibes este correo porque has enviado una solicitud en nuestra web. Usamos tus datos solo para atenderla.
<a href=\"" . esc($origen) . "/legal/privacidad/\" style=\"color:#9a9a92;\">Política de privacidad</a>";
    $texto = array_merge(
        ["Hola, {$nombre}:", '', "Hemos recibido tu solicitud ({$ref}). Te contactaremos en menos de 48 horas laborables.", ''],
        array_map(fn($f) => "{$f[0]}: {$f[1]}", filas($d)),
        ['', implode(' · ', array_filter([(string) ($empresa['email'] ?? ''), (string) ($empresa['phone'] ?? '')])), (string) ($empresa['legalName'] ?? '')],
    );
    return [
        'asunto' => 'Hemos recibido tu solicitud · RIVSAN',
        'html' => marco(esc('Te contactaremos en menos de 48 horas laborables.'), $contenido, $pie, $origen),
        'texto' => implode("\n", $texto),
    ];
}

function correoInterno(array $d, string $origen, string $ref): array {
    $C = C; $D = DISPLAY; $B = CUERPO; $M = MONO;
    $tema = $d['curso'] ?: ($d['interes'] ?: 'Solicitud');
    $mailto = 'mailto:' . $d['email'] . '?subject=' . rawurlencode("Tu solicitud a RIVSAN ({$ref})");
    $contenido = "
<tr><td style=\"padding:36px 36px 8px;\">
" . eyebrow("Nueva solicitud · {$ref}") . "
<h1 style=\"margin:0;font:400 40px/1 {$D};letter-spacing:1px;color:{$C['texto']};text-transform:uppercase;\">" . esc($tema) . "</h1>
<p style=\"margin:14px 0 0;font:400 16px/1.6 {$B};color:#d6d6d0;\"><strong style=\"color:{$C['texto']};\">" . esc($d['nombre']) . '</strong> · ' . esc($d['cargo']) . '<br>' . esc($d['unidad']) . "</p>
</td></tr>
<tr><td style=\"padding:24px 36px 0;\">" . tablaResumen($d) . "</td></tr>
<tr><td style=\"padding:28px 36px 8px;\">" . boton($mailto, 'Responder') . "</td></tr>
<tr><td style=\"padding:12px 36px 36px;font:500 11px/1.7 {$M};letter-spacing:1px;color:{$C['suave']};\">
ENVIADA DESDE " . esc($d['pagina'] ?: $origen) . '<br>' . esc(date('j/n/Y, H:i:s')) . '</td></tr>';
    return [
        'asunto' => "Nueva solicitud · {$tema} · {$d['unidad']}",
        'html' => marco(esc("{$d['nombre']} · {$d['unidad']}"), $contenido, 'Aviso interno del formulario de la web de RIVSAN.', $origen),
        'texto' => implode("\n", array_merge(["Nueva solicitud {$ref}", ''], array_map(fn($f) => "{$f[0]}: {$f[1]}", filas($d)), ['', 'Página: ' . ($d['pagina'] ?: $origen)])),
    ];
}

// ---------- Envío ----------
function cabeceraTexto(string $s): string { return mb_encode_mimeheader($s, 'UTF-8', 'B', "\r\n"); }

function enviar(string $de, string $para, string $responderA, array $correo): bool {
    $limite = 'rivsan-' . bin2hex(random_bytes(8));
    $cabeceras = implode("\r\n", [
        'From: ' . cabeceraTexto('RIVSAN') . " <{$de}>",
        "Reply-To: {$responderA}",
        'MIME-Version: 1.0',
        "Content-Type: multipart/alternative; boundary=\"{$limite}\"",
    ]);
    $cuerpo = "--{$limite}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($correo['texto']))
        . "--{$limite}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($correo['html']))
        . "--{$limite}--\r\n";
    // -f: remitente del sobre = buzón del dominio (SPF/DKIM del hosting)
    return mail($para, cabeceraTexto($correo['asunto']), $cuerpo, $cabeceras, '-f' . $de);
}

$okInterno = enviar($DE, $PARA, $d['email'], correoInterno($d, $origen, $ref));
$okCliente = enviar($DE, $d['email'], $PARA, correoCliente($d, $empresa, $origen, $ref));
if (!$okInterno) {
    error_log("RIVSAN solicitud {$ref}: mail() falló (interno" . ($okCliente ? '' : ' y cliente') . ')');
    responder(502, ['error' => 'No se ha podido enviar']);
}
responder(200, ['ok' => true, 'ref' => $ref]);
