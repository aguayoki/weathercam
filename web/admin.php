<?php
// admin.php - Panel de Administración WeatherCam v1.0.0
require_once 'auth.php';
check_auth();
$db = get_db();

function parseImageTime($path) {
    if (preg_match('/_(\d{2})(\d{2})(\d{2})\./', basename($path), $m)) return $m[1] . ':' . $m[2];
    return file_exists($path) ? date("H:i", filemtime($path)) : '--:--';
}

function formatBytes($bytes, $precision = 1) {
    if (!is_numeric($bytes)) return $bytes;
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $bytes = max((float)$bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

function drawMonthCalendarAdmin($year, $month, $days_with_videos) {
    $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
    $first_day = date('N', strtotime("$year-$month-01"));
    $total_days = date('t', strtotime("$year-$month-01"));

    $html = '<div class="col-md-4 col-lg-3 mb-4"><div class="card p-3 h-100 shadow-sm border-secondary">';
    $html .= '<div class="d-flex justify-content-between align-items-center mb-3"><h6 class="m-0 fw-bold text-light">'.$meses[$month].'</h6>';
    $html .= '<form method="POST" class="m-0" onsubmit="return confirm(\'¿Eliminar TODOS los archivos de '.$meses[$month].' '.$year.'?\')"><input type="hidden" name="action" value="clear_month"><input type="hidden" name="ym" value="'.$year.$month.'"><button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1" title="Vaciar mes"><i class="fas fa-trash-alt" style="font-size:0.7rem;"></i></button></form></div>';
    $html .= '<div class="calendar-grid"><div class="cal-header">L</div><div class="cal-header">M</div><div class="cal-header">X</div><div class="cal-header">J</div><div class="cal-header">V</div><div class="cal-header">S</div><div class="cal-header">D</div>';

    for ($i = 1; $i < $first_day; $i++) $html .= '<div class="cal-day empty"></div>';
    for ($d = 1; $d <= $total_days; $d++) {
        $day_str = sprintf("%02d", $d);
        if (isset($days_with_videos[$day_str])) {
            $path = $days_with_videos[$day_str];
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if ($ext === 'mp4') {
                $html .= '<div class="cal-day has-video" onclick="openViewer(\''.$path.'\',\'video\',\'Timelapse: '.$day_str.'/'.$month.'/'.$year.'\')" title="Ver/Gestionar Timelapse">'.$d.'</div>';
            } else {
                $html .= '<div class="cal-day has-video" onclick="openViewer(\''.$path.'\',\'zip\',\'Archivo ZIP: '.$day_str.'/'.$month.'/'.$year.'\')" title="Descargar/Eliminar ZIP">'.$d.'</div>';
            }
        } else {
            $html .= '<div class="cal-day no-video">'.$d.'</div>';
        }
    }
    $html .= '</div></div></div>';
    return $html;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'update_config':
            $config_keys = [
                'timezone', 'visit_offset', 'esp32_token', 'capture_interval',
                'offline_minutes', 'daylight_start', 'daylight_end', 'retention_days',
                'archive_retention_months', 'storage_quota_mb', 'timelapse_fps',
                'aprs_call', 'aprs_pass', 'aprs_wx', 'aprs_key', 'aprs_obj',
                'cam_lat', 'cam_lng', 'cam_azimuth', 'crop_align',
                'text_size', 'text_mx', 'text_my', 'logo_url', 'nombre_web', 'url_web',
                'location_name', 'wx_source_priority', 'hitos_json'
            ];

            $processed_cfg = [];
            if (isset($_POST['cfg'])) {
                foreach ($_POST['cfg'] as $key => $val) {
                    if (in_array($key, $config_keys)) $processed_cfg[$key] = $val;
                }
            }

            // Gestión de carga de logotipo (PNG, JPG, WebP, SVG - máx 512 KB)
            if (!empty($_FILES['logo_file']['name']) && $_FILES['logo_file']['error'] === UPLOAD_ERR_OK) {
                $max_size = 512 * 1024;
                $ext = strtolower(pathinfo($_FILES['logo_file']['name'], PATHINFO_EXTENSION));
                $allowed_ext = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
                if ($_FILES['logo_file']['size'] <= $max_size && in_array($ext, $allowed_ext, true)) {
                    $img_dir = __DIR__ . '/assets/img';
                    if (!is_dir($img_dir)) @mkdir($img_dir, 0755, true);
                    foreach (glob($img_dir . '/logo-custom.*') ?: [] as $old) @unlink($old);
                    $dest_rel = 'assets/img/logo-custom.' . $ext;
                    if (move_uploaded_file($_FILES['logo_file']['tmp_name'], __DIR__ . '/' . $dest_rel)) {
                        $processed_cfg['logo_url'] = $dest_rel;
                    }
                }
            }

            $processed_cfg['enable_trigger']       = isset($_POST['enable_trigger']) ? '1' : '0';
            $processed_cfg['enable_image_history'] = isset($_POST['enable_image_history']) ? '1' : '0';
            $processed_cfg['enable_aprs']          = isset($_POST['enable_aprs']) ? '1' : '0';
            $processed_cfg['enable_aprs_base91']   = isset($_POST['enable_aprs_base91']) ? '1' : '0';
            $processed_cfg['enable_cropping']      = isset($_POST['enable_cropping']) ? '1' : '0';
            $processed_cfg['enable_overlay']       = isset($_POST['enable_overlay']) ? '1' : '0';
            $processed_cfg['openmeteo_enable']     = isset($_POST['openmeteo_enable']) ? '1' : '0';

            $stmt = $db->prepare("INSERT OR REPLACE INTO config (key, value) VALUES (?, ?)");
            foreach ($processed_cfg as $k => $v) $stmt->execute([$k, $v]);
            header("Location: admin.php?tab=config&saved=1"); exit;

        case 'reset_logo':
            foreach (glob(__DIR__ . '/assets/img/logo-custom.*') ?: [] as $old) @unlink($old);
            $db->prepare("INSERT OR REPLACE INTO config (key, value) VALUES ('logo_url', '')")->execute();
            header("Location: admin.php?tab=config&saved=1"); exit;

        case 'recheck_ffmpeg':
            $ff = check_ffmpeg() ? '1' : '0';
            $db->prepare("INSERT OR REPLACE INTO config (key, value) VALUES ('has_ffmpeg', ?)")->execute([$ff]);
            header("Location: admin.php?tab=config&saved=1"); exit;

        case 'delete_video':
            $file = "timelapse/" . basename($_POST['filename']);
            if (file_exists($file)) @unlink($file);
            header("Location: admin.php?tab=videos"); exit;

        case 'clear_month':
            $ym = preg_replace('/[^0-9]/', '', $_POST['ym'] ?? '');
            if (strlen($ym) === 6) {
                foreach (array_merge(glob("timelapse/resumen_{$ym}*.mp4") ?: [], glob("timelapse/resumen_{$ym}*.zip") ?: []) as $f) @unlink($f);
            }
            header("Location: admin.php?tab=videos"); exit;

        case 'delete_image':
            $file = "imagenes/" . basename($_POST['filename']);
            if (file_exists($file)) @unlink($file);
            header("Location: admin.php?tab=images"); exit;

        case 'bulk_delete_images':
            $day = preg_replace('/[^0-9]/', '', $_POST['day'] ?? '');
            foreach ($_POST['filenames'] ?? [] as $fn) {
                $file = "imagenes/" . basename($fn);
                if (file_exists($file)) @unlink($file);
            }
            header("Location: admin.php?tab=images" . ($day ? "&day=$day" : "")); exit;

        case 'clear_day':
            $day = preg_replace('/[^0-9]/', '', $_POST['day'] ?? '');
            if (strlen($day) === 8) {
                foreach (glob("imagenes/{$day}_*.jpg") ?: [] as $f) @unlink($f);
            }
            header("Location: admin.php?tab=images"); exit;

        case 'run_cleanup':
            $cfg_tmp = $db->query("SELECT key, value FROM config")->fetchAll(PDO::FETCH_KEY_PAIR);
            $arch_m = max(0, (int)($cfg_tmp['archive_retention_months'] ?? 6));
            $q_mb   = max(0, (int)($cfg_tmp['storage_quota_mb'] ?? 2048));
            if ($arch_m > 0) {
                $cut = date("Ymd", strtotime("-{$arch_m} months"));
                foreach (array_merge(glob("timelapse/*.mp4") ?: [], glob("timelapse/*.zip") ?: []) as $v) {
                    if (preg_match('/resumen_(\d{8})/', basename($v), $m) && $m[1] < $cut) @unlink($v);
                }
            }
            if ($q_mb > 0) {
                $qb = $q_mb * 1024 * 1024;
                $tb = (int)($qb * 0.90);
                $ub = get_dir_size(__DIR__ . '/imagenes') + get_dir_size(__DIR__ . '/timelapse');
                if ($ub > $qb) {
                    $arch = array_merge(glob("timelapse/*.mp4") ?: [], glob("timelapse/*.zip") ?: []);
                    sort($arch);
                    foreach ($arch as $a) {
                        if ($ub <= $tb) break;
                        $sz = @filesize($a) ?: 0;
                        if (@unlink($a)) $ub -= $sz;
                    }
                }
            }
            header("Location: admin.php?tab=videos&cleaned=1"); exit;

        case 'trigger':
            file_put_contents('shoot.cmd', 'FIRE');
            header("Location: admin.php?triggered=1"); exit;
    }
}

$cfg = $db->query("SELECT key, value FROM config")->fetchAll(PDO::FETCH_KEY_PAIR);
date_default_timezone_set($cfg['timezone'] ?? 'America/Santiago');
$nombre_admin     = !empty($cfg['nombre_web']) ? $cfg['nombre_web'] : 'WeatherCam';
$active_logo      = (!empty($cfg['logo_url']) && (filter_var($cfg['logo_url'], FILTER_VALIDATE_URL) || file_exists(__DIR__ . '/' . ltrim($cfg['logo_url'], '/'))))
    ? $cfg['logo_url']
    : 'assets/img/logo-default.svg';
$capture_interval = max(1, (int)($cfg['capture_interval'] ?? 15));
$has_ffmpeg       = (@$cfg['has_ffmpeg'] ?? '1') === '1';
$archive_label    = $has_ffmpeg ? 'Timelapses' : 'Archivo';
$quota_mb         = max(0, (int)($cfg['storage_quota_mb'] ?? 2048));

// Cálculo de espacio en disco
$used_img_bytes = get_dir_size(__DIR__ . '/imagenes');
$used_vid_bytes = get_dir_size(__DIR__ . '/timelapse');
$used_total_bytes = $used_img_bytes + $used_vid_bytes;
$disk_total_bytes = @disk_total_space(__DIR__) ?: (50 * 1024 * 1024 * 1024);
$disk_free_bytes  = @disk_free_space(__DIR__) ?: 0;
$quota_bytes = $quota_mb * 1024 * 1024;
$quota_pct = ($quota_bytes > 0) ? min(100, round(($used_total_bytes / $quota_bytes) * 100, 1)) : 0;
$quota_bar_class = $quota_pct > 90 ? 'bg-danger' : ($quota_pct > 75 ? 'bg-warning' : 'bg-success');

$stats_dias = array_reverse($db->query("SELECT date(fecha) as dia, count(*) as total FROM visitas GROUP BY dia ORDER BY dia DESC LIMIT 7")->fetchAll(PDO::FETCH_ASSOC));
$stats_ref = $db->query("SELECT referrer, count(*) as total FROM visitas GROUP BY referrer ORDER BY total DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
$stats_os = $db->query("SELECT os, count(*) as total FROM visitas GROUP BY os ORDER BY total DESC")->fetchAll(PDO::FETCH_ASSOC);
$stats_browser = $db->query("SELECT browser, count(*) as total FROM visitas GROUP BY browser ORDER BY total DESC")->fetchAll(PDO::FETCH_ASSOC);
$total_general = (int)($cfg['visit_offset'] ?? 0) + (int)$db->query("SELECT count(*) FROM visitas")->fetchColumn();

$tele = file_exists('status.json') ? json_decode(file_get_contents('status.json'), true) : [];

$imagenes = glob("imagenes/*.jpg") ?: []; rsort($imagenes);
$ultimas_4 = array_slice($imagenes, 1, 4);
$hoy_str = date("Ymd");
$imagenes_por_dia = [];
foreach ($imagenes as $img) {
    $d = preg_match('/^(\d{8})_/', basename($img), $m) ? $m[1] : date("Ymd", filemtime($img));
    $imagenes_por_dia[$d][] = $img;
}
krsort($imagenes_por_dia);
$dias_disponibles = array_keys($imagenes_por_dia);
$dia_sel = (isset($_GET['day']) && isset($imagenes_por_dia[$_GET['day']])) ? $_GET['day'] : ($dias_disponibles[0] ?? $hoy_str);
$fotos_dia_sel = $imagenes_por_dia[$dia_sel] ?? [];
$fotos_hoy = $imagenes_por_dia[$hoy_str] ?? [];

$videos = array_merge((array)glob("timelapse/*.mp4"), (array)glob("timelapse/*.zip"));
$videos_fechas = [];
foreach ($videos as $v) {
    if (preg_match('/resumen_(\d{4})(\d{2})(\d{2})/', basename($v), $m)) $videos_fechas[$m[1]][$m[2]][$m[3]] = $v;
}
krsort($videos_fechas);

$total_timelapses = count($videos);
$chart_capturas_scatter = [];
$tiempos_hoy = [];
foreach ($fotos_hoy as $img) {
    if (preg_match('/_(\d{2})(\d{2})(\d{2})\./', basename($img), $m)) { $hora = (int)$m[1]; $minuto = (int)$m[2]; }
    else { $hora = (int)date("H", filemtime($img)); $minuto = (int)date("i", filemtime($img)); }
    $chart_capturas_scatter[] = ['x' => $hora, 'y' => $minuto];
    if (preg_match('/(\d{8})_(\d{6})\./', basename($img), $m)) {
        $dt = DateTime::createFromFormat('Ymd_His', $m[1] . '_' . $m[2]);
        if ($dt) $tiempos_hoy[] = $dt->getTimestamp();
    } else $tiempos_hoy[] = filemtime($img);
}
sort($tiempos_hoy);
$promedio_cadencia = '--';
if (count($tiempos_hoy) > 1) {
    $diffs = [];
    for ($i = 1; $i < count($tiempos_hoy); $i++) { $diff = $tiempos_hoy[$i] - $tiempos_hoy[$i-1]; if ($diff < 7200) $diffs[] = $diff; }
    if (count($diffs) > 0) { $avg = array_sum($diffs) / count($diffs); $promedio_cadencia = floor($avg / 60) . 'm ' . round($avg % 60) . 's'; }
} elseif (count($tiempos_hoy) == 1) $promedio_cadencia = '1 foto';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin | <?php echo htmlspecialchars($nombre_admin); ?></title>
    <link rel="icon" href="assets/img/logo-default.svg" type="image/svg+xml">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        :root { --bg: #121212; --card: #1e1e1e; --accent: #0d6efd; }
        body { background: var(--bg); color: #e0e0e0; font-family: 'Segoe UI', sans-serif; font-size: 0.9rem; }
        .navbar { background: var(--card); border-bottom: 1px solid #333; padding: 0.5rem 1rem; }
        .card { background: var(--card); border: 1px solid #333; color: #e0e0e0; margin-bottom: 1rem; }
        .card-header { font-weight: 600; padding: 0.75rem 1rem; background-color: rgba(0,0,0,0.2); border-bottom: 1px solid #333; }
        .nav-tabs .nav-link { color: #888; border: none; padding: 0.5rem 1rem; }
        .nav-tabs .nav-link.active { background: transparent; color: var(--accent); border-bottom: 2px solid var(--accent); }
        .form-label { color: #ced4da; font-size: 0.8rem; margin-bottom: 0.2rem; font-weight: 500; }
        .form-control-sm, .form-select-sm { background-color: #2b2b2b; color: #fff; border: 1px solid #444; }
        .form-control-sm:focus, .form-select-sm:focus { background-color: #333; color: #fff; border-color: var(--accent); box-shadow: none; }
        .form-control-sm:disabled, .form-select-sm:disabled { background-color: #1a1a1a; opacity: 0.6; }
        .custom-switch-container { display: flex; align-items: center; gap: 8px; }
        .custom-switch-container .form-check-input { width: 2.5em; height: 1.25em; margin: 0; cursor: pointer; }
        .custom-switch-container .form-check-label { cursor: pointer; font-size: 0.8rem; margin: 0; color: #ced4da; }
        .thumb-grid img { width: 100%; aspect-ratio: 16/9; object-fit: cover; background: #000; border-radius: 4px; cursor: pointer; border: 1px solid #444; transition: 0.2s; }
        .thumb-grid img:hover { border-color: var(--accent); filter: brightness(1.1); }
        .tele-val { font-family: monospace; color: #00d2ff; font-weight: bold; }
        #mapaConfig { z-index: 1; border-radius: 4px; border: 1px solid #444; min-height: 280px; width: 100%; flex: 1 1 auto; }
        .chart-container { position: relative; height: 180px; width: 100%; }
        .calendar-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 5px; text-align: center; }
        .cal-header { font-size: 0.75rem; font-weight: bold; color: #777; padding-bottom: 5px; }
        .cal-day { aspect-ratio: 1; display: flex; align-items: center; justify-content: center; border-radius: 4px; font-size: 0.85rem; background: #2a2a2a; color: #555; }
        .cal-day.empty { background: transparent; }
        .cal-day.has-video { background: rgba(13,110,253,0.15); color: #6ea8fe; font-weight: bold; cursor: pointer; border: 1px solid rgba(13,110,253,0.3); }
        .cal-day.has-video:hover { background: var(--accent); color: #fff; }
        #visualHitosContainer { cursor: crosshair; user-select: none; background: #000; min-height: 250px; border: 1px solid #444; }
        .admin-hito-pin { position: absolute; transform: translate(-50%, -100%); background: rgba(0,0,0,0.85); border: 2px solid #ffc107; color: #ffc107; padding: 3px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold; white-space: nowrap; cursor: grab; z-index: 10; }
        .admin-hito-pin.dragging { cursor: grabbing; background: #ffc107; color: #000; z-index: 20; }
        .img-select-cb { position: absolute; top: 6px; left: 10px; z-index: 5; transform: scale(1.2); cursor: pointer; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark mb-3">
    <div class="container-fluid px-2">
        <span class="navbar-brand d-flex align-items-center">
            <img src="<?php echo htmlspecialchars($active_logo); ?>" height="26" class="me-2" style="border-radius:5px;">
            <?php echo htmlspecialchars($nombre_admin); ?>: Admin
        </span>
        <div class="ms-auto">
            <a href="index.php" target="_blank" class="btn btn-outline-light btn-sm me-2"><i class="fas fa-external-link-alt"></i> Ver Web</a>
            <a href="logout.php" class="btn btn-danger btn-sm">Salir</a>
        </div>
    </div>
</nav>

<div class="container-fluid px-3" style="max-width: 1600px;">
    <ul class="nav nav-tabs mb-3" id="adminTabs">
        <li class="nav-item"><a class="nav-link <?php echo (!isset($_GET['tab']) || $_GET['tab'] == 'overview')?'active':''; ?>" href="#overview" data-bs-toggle="tab"><i class="fas fa-eye"></i> Monitor</a></li>
        <li class="nav-item"><a class="nav-link <?php echo @$_GET['tab']=='images'?'active':''; ?>" href="#images" data-bs-toggle="tab"><i class="fas fa-images"></i> Imágenes</a></li>
        <li class="nav-item"><a class="nav-link <?php echo @$_GET['tab']=='videos'?'active':''; ?>" href="#videos" data-bs-toggle="tab"><i class="fas fa-video"></i> <?php echo $archive_label; ?></a></li>
        <li class="nav-item"><a class="nav-link <?php echo @$_GET['tab']=='stats'?'active':''; ?>" href="#stats" data-bs-toggle="tab"><i class="fas fa-chart-line"></i> Estadísticas</a></li>
        <li class="nav-item"><a class="nav-link <?php echo @$_GET['tab']=='config'?'active':''; ?>" href="#config" data-bs-toggle="tab"><i class="fas fa-cog"></i> Configuración</a></li>
    </ul>

    <div class="tab-content">
        <!-- MONITOR -->
        <div class="tab-pane fade <?php echo (!isset($_GET['tab']) || $_GET['tab'] == 'overview')?'show active':''; ?>" id="overview">
            <div class="row">
                <div class="col-lg-8 mb-3">
                    <div class="card p-2 shadow-sm mb-3">
                        <img src="latest.jpg?t=<?php echo time(); ?>" class="img-fluid rounded" alt="Live View" style="cursor:zoom-in;" onclick="openViewer('latest.jpg?t=<?php echo time(); ?>', 'image', 'Vista en Vivo')">
                    </div>
                    <h6 class="text-uppercase small fw-bold mb-2"><i class="fas fa-history me-2"></i> Últimas 4 Capturas</h6>
                    <div class="row thumb-grid gx-2 mb-4">
                        <?php foreach($ultimas_4 as $img): ?>
                            <div class="col-3 position-relative">
                                <img src="<?php echo $img; ?>" onclick="openViewer('<?php echo $img; ?>', 'image', 'Captura <?php echo parseImageTime($img); ?>')">
                                <span class="position-absolute bottom-0 end-0 bg-dark bg-opacity-75 text-white px-1 rounded-start" style="font-size:0.65rem;margin-right:4px;margin-bottom:4px;"><?php echo parseImageTime($img); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="col-lg-4">
                    <?php if(!empty($tele['resolved_temp']) && $tele['resolved_temp'] !== '--'): ?>
                    <div class="p-2 mb-3 bg-dark rounded border border-secondary text-center">
                        <span class="small d-block mb-1">Diagnóstico Meteorológico</span>
                        <span class="fs-4 fw-bold text-light"><?php echo htmlspecialchars($tele['resolved_temp']); ?> <span class="text-info ms-2 fs-5"><?php echo htmlspecialchars($tele['resolved_hum'] ?? '--'); ?></span></span>
                        <div class="small mt-1 text-warning" style="font-size:0.75rem;"><?php echo htmlspecialchars($tele['resolved_source'] ?? ''); ?></div>
                    </div>
                    <?php endif; ?>

                    <?php if(@$cfg['enable_trigger'] == '1'): ?>
                    <div class="card p-2 mb-3">
                        <form method="POST" class="m-0"><input type="hidden" name="action" value="trigger"><button type="submit" class="btn btn-outline-primary w-100 fw-bold"><i class="fas fa-camera me-2"></i> FORZAR CAPTURA</button></form>
                    </div>
                    <?php endif; ?>

                    <?php if(!empty($tele['rssi']) || !empty($tele['heap']) || !empty($tele['uptime']) || !empty($tele['sd_free'])): ?>
                    <div class="card mb-3">
                        <div class="card-header"><i class="fas fa-microchip me-2"></i> Telemetría ESP32</div>
                        <div class="card-body py-2">
                            <?php if(!empty($tele['rssi'])): ?><div class="d-flex justify-content-between mb-1"><span>WiFi RSSI:</span> <span class="tele-val"><?php echo htmlspecialchars($tele['rssi']); ?> dBm</span></div><?php endif; ?>
                            <?php if(!empty($tele['heap'])): ?><div class="d-flex justify-content-between mb-1"><span>RAM Libre:</span> <span class="tele-val"><?php echo formatBytes($tele['heap']); ?></span></div><?php endif; ?>
                            <?php if(!empty($tele['uptime'])):
                                $up_val = (float)$tele['uptime']; $up_d = floor($up_val / 24); $up_h_rem = fmod($up_val, 24); $up_h = floor($up_h_rem); $up_m = round(($up_h_rem - $up_h) * 60);
                                $up_str = ($up_d > 0 ? $up_d . 'd ' : '') . $up_h . 'h ' . $up_m . 'm';
                            ?>
                            <div class="d-flex justify-content-between mb-1"><span>Uptime:</span> <span class="tele-val"><?php echo $up_str; ?></span></div>
                            <?php endif; ?>
                            <?php if(!empty($tele['sd_free']) && $tele['sd_free'] !== "ERR"):
                                $sd_val = $tele['sd_free'];
                                $sd_str = is_numeric($sd_val) ? ($sd_val >= 1024 ? round($sd_val/1024, 1).' GB' : $sd_val.' MB') : htmlspecialchars($sd_val);
                            ?>
                            <div class="d-flex justify-content-between mb-1"><span>Espacio SD:</span> <span class="tele-val text-warning"><?php echo $sd_str; ?></span></div>
                            <?php endif; ?>
                            <?php if(!empty($tele['aprs_tx'])): ?><div class="d-flex justify-content-between mb-1"><span>APRS-IS TX:</span> <span class="tele-val text-info"><?php echo htmlspecialchars($tele['aprs_tx']); ?></span></div><?php endif; ?>
                            <?php if(!empty($tele['ver'])): ?><div class="border-top border-secondary pt-2 mt-2 small"><strong>Firmware:</strong> <?php echo htmlspecialchars($tele['ver']); ?></div><?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="card mb-3">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-server me-2"></i> Almacenamiento en Servidor</span>
                            <span class="badge <?php echo $has_ffmpeg ? 'bg-success' : 'bg-warning text-dark'; ?>"><?php echo $has_ffmpeg ? 'FFmpeg OK' : 'Modo ZIP'; ?></span>
                        </div>
                        <div class="card-body py-2">
                            <div class="d-flex justify-content-between small mb-1">
                                <span>Usado: <strong><?php echo formatBytes($used_total_bytes); ?></strong></span>
                                <span>Cuota: <strong><?php echo $quota_mb > 0 ? formatBytes($quota_bytes) : 'Ilimitada'; ?></strong></span>
                            </div>
                            <?php if($quota_mb > 0): ?>
                                <div class="progress mb-2" style="height: 8px; background:#2b2b2b;">
                                    <div class="progress-bar <?php echo $quota_bar_class; ?>" style="width: <?php echo $quota_pct; ?>%;"></div>
                                </div>
                                <div class="d-flex justify-content-between small text-muted">
                                    <span><?php echo $quota_pct; ?>% de cuota</span>
                                    <span>Libre disco: <?php echo formatBytes($disk_free_bytes); ?></span>
                                </div>
                            <?php else: ?>
                                <div class="small text-muted">Libre en disco: <?php echo formatBytes($disk_free_bytes); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- IMÁGENES HISTÓRICAS Y ELIMINACIÓN MASIVA -->
        <div class="tab-pane fade <?php echo @$_GET['tab']=='images'?'show active':''; ?>" id="images">
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                <h5 class="m-0 text-light"><i class="fas fa-images me-2 text-primary"></i> Imágenes del <?php echo date("d/m/Y", strtotime($dia_sel)); ?> (<?php echo count($fotos_dia_sel); ?>)</h5>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <?php if(!empty($dias_disponibles)): ?>
                        <select class="form-select form-select-sm w-auto bg-dark text-white border-secondary" onchange="location.href='admin.php?tab=images&day='+this.value">
                            <?php foreach($dias_disponibles as $d): ?>
                                <option value="<?php echo $d; ?>" <?php echo ($d === $dia_sel) ? 'selected' : ''; ?>><?php echo date("d/m/Y", strtotime($d)) . " (" . count($imagenes_por_dia[$d]) . ")"; ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <button type="button" class="btn btn-sm btn-outline-light" onclick="toggleSelectAllImages()">Seleccionar todo</button>
                    <button type="button" class="btn btn-sm btn-danger" onclick="submitBulkDelete()"><i class="fas fa-trash me-1"></i> Eliminar seleccionadas</button>
                    <form method="POST" class="m-0" onsubmit="return confirm('¿Vaciar TODAS las fotos del <?php echo date('d/m/Y', strtotime($dia_sel)); ?>?')">
                        <input type="hidden" name="action" value="clear_day">
                        <input type="hidden" name="day" value="<?php echo $dia_sel; ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Vaciar día</button>
                    </form>
                </div>
            </div>
            <div class="card p-3">
                <form id="bulkDeleteForm" method="POST">
                    <input type="hidden" name="action" value="bulk_delete_images">
                    <input type="hidden" name="day" value="<?php echo $dia_sel; ?>">
                    <div class="row g-2 thumb-grid">
                        <?php if(empty($fotos_dia_sel)): ?>
                            <div class="col-12 small py-3 text-center">No hay capturas registradas para este día.</div>
                        <?php else: foreach($fotos_dia_sel as $img): ?>
                            <div class="col-md-2 col-sm-3 col-4 position-relative">
                                <input type="checkbox" class="form-check-input img-select-cb" name="filenames[]" value="<?php echo htmlspecialchars(basename($img)); ?>">
                                <img src="<?php echo $img; ?>" loading="lazy" onclick="openViewer('<?php echo $img; ?>','image','Captura <?php echo parseImageTime($img); ?>')">
                                <span class="position-absolute bottom-0 end-0 bg-dark bg-opacity-75 text-white px-1 rounded-start" style="font-size:0.65rem;margin-right:4px;margin-bottom:4px;"><?php echo parseImageTime($img); ?></span>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <!-- TIMELAPSES / ARCHIVO -->
        <div class="tab-pane fade <?php echo @$_GET['tab']=='videos'?'show active':''; ?>" id="videos">
            <?php if(isset($_GET['cleaned'])): ?><div class="alert alert-info py-2">Limpieza de archivo ejecutada correctamente.</div><?php endif; ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                <h5 class="m-0 text-light"><i class="fas fa-calendar-alt me-2 text-primary"></i> Gestión de <?php echo $archive_label; ?></h5>
                <div class="d-flex gap-2">
                    <form method="POST" class="m-0" onsubmit="return confirm('¿Ejecutar purga de archivos antiguos según retención y cuota?')">
                        <input type="hidden" name="action" value="run_cleanup">
                        <button type="submit" class="btn btn-sm btn-outline-warning"><i class="fas fa-broom me-1"></i> Ejecutar limpieza ahora</button>
                    </form>
                    <?php if(!empty($videos_fechas)): ?>
                        <select id="yearSelect" class="form-select form-select-sm w-auto bg-dark text-white border-secondary" onchange="showYear(this.value)">
                            <?php foreach(array_keys($videos_fechas) as $y): ?><option value="<?php echo $y; ?>"><?php echo $y; ?></option><?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
            </div>
            <?php
            if (empty($videos_fechas)) {
                echo '<div class="col-12 text-center py-5">Aún no hay archivos generados.</div>';
            } else {
                $is_first_year = true;
                foreach ($videos_fechas as $year => $months) {
                    ksort($months);
                    echo '<div class="year-container row g-4" id="year-'.$year.'" style="display: '.($is_first_year ? 'flex' : 'none').';">';
                    foreach ($months as $month => $days) echo drawMonthCalendarAdmin($year, $month, $days);
                    echo '</div>';
                    $is_first_year = false;
                }
            }
            ?>
        </div>

        <!-- ESTADÍSTICAS -->
        <div class="tab-pane fade <?php echo @$_GET['tab']=='stats'?'show active':''; ?>" id="stats">
            <div class="row">
                <div class="col-md-4 mb-3"><div class="card p-3 text-center h-100"><h6 class="small fw-bold">Visitas Totales</h6><h2 class="display-6 fw-bold text-primary mb-0"><?php echo number_format($total_general); ?></h2></div></div>
                <div class="col-md-4 mb-3"><div class="card p-3 text-center h-100"><h6 class="small fw-bold">Archivos Guardados</h6><h2 class="display-6 fw-bold text-info mb-0"><?php echo number_format($total_timelapses); ?></h2></div></div>
                <div class="col-md-4 mb-3"><div class="card p-3 text-center h-100"><h6 class="small fw-bold">Cadencia Promedio Hoy</h6><h2 class="display-6 fw-bold text-success mb-0"><?php echo $promedio_cadencia; ?></h2></div></div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3"><div class="card p-3 h-100"><h6>Tráfico (7 días)</h6><div class="chart-container"><canvas id="chartVisitas"></canvas></div></div></div>
                <div class="col-md-6 mb-3"><div class="card p-3 h-100"><h6>Capturas por Hora (Hoy)</h6><div class="chart-container"><canvas id="chartCapturas"></canvas></div></div></div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3"><div class="card p-3 h-100"><h6>Top Orígenes</h6><div class="list-group list-group-flush mt-2"><?php foreach($stats_ref as $r): ?><div class="list-group-item px-0 py-1 bg-transparent text-white border-secondary d-flex justify-content-between"><?php echo htmlspecialchars($r['referrer']); ?><span class="badge bg-primary rounded-pill"><?php echo $r['total']; ?></span></div><?php endforeach; ?></div></div></div>
                <div class="col-md-4 mb-3"><div class="card p-3 h-100"><h6>Sistemas Operativos</h6><div class="chart-container"><canvas id="chartOS"></canvas></div></div></div>
                <div class="col-md-4 mb-3"><div class="card p-3 h-100"><h6>Navegadores</h6><div class="chart-container"><canvas id="chartBrowser"></canvas></div></div></div>
            </div>
        </div>

        <!-- CONFIGURACIÓN -->
        <div class="tab-pane fade <?php echo @$_GET['tab']=='config'?'show active':''; ?>" id="config">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="update_config">
                <?php if (isset($_GET['saved'])): ?><div id="saveAlert" class="alert alert-success py-2 fade show"><i class="fas fa-check-circle me-2"></i>Guardado correctamente.</div><?php endif; ?>

                <div class="row gx-3 align-items-stretch">
                    <!-- COLUMNA IZQUIERDA -->
                    <div class="col-lg-6 d-flex flex-column">
                        <div class="card mb-3">
                            <div class="card-header"><i class="fas fa-globe me-2"></i> Website y Operación</div>
                            <div class="card-body row g-3">
                                <div class="col-md-6"><label class="form-label">Nombre del sitio web</label><input type="text" name="cfg[nombre_web]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($cfg['nombre_web'] ?? ''); ?>" required></div>
                                <div class="col-md-6"><label class="form-label">URL oficial (para APRS)</label><input type="url" name="cfg[url_web]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($cfg['url_web'] ?? ''); ?>"></div>

                                <!-- GESTIÓN DE LOGOTIPO (ARCHIVO O URL + PREVIEW) -->
                                <div class="col-md-12">
                                    <label class="form-label">Logotipo del sitio (Subir archivo o ingresar URL)</label>
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <img src="<?php echo htmlspecialchars($active_logo); ?>?t=<?php echo time(); ?>" alt="Logo actual" style="height:36px; width:36px; object-fit:contain; background:#111; border:1px solid #444; border-radius:6px; padding:2px;">
                                        <input type="file" name="logo_file" accept=".png,.jpg,.jpeg,.webp,.svg" class="form-control form-control-sm">
                                        <?php if(!empty($cfg['logo_url'])): ?>
                                            <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" onclick="if(confirm('¿Restaurar logotipo por defecto?')) document.getElementById('resetLogoForm').submit();" title="Restaurar logotipo SVG por defecto"><i class="fas fa-undo"></i></button>
                                        <?php endif; ?>
                                    </div>
                                    <input type="text" name="cfg[logo_url]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($cfg['logo_url'] ?? ''); ?>" placeholder="O ingresa una URL externa (vacío = logotipo SVG por defecto)">
                                </div>

                                <div class="col-md-6"><label class="form-label">Zona horaria</label><select name="cfg[timezone]" class="form-select form-select-sm"><?php foreach(DateTimeZone::listIdentifiers() as $tz) echo "<option value='$tz'".((@$cfg['timezone']==$tz)?' selected':'').">$tz</option>"; ?></select></div>
                                <div class="col-md-6"><label class="form-label">Offset visitas</label><input type="number" name="cfg[visit_offset]" class="form-control form-control-sm" value="<?php echo (int)($cfg['visit_offset'] ?? 0); ?>"></div>
                                <div class="col-md-12"><label class="form-label">Token ESP32</label><input type="text" name="cfg[esp32_token]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($cfg['esp32_token'] ?? ''); ?>" required></div>
                                <div class="col-md-4"><label class="form-label">Intervalo (min)</label><input type="number" name="cfg[capture_interval]" min="1" max="60" class="form-control form-control-sm" value="<?php echo $capture_interval; ?>"></div>
                                <div class="col-md-4"><label class="form-label">Alerta Offline (min)</label><input type="number" name="cfg[offline_minutes]" min="15" class="form-control form-control-sm" value="<?php echo (int)($cfg['offline_minutes'] ?? 60); ?>"></div>
                                <div class="col-md-4"><label class="form-label">Timelapse FPS</label><input type="number" name="cfg[timelapse_fps]" min="1" max="30" class="form-control form-control-sm" value="<?php echo (int)($cfg['timelapse_fps'] ?? 10); ?>"></div>
                                <div class="col-md-6"><label class="form-label">Inicio ventana diurna (h)</label><input type="number" name="cfg[daylight_start]" min="0" max="23" class="form-control form-control-sm" value="<?php echo (int)($cfg['daylight_start'] ?? 9); ?>"></div>
                                <div class="col-md-6"><label class="form-label">Fin ventana diurna (h)</label><input type="number" name="cfg[daylight_end]" min="0" max="23" class="form-control form-control-sm" value="<?php echo (int)($cfg['daylight_end'] ?? 17); ?>"></div>
                                <div class="col-md-12 pt-2 border-top border-secondary d-flex justify-content-between align-items-center">
                                    <span>Disparador remoto</span>
                                    <div class="custom-switch-container"><label class="form-check-label" for="trigSwitch">Activar</label><input class="form-check-input" type="checkbox" name="enable_trigger" id="trigSwitch" <?php echo (@$cfg['enable_trigger'] == '1') ? 'checked' : ''; ?>></div>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-3">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-server me-2"></i> Almacenamiento, Retención y FFmpeg</span>
                                <span class="badge <?php echo $has_ffmpeg ? 'bg-success' : 'bg-warning text-dark'; ?>"><?php echo $has_ffmpeg ? 'FFmpeg: MP4' : 'Sin FFmpeg: ZIP'; ?></span>
                            </div>
                            <div class="card-body row g-3">
                                <div class="col-md-12 d-flex justify-content-between align-items-center">
                                    <span>Mantener histórico de imágenes más allá del día actual</span>
                                    <div class="custom-switch-container"><label class="form-check-label" for="histSwitch">Activar</label><input class="form-check-input" type="checkbox" name="enable_image_history" id="histSwitch" <?php echo (@$cfg['enable_image_history'] ?? '1') == '1' ? 'checked' : ''; ?>></div>
                                </div>
                                <div class="col-md-6"><label class="form-label">Retención fotos sueltas (días)</label><input type="number" name="cfg[retention_days]" min="1" class="form-control form-control-sm" value="<?php echo (int)($cfg['retention_days'] ?? 3); ?>"></div>
                                <div class="col-md-6"><label class="form-label">Retención archivo (meses, 0=ilimitado)</label><input type="number" name="cfg[archive_retention_months]" min="0" class="form-control form-control-sm" value="<?php echo (int)($cfg['archive_retention_months'] ?? 6); ?>"></div>

                                <div class="col-md-5">
                                    <label class="form-label">Cuota de espacio (0 = sin límite)</label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" id="quotaVal" class="form-control form-control-sm" step="0.1" min="0" value="<?php echo $quota_mb >= 1024 ? round($quota_mb/1024, 2) : $quota_mb; ?>">
                                        <select id="quotaUnit" class="form-select form-select-sm" style="max-width:88px; min-width:78px;">
                                            <option value="MB" <?php echo $quota_mb < 1024 ? 'selected' : ''; ?>>MB</option>
                                            <option value="GB" <?php echo $quota_mb >= 1024 ? 'selected' : ''; ?>>GB</option>
                                        </select>
                                    </div>
                                    <input type="hidden" name="cfg[storage_quota_mb]" id="quotaMbHidden" value="<?php echo $quota_mb; ?>">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">% del disco servidor</label>
                                    <div class="input-group input-group-sm">
                                        <input type="number" id="quotaPctInput" class="form-control form-control-sm" step="0.1" min="0" max="100" value="<?php echo round(($quota_bytes / $disk_total_bytes) * 100, 1); ?>">
                                        <span class="input-group-text bg-dark text-light border-secondary">%</span>
                                    </div>
                                </div>
                                <div class="col-md-3 d-flex align-items-end">
                                    <button type="button" class="btn btn-sm btn-outline-info w-100" onclick="document.getElementById('recheckFfmpegForm').submit();" title="Re-verificar FFmpeg">🔄 FFmpeg</button>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-3">
                            <div class="card-header"><i class="fas fa-image me-2"></i> Procesamiento de Imagen y Texto</div>
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span>1. Recorte 16:9</span>
                                    <div class="custom-switch-container"><label class="form-check-label" for="cropSwitch">Activar</label><input class="form-check-input" type="checkbox" name="enable_cropping" id="cropSwitch" <?php echo (@$cfg['enable_cropping'] == '1') ? 'checked' : ''; ?>></div>
                                </div>
                                <select name="cfg[crop_align]" id="cfg_crop_align" class="form-select form-select-sm mb-3">
                                    <option value="top" <?php echo (@$cfg['crop_align'] == 'top') ? 'selected' : ''; ?>>Mantener cielo (cortar abajo)</option>
                                    <option value="center" <?php echo (@$cfg['crop_align'] == 'center') ? 'selected' : ''; ?>>Centro</option>
                                    <option value="bottom" <?php echo (@$cfg['crop_align'] == 'bottom') ? 'selected' : ''; ?>>Mantener suelo (cortar arriba)</option>
                                </select>
                                <hr class="border-secondary">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span>2. Texto en imagen</span>
                                    <div class="custom-switch-container"><label class="form-check-label" for="overlaySwitch">Activar</label><input class="form-check-input" type="checkbox" name="enable_overlay" id="overlaySwitch" <?php echo (!isset($cfg['enable_overlay']) || $cfg['enable_overlay'] == '1') ? 'checked' : ''; ?>></div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-4"><label class="form-label">Fuente (px)</label><input type="number" name="cfg[text_size]" id="cfg_text_size" class="form-control form-control-sm overlay-field" value="<?php echo $cfg['text_size'] ?? '24'; ?>"></div>
                                    <div class="col-md-4"><label class="form-label">Margen X (px)</label><input type="number" name="cfg[text_mx]" id="cfg_text_mx" class="form-control form-control-sm overlay-field" value="<?php echo $cfg['text_mx'] ?? '20'; ?>"></div>
                                    <div class="col-md-4"><label class="form-label">Margen Y (px)</label><input type="number" name="cfg[text_my]" id="cfg_text_my" class="form-control form-control-sm overlay-field" value="<?php echo $cfg['text_my'] ?? '40'; ?>"></div>
                                    <div class="col-md-12 mt-2"><div id="textPreviewCanvas" style="background:#000; border:1px solid #444; border-radius:4px; height: 80px; position:relative; overflow:hidden;"><div id="previewText" style="position:absolute; color:yellow; font-family: roboto, sans-serif; text-shadow: 2px 2px 0 #000; white-space: nowrap;">TEXTO PREVIEW</div></div></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- COLUMNA DERECHA (EQUILIBRADA EN ALTURA CON MAPA FLEXIBLE) -->
                    <div class="col-lg-6 d-flex flex-column">
                        <div class="card mb-3">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-satellite-dish me-2"></i> Integraciones (APRS / OpenMeteo)</span>
                                <div class="custom-switch-container"><label class="form-check-label" for="aprsSwitch">Activar Base APRS</label><input class="form-check-input" type="checkbox" name="enable_aprs" id="aprsSwitch" <?php echo (@$cfg['enable_aprs'] == '1') ? 'checked' : ''; ?>></div>
                            </div>
                            <div class="card-body row g-3">
                                <div class="col-md-4"><label class="form-label">APRS-IS Login (Indicativo)</label><input type="text" name="cfg[aprs_call]" class="form-control form-control-sm aprs-field" value="<?php echo htmlspecialchars($cfg['aprs_call'] ?? ''); ?>" placeholder="XX0XXX"></div>
                                <div class="col-md-4"><label class="form-label">APRS-IS Passcode</label><input type="text" name="cfg[aprs_pass]" class="form-control form-control-sm aprs-field" value="<?php echo htmlspecialchars($cfg['aprs_pass'] ?? ''); ?>" placeholder="12345"></div>
                                <div class="col-md-4"><label class="form-label">Nombre objeto APRS</label><input type="text" name="cfg[aprs_obj]" class="form-control form-control-sm aprs-field" value="<?php echo htmlspecialchars($cfg['aprs_obj'] ?? ''); ?>" placeholder="WEB-CAM"></div>
                                <div class="col-md-6"><label class="form-label">APRS.fi API Key</label><input type="text" name="cfg[aprs_key]" class="form-control form-control-sm aprs-field" value="<?php echo htmlspecialchars($cfg['aprs_key'] ?? ''); ?>"></div>
                                <div class="col-md-6"><label class="form-label">Estación fuente APRS</label><input type="text" name="cfg[aprs_wx]" class="form-control form-control-sm aprs-field" value="<?php echo htmlspecialchars($cfg['aprs_wx'] ?? ''); ?>" placeholder="XX0XXX-13"></div>

                                <div class="col-md-12 mt-3 pt-3 border-top border-secondary">
                                    <h6 class="small fw-bold text-info mb-3">Datos Meteorológicos</h6>
                                    <div class="row g-3">
                                        <div class="col-md-12">
                                            <label class="form-label">Prioridad de resolución de fuente</label>
                                            <select name="cfg[wx_source_priority]" class="form-select form-select-sm aprs-field">
                                                <option value="wx" <?php echo (@$cfg['wx_source_priority'] == 'wx') ? 'selected' : ''; ?>>1. Estación Wx -> 2. Telemetría Base91</option>
                                                <option value="tele" <?php echo (@$cfg['wx_source_priority'] == 'tele') ? 'selected' : ''; ?>>1. Telemetría (CH5) -> 2. Estación Wx</option>
                                            </select>
                                        </div>
                                        <div class="col-md-12 d-flex justify-content-between align-items-center mt-2">
                                            <span style="font-size:0.85rem; color:#ced4da;">Decodificar telemetría Base91 en comentario (CH1–CH5)</span>
                                            <div class="custom-switch-container">
                                                <label class="form-check-label" for="b91Switch">Activar</label>
                                                <input class="form-check-input aprs-field" type="checkbox" name="enable_aprs_base91" id="b91Switch" <?php echo (@$cfg['enable_aprs_base91'] == '1') ? 'checked' : ''; ?>>
                                            </div>
                                        </div>
                                        <div class="col-md-12 d-flex justify-content-between align-items-center mt-2">
                                            <span style="font-size:0.85rem; color:#ced4da;">Habilitar OpenMeteo API (fuente directa o <i>fallback</i> si APRS no reporta)</span>
                                            <div class="custom-switch-container">
                                                <label class="form-check-label" for="omSwitch">Activar</label>
                                                <input class="form-check-input" type="checkbox" name="openmeteo_enable" id="omSwitch" <?php echo (@$cfg['openmeteo_enable'] == '1') ? 'checked' : ''; ?>>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-3 flex-grow-1 d-flex flex-column">
                            <div class="card-header"><i class="fas fa-map-marked-alt me-2"></i> Ubicación de la Cámara</div>
                            <div class="card-body p-2 d-flex flex-column flex-grow-1">
                                <?php if(@$cfg['enable_aprs'] == '1' && isset($tele['wx_lat'])): ?>
                                    <div class="small mb-2 px-2"><i class="fas fa-info-circle text-info me-1"></i> <strong>Estación WX localizada en:</strong> <?php echo htmlspecialchars($tele['wx_lat']); ?>, <?php echo htmlspecialchars($tele['wx_lng']); ?></div>
                                <?php endif; ?>
                                <div id="mapaConfig"></div>
                                <div class="d-flex justify-content-between px-2 mt-1 small">
                                    <span><span style="color: #2ed573;">●</span> Cámara</span>
                                    <?php if(@$cfg['enable_aprs'] == '1' && isset($tele['wx_lat'])): ?>
                                        <span><a href="#" onclick="inheritWx(); return false;" class="text-warning text-decoration-none fw-bold" title="Traer cámara a 30m de la estación"><i class="fas fa-magnet"></i> Vincular a WX</a></span>
                                    <?php endif; ?>
                                </div>
                                <div class="row g-2 mt-2 px-2">
                                    <div class="col-md-4"><label class="form-label">Latitud</label><input type="text" id="inp_lat" name="cfg[cam_lat]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($cfg['cam_lat'] ?? '-33.446'); ?>" required></div>
                                    <div class="col-md-4"><label class="form-label">Longitud</label><input type="text" id="inp_lng" name="cfg[cam_lng]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($cfg['cam_lng'] ?? '-70.660'); ?>" required></div>
                                    <div class="col-md-4"><label class="form-label">Rumbo (0-360°)</label><input type="number" id="inp_az" name="cfg[cam_azimuth]" class="form-control form-control-sm" value="<?php echo (int)($cfg['cam_azimuth'] ?? 0); ?>"></div>
                                </div>
                                <div class="row g-2 mt-2 px-2 border-top border-secondary pt-2">
                                    <div class="col-md-8"><label class="form-label">Ubicación (Portada)</label><input type="text" id="loc_name" name="cfg[location_name]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($cfg['location_name'] ?? ''); ?>" placeholder="Ej: Santiago, Chile"></div>
                                    <div class="col-md-4 pt-4"><button type="button" onclick="reverseGeocode()" class="btn btn-sm btn-outline-info w-100"><i class="fas fa-map-marker-alt"></i> Obtener Ciudad</button></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- HITOS -->
                    <div class="col-12">
                        <div class="card mb-3">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fas fa-mountain me-2 text-warning"></i> Gestión Visual de Hitos (Drag & Drop)</span>
                                <button type="button" class="btn btn-sm btn-outline-warning" onclick="addHitoRow('Nuevo Hito', 50, 50)"><i class="fas fa-plus me-1"></i> Añadir Hito</button>
                            </div>
                            <div class="card-body">
                                <p class="small mb-3">Arrastra los marcadores amarillos o haz <strong>doble clic sobre la foto</strong> para crear un hito nuevo.</p>
                                <div class="row g-3">
                                    <div class="col-lg-7">
                                        <div id="visualHitosContainer" class="position-relative rounded overflow-hidden shadow border border-secondary">
                                            <img src="latest.jpg?t=<?php echo time(); ?>" id="adminHitosImg" class="w-100 d-block" style="pointer-events: none;">
                                            <div id="visualPinsLayer" class="position-absolute top-0 start-0 w-100 h-100"></div>
                                        </div>
                                    </div>
                                    <div class="col-lg-5">
                                        <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                                            <table class="table table-dark table-sm align-middle mb-0" style="font-size: 0.85rem;">
                                                <thead><tr class="small"><th style="width:28%">Nombre</th><th style="width:42%">Descripción</th><th style="width:10%">X%</th><th style="width:10%">Y%</th><th style="width:10%"></th></tr></thead>
                                                <tbody id="hitosTableBody">
                                                <?php
                                                $hitos_actuales = !empty($cfg['hitos_json']) ? json_decode($cfg['hitos_json'], true) : [];
                                                if (!is_array($hitos_actuales)) $hitos_actuales = [];
                                                foreach ($hitos_actuales as $h):
                                                ?>
                                                    <tr class="hito-row">
                                                        <td><input type="text" class="form-control form-control-sm hito-input-name" value="<?php echo htmlspecialchars($h['name'] ?? 'Hito'); ?>" required></td>
                                                        <td><input type="text" class="form-control form-control-sm hito-input-desc" value="<?php echo htmlspecialchars($h['desc'] ?? ''); ?>" placeholder="Opcional"></td>
                                                        <td><input type="number" class="form-control form-control-sm hito-input-x" value="<?php echo (int)($h['x'] ?? 50); ?>" min="0" max="100" required></td>
                                                        <td><input type="number" class="form-control form-control-sm hito-input-y" value="<?php echo (int)($h['y'] ?? 50); ?>" min="0" max="100" required></td>
                                                        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove(); updateAllHitos();"><i class="fas fa-trash"></i></button></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                                <input type="hidden" name="cfg[hitos_json]" id="hitosJsonInput" value="<?php echo htmlspecialchars($cfg['hitos_json'] ?? '[]'); ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end mb-5 border-top border-secondary pt-3">
                    <button type="submit" class="btn btn-primary px-5"><i class="fas fa-save me-2"></i> Guardar la configuración</button>
                </div>
            </form>
        </div>
    </div>
</div>

<form id="recheckFfmpegForm" method="POST" style="display:none;"><input type="hidden" name="action" value="recheck_ffmpeg"></form>
<form id="resetLogoForm" method="POST" style="display:none;"><input type="hidden" name="action" value="reset_logo"></form>

<footer class="mt-5 pb-4 pt-4 border-top border-secondary text-center" style="font-size: 0.85rem;">
    <div class="container">
        <p class="mb-1 text-light"><strong><?php echo htmlspecialchars($nombre_admin); ?></strong></p>
        <p class="mb-2">Imágenes capturadas cada <?php echo $capture_interval; ?> minutos. <span id="refresh-text" class="text-info">La página se refresca automáticamente.</span></p>
        <p class="opacity-75 small"><a href="https://github.com/aguayoki/weathercam" target="_blank" class="text-light fw-bold text-decoration-none"><i class="fab fa-github me-1"></i>WeatherCam v1.0.0</a> — Proyecto de <a href="https://3eap.cl" target="_blank" class="text-light fw-bold">Eduardo CA3EAP</a> y <a href="https://www.qrz.com/db/CE3TDM" target="_blank" class="text-light fw-bold">Mauricio CE3TDM</a>.</p>
    </div>
</footer>

<div class="modal fade" id="viewerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-dark border-secondary shadow-lg">
            <div class="modal-header border-secondary p-2 px-3 d-flex align-items-center">
                <h6 class="modal-title text-white m-0" id="viewerTitle">Visor</h6>
                <button type="button" id="btnDeleteMedia" class="btn btn-sm btn-danger ms-auto me-3" style="display:none;" onclick="deleteCurrentMedia()"><i class="fas fa-trash me-1"></i> Eliminar</button>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0 text-center bg-black position-relative" id="viewerBody" style="min-height: 200px; display: flex; align-items: center; justify-content: center;"></div>
        </div>
    </div>
</div>

<form id="deleteMediaForm" method="POST" style="display:none;">
    <input type="hidden" name="action" id="deleteAction">
    <input type="hidden" name="filename" id="deleteFilename">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
    window.AdminConfig = {
        captureInterval: <?php echo $capture_interval; ?>,
        diskTotalMB: <?php echo round($disk_total_bytes / (1024 * 1024), 2); ?>,
        wxLat: <?php echo isset($tele['wx_lat']) ? json_encode((float)$tele['wx_lat']) : 'null'; ?>,
        wxLng: <?php echo isset($tele['wx_lng']) ? json_encode((float)$tele['wx_lng']) : 'null'; ?>,
        isAprsEnabled: <?php echo (@$cfg['enable_aprs'] == '1') ? 'true' : 'false'; ?>,
        chartDiasLabels: <?php echo json_encode(array_column($stats_dias, 'dia')); ?>,
        chartDiasData: <?php echo json_encode(array_column($stats_dias, 'total')); ?>,
        chartOsLabels: <?php echo json_encode(array_column($stats_os, 'os')); ?>,
        chartOsData: <?php echo json_encode(array_column($stats_os, 'total')); ?>,
        chartBrowserLabels: <?php echo json_encode(array_column($stats_browser, 'browser')); ?>,
        chartBrowserData: <?php echo json_encode(array_column($stats_browser, 'total')); ?>,
        chartCapturasScatter: <?php echo json_encode($chart_capturas_scatter); ?>
    };
</script>
<script src="admin.js"></script>
</body>
</html>
