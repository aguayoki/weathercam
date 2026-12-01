<?php
// index.php - Portal Público WeatherCam v1.0.0
$db_file = __DIR__ . '/database.sqlite';
if (!file_exists($db_file)) {
    header("Location: install.php");
    exit;
}

$db = new PDO("sqlite:" . $db_file);
$cfg = $db->query("SELECT key, value FROM config")->fetchAll(PDO::FETCH_KEY_PAIR);
date_default_timezone_set($cfg['timezone'] ?? 'America/Santiago');

if (file_exists(__DIR__ . '/tracker.php')) {
    include_once __DIR__ . '/tracker.php';
    if (function_exists('registrar_visita')) registrar_visita($db);
}

$nombre_publico   = !empty($cfg['nombre_web']) ? $cfg['nombre_web'] : 'WeatherCam';
$active_logo      = (!empty($cfg['logo_url']) && (filter_var($cfg['logo_url'], FILTER_VALIDATE_URL) || file_exists(__DIR__ . '/' . ltrim($cfg['logo_url'], '/'))))
    ? $cfg['logo_url']
    : 'assets/img/logo-default.svg';
$capture_interval = max(1, (int)($cfg['capture_interval'] ?? 15));
$offline_minutes  = max(15, (int)($cfg['offline_minutes'] ?? 60));
$daylight_start   = (int)($cfg['daylight_start'] ?? 9);
$daylight_end     = (int)($cfg['daylight_end'] ?? 17);
$enable_history   = (@$cfg['enable_image_history'] ?? '1') === '1';
$has_ffmpeg       = (@$cfg['has_ffmpeg'] ?? '1') === '1';
$archive_label    = $has_ffmpeg ? 'Timelapses diarios' : 'Archivo diario';
$archive_title    = $has_ffmpeg ? 'Archivo de Timelapses' : 'Archivo Histórico (ZIP)';
$tele = file_exists(__DIR__ . '/status.json') ? json_decode(file_get_contents(__DIR__ . '/status.json'), true) : [];

function parseImageTime($path) {
    if (preg_match('/_(\d{2})(\d{2})(\d{2})\./', basename($path), $m)) return $m[1] . ':' . $m[2];
    return file_exists($path) ? date("H:i", filemtime($path)) : '--:--';
}

$imagenes = glob("imagenes/*.jpg") ?: []; rsort($imagenes);
$hoy_str = date("Ymd");

// Agrupar imágenes por fecha (YYYYMMDD)
$imagenes_por_dia = [];
foreach ($imagenes as $img) {
    $d = preg_match('/^(\d{8})_/', basename($img), $m) ? $m[1] : date("Ymd", filemtime($img));
    $imagenes_por_dia[$d][] = $img;
}
krsort($imagenes_por_dia);
$dias_disponibles = array_keys($imagenes_por_dia);
$dia_sel = ($enable_history && isset($_GET['day']) && isset($imagenes_por_dia[$_GET['day']])) ? $_GET['day'] : $hoy_str;
$fotos_mostradas = $imagenes_por_dia[$dia_sel] ?? [];

$hora_latest = !empty($imagenes) ? parseImageTime($imagenes[0]) : '--:--';
$ultimas_6 = array_slice($imagenes, 1, 6);

$vids = array_merge((array)glob("timelapse/*.mp4"), (array)glob("timelapse/*.zip"));
$videos_fechas = [];
foreach ($vids as $v) {
    if (preg_match('/resumen_(\d{4})(\d{2})(\d{2})/', basename($v), $m)) {
        $videos_fechas[$m[1]][$m[2]][$m[3]] = $v;
    }
}
krsort($videos_fechas);

$ref_file = !empty($imagenes) ? $imagenes[0] : 'latest.jpg';
$minutos_offline = file_exists($ref_file) ? ((time() - filemtime($ref_file)) / 60) : 999;
$is_offline = $minutos_offline > $offline_minutes;
$bg_image = "latest.jpg?t=" . time();

if ($is_offline && !empty($imagenes)) {
    foreach ($imagenes as $img) {
        $hora = preg_match('/_(\d{2})(\d{2})(\d{2})\./', basename($img), $m) ? (int)$m[1] : (int)date("H", filemtime($img));
        if ($hora >= $daylight_start && $hora <= $daylight_end) {
            $bg_image = $img;
            break;
        }
    }
}

