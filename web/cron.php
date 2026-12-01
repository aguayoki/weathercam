<?php
// cron.php - WeatherCam v1.0.0 (Timelapse/ZIP Diario + Retención + Cuota de Espacio)

$dir_base = __DIR__;
$db_file = $dir_base . '/database.sqlite';
if (!file_exists($db_file)) die("Error: Base de datos no encontrada.\n");

require_once $dir_base . '/auth.php';
$db = new PDO("sqlite:" . $db_file);
$cfg = $db->query("SELECT key, value FROM config")->fetchAll(PDO::FETCH_KEY_PAIR);

date_default_timezone_set($cfg['timezone'] ?? 'America/Santiago');
$enable_history  = (@$cfg['enable_image_history'] ?? '1') === '1';
$retention_days  = max(1, (int)($cfg['retention_days'] ?? 3));
$archive_months  = max(0, (int)($cfg['archive_retention_months'] ?? 6));
$quota_mb        = max(0, (int)($cfg['storage_quota_mb'] ?? 2048));
$timelapse_fps   = max(1, (int)($cfg['timelapse_fps'] ?? 10));

// 1. Verificar FFmpeg y actualizar en BD
$has_ffmpeg = check_ffmpeg();
$db->prepare("INSERT OR REPLACE INTO config (key, value) VALUES ('has_ffmpeg', ?)")->execute([$has_ffmpeg ? '1' : '0']);

$ayer_str = date("Ymd", strtotime("-1 day"));
$dir_img = $dir_base . '/imagenes';
$dir_out = $dir_base . '/timelapse';
if (!is_dir($dir_out)) mkdir($dir_out, 0755, true);

// 2. Generar Timelapse MP4 o Archivo ZIP de ayer
$fotos_ayer = glob("$dir_img/{$ayer_str}_*.jpg") ?: [];
sort($fotos_ayer);

if (count($fotos_ayer) >= 10) {
    $mp4_file = "$dir_out/resumen_{$ayer_str}.mp4";
    $zip_file = "$dir_out/resumen_{$ayer_str}.zip";
    $mp4_ok = false;

    if ($has_ffmpeg) {
        $list_file = $dir_base . "/list_{$ayer_str}.txt";
        $list_content = "";
        foreach ($fotos_ayer as $f) $list_content .= "file '" . $f . "'\n";
        file_put_contents($list_file, $list_content);

        $ffmpeg_cmd = "ffmpeg -y -r {$timelapse_fps} -f concat -safe 0 -i " . escapeshellarg($list_file) . " -c:v libx264 -pix_fmt yuv420p " . escapeshellarg($mp4_file) . " 2>&1";
        exec($ffmpeg_cmd, $output, $return_var);
        @unlink($list_file);

        if ($return_var === 0 && file_exists($mp4_file) && filesize($mp4_file) >= 1024) {
            $mp4_ok = true;
            echo "MP4 creado con éxito para $ayer_str.\n";
        } else {
            if (file_exists($mp4_file)) @unlink($mp4_file);
        }
    }

    if (!$mp4_ok) {
        $zip = new ZipArchive();
        if ($zip->open($zip_file, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
            foreach ($fotos_ayer as $f) $zip->addFile($f, basename($f));
            $zip->close();
            echo "ZIP de respaldo creado para $ayer_str.\n";
        }
    }
} else {
    echo "Omitido timelapse para $ayer_str (menos de 10 fotos).\n";
}

// 3. Limpieza de imágenes sueltas (protegiendo siempre las últimas 6 para la portada)
$todas_fotos = glob("$dir_img/*.jpg") ?: [];
rsort($todas_fotos);
$protegidas = array_slice($todas_fotos, 0, 6);
$hoy_str = date("Ymd");
$cutoff_img = date("Ymd", strtotime("-{$retention_days} days"));
$borradas_img = 0;

foreach ($todas_fotos as $f) {
    if (in_array($f, $protegidas, true)) continue;
    $bn = basename($f);
    if (preg_match('/^(\d{8})_/', $bn, $m)) {
        $f_date = $m[1];
        if (!$enable_history && $f_date < $hoy_str) {
            if (@unlink($f)) $borradas_img++;
        } elseif ($enable_history && $f_date <= $cutoff_img) {
            if (@unlink($f)) $borradas_img++;
        }
    }
}
echo "Limpieza imágenes: $borradas_img eliminadas.\n";

// 4. Retención de archivo por meses (timelapse/)
if ($archive_months > 0) {
    $cutoff_arch = date("Ymd", strtotime("-{$archive_months} months"));
    $borrados_arch = 0;
    foreach (array_merge(glob("$dir_out/*.mp4") ?: [], glob("$dir_out/*.zip") ?: []) as $v) {
        if (preg_match('/resumen_(\d{8})/', basename($v), $m) && $m[1] < $cutoff_arch) {
            if (@unlink($v)) $borrados_arch++;
        }
    }
    echo "Retención archivo ($archive_months meses): $borrados_arch eliminados.\n";
}

// 5. Control de cuota de espacio (storage_quota_mb)
if ($quota_mb > 0) {
    $quota_bytes = $quota_mb * 1024 * 1024;
    $target_bytes = (int)($quota_bytes * 0.90);
    $used_bytes = get_dir_size($dir_img) + get_dir_size($dir_out);

    if ($used_bytes > $quota_bytes) {
        $archivos = array_merge(glob("$dir_out/*.mp4") ?: [], glob("$dir_out/*.zip") ?: []);
        sort($archivos); // Más antiguos primero
        $purgados = 0;
        foreach ($archivos as $a) {
            if ($used_bytes <= $target_bytes) break;
            $sz = @filesize($a) ?: 0;
            if (@unlink($a)) {
                $used_bytes -= $sz;
                $purgados++;
            }
        }
        echo "Cuota excedida: $purgados archivos antiguos purgados.\n";
    }
}
echo "Proceso finalizado.\n";
