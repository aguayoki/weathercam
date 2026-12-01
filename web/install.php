<?php
/**
 * INSTALADOR WEB - WEATHERCAM v1.0.0
 */
if (file_exists(__DIR__ . '/database.sqlite')) {
    header("HTTP/1.1 403 Forbidden");
    die("⛔ Instalación bloqueada. El sistema ya está instalado. Elimina install.php por seguridad.");
}

require_once __DIR__ . '/auth.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

$database_file = __DIR__ . '/database.sqlite';
$install_locked = false;
$timezones = DateTimeZone::listIdentifiers();
$message = "";
$status = "";
$has_ffmpeg = check_ffmpeg();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (empty($_POST['admin_pass']) || strlen($_POST['admin_pass']) < 6) {
            throw new Exception("La contraseña debe tener al menos 6 caracteres.");
        }
        if (empty($_POST['esp32_token']) || strlen($_POST['esp32_token']) < 8) {
            throw new Exception("El token ESP32 debe tener al menos 8 caracteres.");
        }

        $db = new PDO("sqlite:" . $database_file);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $db->exec("CREATE TABLE IF NOT EXISTS config (key TEXT PRIMARY KEY, value TEXT)");
        $db->exec("CREATE TABLE IF NOT EXISTS visitas (id INTEGER PRIMARY KEY AUTOINCREMENT, fecha DATETIME DEFAULT CURRENT_TIMESTAMP, ip_hash TEXT, os TEXT, browser TEXT, referrer TEXT, pageviews INTEGER DEFAULT 1)");

        $config = [
            'nombre_web'               => trim($_POST['nombre_web'] ?? '') ?: 'WeatherCam',
            'url_web'                  => trim($_POST['url_web'] ?? ''),
            'admin_pass'               => password_hash($_POST['admin_pass'], PASSWORD_BCRYPT),
            'timezone'                 => $_POST['timezone'] ?: 'America/Santiago',
            'visit_offset'             => (int)($_POST['visit_offset'] ?? 0),
            'esp32_token'              => trim($_POST['esp32_token']),
            'capture_interval'         => max(1, (int)($_POST['capture_interval'] ?? 15)),
            'offline_minutes'          => 60,
            'daylight_start'           => 9,
            'daylight_end'             => 17,
            'enable_image_history'     => '1',
            'retention_days'           => 3,
            'archive_retention_months' => 6,
            'storage_quota_mb'         => 2048,
            'timelapse_fps'            => 10,
            'has_ffmpeg'               => $has_ffmpeg ? '1' : '0',
            'enable_trigger'           => isset($_POST['enable_trigger']) ? '1' : '0',
            'enable_cropping'          => '1',
            'crop_align'               => 'top',
            'enable_overlay'           => '1',
            'text_size'                => '24',
            'text_mx'                  => '20',
            'text_my'                  => '40',
            'enable_aprs'              => isset($_POST['enable_aprs']) ? '1' : '0',
            'enable_aprs_base91'       => '0',
            'openmeteo_enable'         => isset($_POST['openmeteo_enable']) ? '1' : '0',
            'wx_source_priority'       => 'wx',
            'aprs_call'                => trim($_POST['aprs_call'] ?? ''),
            'aprs_pass'                => trim($_POST['aprs_pass'] ?? ''),
            'aprs_wx'                  => trim($_POST['aprs_wx'] ?? ''),
            'aprs_key'                 => trim($_POST['aprs_key'] ?? ''),
            'aprs_obj'                 => trim($_POST['aprs_obj'] ?? '') ?: 'WEB-CAM',
            'cam_lat'                  => trim($_POST['cam_lat'] ?? '') ?: '-33.446',
            'cam_lng'                  => trim($_POST['cam_lng'] ?? '') ?: '-70.660',
            'cam_azimuth'              => (int)($_POST['cam_azimuth'] ?? 0),
            'location_name'            => trim($_POST['location_name'] ?? ''),
            'hitos_json'               => '[]'
        ];

        $stmt = $db->prepare("INSERT OR REPLACE INTO config (key, value) VALUES (?, ?)");
        foreach ($config as $k => $v) { $stmt->execute([$k, $v]); }

        if (!is_dir(__DIR__ . '/imagenes')) mkdir(__DIR__ . '/imagenes', 0755, true);
        if (!is_dir(__DIR__ . '/timelapse')) mkdir(__DIR__ . '/timelapse', 0755, true);

        $status = "success";
        $message = "¡Instalación completada con éxito! Por seguridad, elimina <code>install.php</code> del servidor.";
        $install_locked = true;
    } catch (Exception $e) {
        $status = "danger";
        $message = "Error: " . $e->getMessage();
    }
}