$hitos_json = !empty($cfg['hitos_json']) ? json_decode($cfg['hitos_json'], true) : [];
if (!is_array($hitos_json)) $hitos_json = [];

function drawMonthCalendar($year, $month, $days_with_videos) {
    $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
    $first_day = date('N', strtotime("$year-$month-01"));
    $total_days = date('t', strtotime("$year-$month-01"));

    $html = '<div class="col-md-4 col-lg-3 mb-4"><div class="card p-3 h-100 shadow-sm border-secondary"><h6 class="text-center mb-3 fw-bold text-light">'.$meses[$month].'</h6>';
    $html .= '<div class="calendar-grid"><div class="cal-header">L</div><div class="cal-header">M</div><div class="cal-header">X</div><div class="cal-header">J</div><div class="cal-header">V</div><div class="cal-header">S</div><div class="cal-header">D</div>';
    for ($i = 1; $i < $first_day; $i++) $html .= '<div class="cal-day empty"></div>';
    for ($d = 1; $d <= $total_days; $d++) {
        $day_str = sprintf("%02d", $d);
        if (isset($days_with_videos[$day_str])) {
            $path = $days_with_videos[$day_str];
            if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'mp4') {
                $html .= '<div class="cal-day has-video" onclick="openViewer(\''.$path.'\',\'video\',\'Timelapse: '.$day_str.'/'.$month.'/'.$year.'\')" title="Ver Timelapse">'.$d.'</div>';
            } else {
                $html .= '<a href="'.$path.'" class="cal-day has-video text-decoration-none" title="Descargar archivo ZIP">'.$d.'</a>';
            }
        } else {
            $html .= '<div class="cal-day no-video">'.$d.'</div>';
        }
    }
    $html .= '</div></div></div>';
    return $html;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($nombre_publico); ?></title>
    <link rel="icon" href="assets/img/logo-default.svg" type="image/svg+xml">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <style>
        :root { --bg: #121212; --card: #1e1e1e; --accent: #0d6efd; --text: #e4e4e7; --text-muted: #a1a1aa; }
        body { background-color: var(--bg); color: var(--text); font-family: 'Segoe UI', system-ui, sans-serif; }
        .card { background-color: var(--card) !important; border: 1px solid #333 !important; color: var(--text) !important; }
        .text-muted { color: var(--text-muted) !important; }
        .navbar { background-color: #000; border-bottom: 1px solid #333; }
        .nav-pills .nav-link { color: var(--text-muted); font-weight: 500; border-radius: 30px; padding: 6px 18px; margin-left: 5px; cursor: pointer; }
        .nav-pills .nav-link.active { background-color: var(--accent); color: #fff; }
        .thumb-grid img { width: 100%; aspect-ratio: 16/9; object-fit: cover; border-radius: 6px; cursor: zoom-in; border: 1px solid #333; transition: 0.2s; }
        .thumb-grid img:hover { border-color: var(--accent); filter: brightness(1.1); }
        .calendar-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 5px; text-align: center; }
        .cal-header { font-size: 0.75rem; font-weight: bold; color: #777; padding-bottom: 5px; }
        .cal-day { aspect-ratio: 1; display: flex; align-items: center; justify-content: center; border-radius: 4px; font-size: 0.85rem; background: #2a2a2a; color: #555; }
        .cal-day.empty { background: transparent; }
        .cal-day.has-video { background: rgba(13,110,253,0.15); color: #6ea8fe; font-weight: bold; cursor: pointer; border: 1px solid rgba(13,110,253,0.3); }
        .cal-day.has-video:hover { background: var(--accent); color: #fff; }
        .location-link { cursor: pointer; }
        footer { border-top: 1px solid #333; padding: 30px 0; font-size: 0.85rem; margin-top: 50px; background: #0a0a0a; }
        .img-container-interactive { position: relative; width: 100%; border-radius: 8px; overflow: hidden; border: 1px solid #333; }
        .img-container-interactive img { width: 100%; display: block; }
        .offline-banner { position: absolute; top: 15px; left: 15px; right: 15px; background: rgba(220,53,69,0.75); color: white; padding: 10px 15px; border-radius: 6px; font-weight: bold; z-index: 10; display: flex; align-items: center; justify-content: space-between; backdrop-filter: blur(4px); }
        .btn-hitos { position: absolute; top: 15px; right: 15px; z-index: 15; background: rgba(0,0,0,0.75); border: 1px solid var(--accent); color: #fff; padding: 6px 14px; border-radius: 20px; font-size: 0.85rem; font-weight: 600; }
        .overlay-hitos { position: absolute; inset: 0; pointer-events: none; opacity: 0; transition: opacity 0.3s ease; background: rgba(0,0,0,0.25); z-index: 12; }
        .overlay-hitos.show { opacity: 1; pointer-events: auto; }
        .telemetry-tooltips-container { position: absolute; bottom: 45px; left: 20px; display: flex; flex-wrap: wrap; gap: 6px; z-index: 15; }
        .tele-tooltip, .hito-point { background: rgba(0,0,0,0.85); border: 1px solid rgba(46,213,115,0.35); color: #ced4da; padding: 3px 8px; border-radius: 4px; font-size: 0.7rem; cursor: pointer; position: relative; }
        .hito-point { position: absolute; transform: translate(-50%, -100%); border-color: #ffc107; color: #ffc107; font-weight: bold; font-size: 0.75rem; }
        .custom-popover { position: absolute; bottom: calc(100% + 8px); left: 50%; transform: translateX(-50%); background: rgba(18,18,18,0.95); border: 1px solid #fff; color: #fff; padding: 4px 8px; border-radius: 6px; font-size: 0.65rem; max-width: 220px; width: max-content; text-align: center; display: none; z-index: 30; }
        .hito-point.active .custom-popover, .tele-tooltip.active .custom-popover, .hito-point:hover .custom-popover, .tele-tooltip:hover .custom-popover { display: block; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark py-3 mb-4">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="#">
            <img src="<?php echo htmlspecialchars($active_logo); ?>" height="30" class="me-2" style="border-radius:6px;">
            <strong><?php echo htmlspecialchars($nombre_publico); ?></strong>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="nav nav-pills ms-auto mt-3 mt-lg-0" id="pills-tab">
                <li class="nav-item"><a class="nav-link active" data-bs-toggle="pill" data-bs-target="#ahora">Vista actual</a></li>
                <li class="nav-item"><a class="nav-link" data-bs-toggle="pill" data-bs-target="#imagenes">Imágenes</a></li>
                <li class="nav-item"><a class="nav-link" data-bs-toggle="pill" data-bs-target="#timelapses"><?php echo $archive_label; ?></a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="container tab-content" style="min-height: 60vh;">
    <div class="tab-pane fade show active" id="ahora">
        <div class="row g-4">
            <div class="col-lg-8 col-xl-9">
                <div class="img-container-interactive mb-3">
                    <?php if ($is_offline): ?>
                        <div class="offline-banner shadow">
                            <div><i class="fas fa-exclamation-triangle me-2"></i> <strong>Cámara temporalmente offline</strong> <span class="small d-block fw-normal">Mostrando última vista diurna registrada.</span></div>
                            <span class="badge bg-dark border small"><?php echo parseImageTime($bg_image); ?></span>
                        </div>
                    <?php endif; ?>

                    <button class="btn-hitos" id="btnToggleHitos" onclick="toggleHitos()" <?php if ($is_offline): ?>style="top:94px;"<?php endif; ?>>
                        <i class="fas fa-map-marked-alt me-1 text-warning"></i> ¿Qué estoy viendo?
                    </button>

                    <img src="<?php echo $bg_image; ?>" id="mainWebcamImg" onclick="if(!document.getElementById('overlayHitos').classList.contains('show')) openViewer(this.src, 'image', 'Vista actual')" style="cursor: zoom-in;">

                    <div class="overlay-hitos" id="overlayHitos">
                        <?php foreach ($hitos_json as $h): ?>
                            <div class="hito-point interactive-tip" style="left: <?php echo (int)$h['x']; ?>%; top: <?php echo (int)$h['y']; ?>%;">
                                <?php echo htmlspecialchars($h['name']); ?>
                                <?php if(!empty($h['desc'])): ?><div class="custom-popover"><?php echo htmlspecialchars($h['desc']); ?></div><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <div class="telemetry-tooltips-container">
                            <div class="tele-tooltip interactive-tip"><span>[Estación]</span><div class="custom-popover">Nombre del sitio o indicativo del operador de la cámara.</div></div>
                            <div class="tele-tooltip interactive-tip"><span>[Fecha y Hora]</span><div class="custom-popover">Marca de tiempo de la captura en hora local configurada.</div></div>
                            <div class="tele-tooltip interactive-tip"><span>[Clima]</span><div class="custom-popover">Temperatura y humedad exterior reportadas por la fuente configurada.</div></div>
                            <div class="tele-tooltip interactive-tip"><span>[Rumbo]</span><div class="custom-popover">Acimut en grados y punto cardinal hacia donde apunta el lente.</div></div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center px-2 mb-4">
                    <?php if(@$cfg['enable_aprs'] == '1' && !empty($cfg['aprs_obj'])): ?>
                        <a href="https://aprs.fi/#!call=a%2F<?php echo urlencode($cfg['aprs_obj']); ?>" target="_blank" class="text-decoration-none text-muted location-link small"><i class="fas fa-map-marker-alt me-1 text-danger"></i> <?php echo htmlspecialchars($cfg['location_name'] ?: 'Ubicación de la cámara'); ?></a>
                    <?php else: ?>
                        <span class="text-muted location-link small" onclick="openMapModal()"><i class="fas fa-map-marker-alt me-1 text-danger"></i> <?php echo htmlspecialchars($cfg['location_name'] ?: 'Ubicación de la cámara'); ?></span>
                    <?php endif; ?>
                    <span class="text-muted small"><i class="fas fa-clock me-1"></i> <?php echo $is_offline ? "Captura offline (" . parseImageTime($bg_image) . ")" : $hora_latest; ?></span>
                </div>
            </div>

            <div class="col-lg-4 col-xl-3">
                <div class="card p-3 mb-4 shadow-sm">
                    <h6 class="text-uppercase small fw-bold text-light mb-3"><i class="fas fa-cloud-sun me-2 text-warning"></i> Condiciones Actuales</h6>
                    <?php if(!empty($tele['resolved_temp']) && $tele['resolved_temp'] !== '--'): ?>
                        <div class="text-center mb-3"><span class="text-muted d-block small mb-1">Temperatura</span><span class="fs-3 fw-bold text-light"><?php echo htmlspecialchars($tele['resolved_temp']); ?></span></div>
                        <?php if(!empty($tele['resolved_hum']) && $tele['resolved_hum'] !== '--'): ?>
                            <div class="text-center mb-3"><span class="text-muted d-block" style="font-size:0.75rem;">Humedad</span><strong class="text-info"><?php echo htmlspecialchars($tele['resolved_hum']); ?></strong></div>
                        <?php endif; ?>
                        <div class="border-top border-secondary pt-2 text-muted" style="font-size: 0.7rem; line-height: 1.3; opacity: 0.85;"><?php echo htmlspecialchars($tele['resolved_source'] ?? ''); ?></div>
                    <?php else: ?>
                        <p class="small text-muted mb-0">Sin datos meteorológicos disponibles.</p>
                    <?php endif; ?>
                </div>

                <div class="card p-3 shadow-sm">
                    <h6 class="text-uppercase small fw-bold text-light mb-3"><i class="fas fa-history me-2 text-secondary"></i> Últimas Capturas</h6>
                    <?php if(empty($ultimas_6)): ?>
                        <p class="small text-muted text-center py-3 mb-0">Sin historial suficiente.</p>
                    <?php else: ?>
                        <div class="row g-2 thumb-grid">
                            <?php foreach($ultimas_6 as $img): ?>
                                <div class="col-6 position-relative">
                                    <img src="<?php echo $img; ?>" onclick="openViewer('<?php echo $img; ?>','image','Captura <?php echo parseImageTime($img); ?>')">
                                    <span class="position-absolute bottom-0 end-0 bg-dark bg-opacity-75 text-white px-1 rounded-start" style="font-size: 0.65rem; margin-right: 4px; margin-bottom: 4px;"><?php echo parseImageTime($img); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="imagenes">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
            <h4 class="text-light m-0"><i class="fas fa-images me-2 text-primary"></i> Capturas del <?php echo date("d/m/Y", strtotime($dia_sel)); ?></h4>
            <?php if($enable_history && count($dias_disponibles) > 1): ?>
                <select class="form-select form-select-sm w-auto bg-dark text-white border-secondary mt-2 mt-md-0" onchange="location.href='?day='+this.value+'#imagenes'">
                    <?php foreach($dias_disponibles as $d): ?>
                        <option value="<?php echo $d; ?>" <?php echo ($d === $dia_sel) ? 'selected' : ''; ?>><?php echo date("d/m/Y", strtotime($d)) . " (" . count($imagenes_por_dia[$d]) . ")"; ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
        </div>
        <div class="row g-3 thumb-grid">
            <?php if(empty($fotos_mostradas)): ?>
                <div class="col-12 text-center text-muted py-5">No hay fotos registradas para este día.</div>
            <?php else: foreach($fotos_mostradas as $img): ?>
                <div class="col-md-3 col-sm-4 col-6 position-relative">
                    <img src="<?php echo $img; ?>" loading="lazy" onclick="openViewer('<?php echo $img; ?>','image','Captura <?php echo parseImageTime($img); ?>')">
                    <div class="text-center small text-muted mt-1"><?php echo parseImageTime($img); ?></div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <div class="tab-pane fade" id="timelapses">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
            <h4 class="text-light m-0"><i class="fas fa-calendar-alt me-2 text-primary"></i> <?php echo $archive_title; ?></h4>
            <?php if(!empty($videos_fechas)): ?>
                <select id="yearSelect" class="form-select form-select-sm w-auto bg-dark text-white border-secondary" onchange="showYear(this.value)">
                    <?php foreach(array_keys($videos_fechas) as $y): ?><option value="<?php echo $y; ?>"><?php echo $y; ?></option><?php endforeach; ?>
                </select>
            <?php endif; ?>
        </div>
        <?php
        if (empty($videos_fechas)) {
            echo '<div class="col-12 text-center text-muted py-5">Aún no hay archivos generados.</div>';
        } else {
            $is_first_year = true;
            foreach ($videos_fechas as $year => $months) {
                ksort($months);
                echo '<div class="year-container row g-4" id="year-'.$year.'" style="display: '.($is_first_year ? 'flex' : 'none').';">';
                foreach ($months as $month => $days) echo drawMonthCalendar($year, $month, $days);
                echo '</div>';
                $is_first_year = false;
            }
        }
        ?>
    </div>
</div>

<footer>
    <div class="container text-center">
        <h6 class="text-light mb-2"><?php echo htmlspecialchars($nombre_publico); ?></h6>
        <p class="mb-2">Imágenes capturadas cada <?php echo $capture_interval; ?> minutos. <span id="refresh-text" class="text-info">La página se refresca automáticamente.</span></p>
        <p class="opacity-75 small"><a href="https://github.com/aguayoki/weathercam" target="_blank" class="text-light fw-bold text-decoration-none"><i class="fab fa-github me-1"></i>WeatherCam v1.0.0</a> — Proyecto de <a href="https://3eap.cl" target="_blank" class="text-light fw-bold">Eduardo CA3EAP</a> y <a href="https://www.qrz.com/db/CE3TDM" target="_blank" class="text-light fw-bold">Mauricio CE3TDM</a>.</p>
    </div>
</footer>

<div class="modal fade" id="viewerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-dark border-secondary shadow-lg">
            <div class="modal-header border-secondary p-2 px-3 d-flex align-items-center">
                <div class="d-flex align-items-center">
                    <h6 class="modal-title text-white m-0" id="viewerTitle">Visor</h6>
                    <button type="button" id="btnShareMedia" class="btn btn-sm btn-outline-info ms-2" onclick="shareCurrentMedia()" title="Copiar enlace directo"><i class="fas fa-link"></i></button>
                </div>
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0 text-center bg-black position-relative" id="viewerBody" style="min-height: 300px; display: flex; align-items: center; justify-content: center;"></div>
        </div>
    </div>
</div>

<?php if(@$cfg['enable_aprs'] != '1'): ?>
<div class="modal fade" id="mapModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content bg-dark border-secondary">
            <div class="modal-header border-secondary p-3"><h6 class="modal-title text-white m-0">Ubicación de la Cámara</h6><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-0"><div id="publicMap" style="height: 350px; width: 100%;"></div></div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<?php if(@$cfg['enable_aprs'] != '1'): ?><script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script><?php endif; ?>
<script>
    const CAPTURE_INTERVAL = <?php echo $capture_interval; ?>;
    const viewerModalEl = document.getElementById('viewerModal');
    const viewerBody = document.getElementById('viewerBody');
    const viewerTitle = document.getElementById('viewerTitle');
    let viewerModalInstance = null, currentShareUrl = '', galleryImages = [], currentGalleryIndex = -1;

    function openViewer(url, type, title) {
        currentShareUrl = url;
        viewerTitle.innerText = title;
        viewerBody.innerHTML = '<div class="spinner-border text-primary my-5"></div>';

        const btnShare = document.getElementById('btnShareMedia');
        if (btnShare) btnShare.style.display = url.includes('latest.jpg') ? 'none' : 'inline-block';

        if (type === 'image') {
            if (!url.includes('latest.jpg')) {
                const allThumbs = Array.from(document.querySelectorAll('img[onclick*="openViewer"]')).filter(img => !img.src.includes('latest.jpg'));
                const uniqueUrls = new Set();
                galleryImages = [];
                allThumbs.forEach(img => {
                    const m = img.getAttribute('onclick').match(/openViewer\(['"]([^'"]+)['"]\s*,\s*['"]image['"]\s*,\s*['"]([^'"]+)['"]/);
                    if (m && !uniqueUrls.has(m[1])) { uniqueUrls.add(m[1]); galleryImages.push({ url: m[1], title: m[2] }); }
                });
                const targetFile = url.split('/').pop();
                currentGalleryIndex = galleryImages.findIndex(img => img.url.split('/').pop() === targetFile);
            } else {
                currentGalleryIndex = -1; galleryImages = [];
            }

            const img = new Image();
            img.src = url;
            img.className = "img-fluid";
            img.style.maxHeight = "85vh";
            img.style.objectFit = "contain";
            img.onload = () => {
                viewerBody.innerHTML = '';
                viewerBody.appendChild(img);
                if (currentGalleryIndex > 0) {
                    viewerBody.innerHTML += `<button class="btn btn-dark position-absolute top-50 start-0 translate-middle-y ms-2 ms-md-4 shadow border-secondary rounded-circle" onclick="navigateGallery(-1)" style="z-index:1055;background:rgba(0,0,0,0.6);width:45px;height:45px;"><i class="fas fa-chevron-left"></i></button>`;
                }
                if (currentGalleryIndex !== -1 && currentGalleryIndex < galleryImages.length - 1) {
                    viewerBody.innerHTML += `<button class="btn btn-dark position-absolute top-50 end-0 translate-middle-y me-2 me-md-4 shadow border-secondary rounded-circle" onclick="navigateGallery(1)" style="z-index:1055;background:rgba(0,0,0,0.6);width:45px;height:45px;"><i class="fas fa-chevron-right"></i></button>`;
                }
            };
        } else {
            currentGalleryIndex = -1;
            viewerBody.innerHTML = `<video src="${url}" controls autoplay class="w-100" style="max-height:85vh;background:#000;"></video>`;
        }

        if (!viewerModalInstance) viewerModalInstance = new bootstrap.Modal(viewerModalEl);
        viewerModalInstance.show();
    }

    function navigateGallery(dir) {
        if (currentGalleryIndex === -1 || galleryImages.length <= 1) return;
        const ni = currentGalleryIndex + dir;
        if (ni >= 0 && ni < galleryImages.length) openViewer(galleryImages[ni].url, 'image', galleryImages[ni].title);
    }

    document.addEventListener('keydown', (e) => {
        if (viewerModalEl.classList.contains('show') && currentGalleryIndex !== -1) {
            if (e.key === 'ArrowLeft') navigateGallery(-1);
            if (e.key === 'ArrowRight') navigateGallery(1);
        }
    });

    function shareCurrentMedia() {
        if (!currentShareUrl) return;
        const fullUrl = `${window.location.origin}${window.location.pathname}?view=${encodeURIComponent(currentShareUrl)}${window.location.hash}`;
        navigator.clipboard.writeText(fullUrl).then(() => {
            const btn = document.getElementById('btnShareMedia');
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-check me-1"></i> ¡Copiado!';
            btn.classList.replace('btn-outline-info', 'btn-success');
            setTimeout(() => { btn.innerHTML = orig; btn.classList.replace('btn-success', 'btn-outline-info'); }, 2000);
        });
    }

    viewerModalEl.addEventListener('hidden.bs.modal', () => {
        viewerBody.innerHTML = '';
        const url = new URL(window.location);
        if (url.searchParams.has('view')) { url.searchParams.delete('view'); window.history.replaceState(null, null, url); }
    });

    function toggleHitos() {
        const overlay = document.getElementById('overlayHitos');
        const btn = document.getElementById('btnToggleHitos');
        overlay.classList.toggle('show');
        btn.innerHTML = overlay.classList.contains('show') ? '<i class="fas fa-times me-1"></i> Ocultar' : '<i class="fas fa-map-marked-alt me-1 text-warning"></i> ¿Qué estoy viendo?';
    }

    document.addEventListener('click', (e) => {
        const tip = e.target.closest('.interactive-tip');
        if (tip) {
            e.stopPropagation();
            const was = tip.classList.contains('active');
            document.querySelectorAll('.interactive-tip.active').forEach(el => el.classList.remove('active'));
            if (!was) tip.classList.add('active');
        } else {
            document.querySelectorAll('.interactive-tip.active').forEach(el => el.classList.remove('active'));
        }
    });

    document.addEventListener("DOMContentLoaded", () => {
        if (window.location.hash) {
            const t = document.querySelector(`a[data-bs-target="${window.location.hash}"]`);
            if (t) new bootstrap.Tab(t).show();
        }
        document.querySelectorAll('a[data-bs-toggle="pill"]').forEach(tab => {
            tab.addEventListener('shown.bs.tab', (e) => window.history.replaceState(null, null, e.target.getAttribute('data-bs-target')));
        });
        const viewMedia = new URLSearchParams(window.location.search).get('view');
        if (viewMedia) {
            const isVideo = viewMedia.toLowerCase().endsWith('.mp4');
            setTimeout(() => openViewer(viewMedia, isVideo ? 'video' : 'image', isVideo ? 'Timelapse Compartido' : 'Captura Compartida'), 100);
        }
    });

    function showYear(year) {
        document.querySelectorAll('.year-container').forEach(el => el.style.display = 'none');
        const el = document.getElementById('year-' + year);
        if (el) el.style.display = 'flex';
    }

    (function setupSmartReload() {
        const now = new Date();
        const nextInterval = CAPTURE_INTERVAL - (now.getMinutes() % CAPTURE_INTERVAL);
        const delayMs = (nextInterval * 60000) - (now.getSeconds() * 1000) + 60000;
        const nextTime = new Date(now.getTime() + delayMs);
        const el = document.getElementById('refresh-text');
        if (el) el.innerText = `Próximo refresco a las ${String(nextTime.getHours()).padStart(2,'0')}:${String(nextTime.getMinutes()).padStart(2,'0')}`;
        setTimeout(() => window.location.reload(), delayMs);
    })();

    <?php if(@$cfg['enable_aprs'] != '1'): ?>
    let publicMapInit = false;
    function openMapModal() {
        new bootstrap.Modal(document.getElementById('mapModal')).show();
        document.getElementById('mapModal').addEventListener('shown.bs.modal', function () {
            if (publicMapInit) return;
            const lat = <?php echo (float)($cfg['cam_lat'] ?? -33.446); ?>, lng = <?php echo (float)($cfg['cam_lng'] ?? -70.660); ?>;
            const map = L.map('publicMap').setView([lat, lng], 15);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OSM' }).addTo(map);
            L.marker([lat, lng]).addTo(map);
            publicMapInit = true;
        });
    }
    <?php endif; ?>
</script>
</body>
</html>