$check_php = version_compare(PHP_VERSION, '8.0.0', '>=');
$check_sqlite = extension_loaded('pdo_sqlite');
$check_gd = extension_loaded('gd');
$check_curl = extension_loaded('curl');
$check_zip = extension_loaded('zip');
$check_writable = is_writable(__DIR__);
$can_install = ($check_php && $check_sqlite && $check_gd && $check_curl && $check_zip && $check_writable);
$suggested_token = bin2hex(random_bytes(8));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instalador | WeatherCam v1.0.0</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #121212; color: #e0e0e0; }
        .setup-card { max-width: 820px; margin: 40px auto; background: #1e1e1e; border: 1px solid #333; box-shadow: 0 10px 30px rgba(0,0,0,0.4); }
        .section-title { border-bottom: 1px solid #0d6efd; padding-bottom: 6px; margin-bottom: 16px; font-weight: bold; }
        .form-control, .form-select { background: #2b2b2b; color: #fff; border-color: #444; }
        .form-control:focus, .form-select:focus { background: #333; color: #fff; border-color: #0d6efd; }
    </style>
</head>
<body>
<div class="container">
    <div class="card setup-card">
        <div class="card-header bg-primary text-white p-4 d-flex justify-content-between align-items-center">
            <h3 class="mb-0">Instalación WeatherCam v1.0.0</h3>
            <span class="badge <?php echo $has_ffmpeg ? 'bg-success' : 'bg-warning text-dark'; ?>">
                <?php echo $has_ffmpeg ? 'FFmpeg: Disponible (MP4)' : 'FFmpeg: No detectado (Modo ZIP)'; ?>
            </span>
        </div>
        <div class="card-body p-4">
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $status; ?>"><?php echo $message; ?></div>
                <?php if ($status === 'success'): ?><div class="text-center"><a href="login.php" class="btn btn-success btn-lg">Ir al Panel de Administración</a></div><?php endif; ?>
            <?php endif; ?>

            <?php if (!$can_install): ?>
                <div class="alert alert-danger">
                    <strong>Faltan requisitos en el servidor:</strong>
                    <ul class="mb-0 mt-2">
                        <li>PHP 8.0+: <?php echo $check_php ? 'OK' : 'FALTA (' . PHP_VERSION . ')'; ?></li>
                        <li>PDO SQLite: <?php echo $check_sqlite ? 'OK' : 'FALTA'; ?></li>
                        <li>GD (Imágenes): <?php echo $check_gd ? 'OK' : 'FALTA'; ?></li>
                        <li>cURL: <?php echo $check_curl ? 'OK' : 'FALTA'; ?></li>
                        <li>ZipArchive: <?php echo $check_zip ? 'OK' : 'FALTA'; ?></li>
                        <li>Permisos de escritura en directorio: <?php echo $check_writable ? 'OK' : 'FALTA'; ?></li>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if (!$install_locked && $can_install): ?>
                <form method="POST">
                    <h5 class="section-title text-info">1. Sitio Web y Seguridad</h5>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6"><label class="form-label">Nombre del Sitio</label><input type="text" name="nombre_web" class="form-control" value="Mi WeatherCam" required></div>
                        <div class="col-md-6"><label class="form-label">Contraseña Admin</label><input type="password" name="admin_pass" class="form-control" placeholder="Mínimo 6 caracteres" required></div>
                        <div class="col-md-6"><label class="form-label">Zona Horaria</label><select name="timezone" class="form-select"><?php foreach($timezones as $tz) echo "<option value='$tz'".($tz==='America/Santiago'?' selected':'').">$tz</option>"; ?></select></div>
                        <div class="col-md-6"><label class="form-label">Token ESP32 (copiar en la cámara)</label><input type="text" name="esp32_token" class="form-control" value="<?php echo $suggested_token; ?>" required></div>
                        <div class="col-md-6"><label class="form-label">Intervalo de captura (min)</label><input type="number" name="capture_interval" class="form-control" value="15" min="1" max="60"></div>
                        <div class="col-md-6 pt-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="enable_trigger" checked><label class="form-check-label">Habilitar Disparador Remoto</label></div></div>
                    </div>

                    <h5 class="section-title text-info">2. Clima e Integraciones (Opcional)</h5>
                    <div class="mb-4 p-3 rounded border border-secondary bg-dark">
                        <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="openmeteo_enable" checked><label class="form-check-label">Activar clima vía OpenMeteo (gratis, sin API Key)</label></div>
                        <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="enable_aprs" id="aprsSwitch"><label class="form-check-label fw-bold">Habilitar APRS-IS / aprs.fi (Radioaficionados)</label></div>
                        <div id="aprsFields" class="row g-3" style="opacity:0.5;">
                            <div class="col-md-4"><label class="form-label small">Indicativo</label><input type="text" name="aprs_call" class="form-control" placeholder="XX0XXX"></div>
                            <div class="col-md-4"><label class="form-label small">APRS Passcode</label><input type="text" name="aprs_pass" class="form-control" placeholder="12345"></div>
                            <div class="col-md-4"><label class="form-label small">Estación WX</label><input type="text" name="aprs_wx" class="form-control" placeholder="XX0XXX-13"></div>
                            <div class="col-md-8"><label class="form-label small">APRS.fi API Key</label><input type="text" name="aprs_key" class="form-control"></div>
                            <div class="col-md-4"><label class="form-label small">Nombre Objeto</label><input type="text" name="aprs_obj" class="form-control" value="WEB-CAM"></div>
                        </div>
                    </div>

                    <h5 class="section-title text-info">3. Ubicación de la Cámara</h5>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4"><label class="form-label">Latitud</label><input type="text" name="cam_lat" class="form-control" value="-33.446"></div>
                        <div class="col-md-4"><label class="form-label">Longitud</label><input type="text" name="cam_lng" class="form-control" value="-70.660"></div>
                        <div class="col-md-4"><label class="form-label">Rumbo / Azimuth (0-360°)</label><input type="number" name="cam_azimuth" class="form-control" value="0"></div>
                        <div class="col-md-12"><label class="form-label">Nombre de ubicación (opcional)</label><input type="text" name="location_name" class="form-control" placeholder="Ej: Santiago, Chile"></div>
                    </div>

                    <div class="d-grid gap-2"><button type="submit" class="btn btn-primary btn-lg">Finalizar e Instalar</button></div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>document.getElementById('aprsSwitch')?.addEventListener('change', function() { document.getElementById('aprsFields').style.opacity = this.checked ? '1' : '0.5'; });</script>
</body>
</html>
