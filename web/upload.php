<?php
// upload.php - WeatherCam v1.0.0 (Receptor ESP32-CAM + Overlay + Multi-Source Wx + APRS-IS Fallback)

$db_file = __DIR__ . '/database.sqlite';
if (!file_exists($db_file)) {
    http_response_code(500);
    die("Error: Base de datos no encontrada.");
}

$db = new PDO("sqlite:" . $db_file);
$cfg = $db->query("SELECT key, value FROM config")->fetchAll(PDO::FETCH_KEY_PAIR);
date_default_timezone_set($cfg['timezone'] ?? 'America/Santiago');

// --- SEGURIDAD ESP32 ---
$esp32_token = $cfg['esp32_token'] ?? '';
if (empty($esp32_token) || !isset($_SERVER['HTTP_X_AUTH_TOKEN']) || !hash_equals($esp32_token, $_SERVER['HTTP_X_AUTH_TOKEN'])) {
    http_response_code(403);
    die("⛔ Acceso Denegado");
}

// --- MODO VIGÍA (POLLING) ---
if (isset($_GET['action']) && $_GET['action'] === 'check') {
    if (@$cfg['enable_trigger'] === '1' && file_exists(__DIR__ . '/shoot.cmd')) {
        echo "SHOOT";
        @unlink(__DIR__ . '/shoot.cmd');
    } else {
        echo "WAIT";
    }
    exit;
}

// --- TELEMETRÍA ---
$telemetria = [
    'rssi'    => $_SERVER['HTTP_X_TELE_RSSI']   ?? '-100',
    'heap'    => $_SERVER['HTTP_X_TELE_HEAP']   ?? '0',
    'uptime'  => $_SERVER['HTTP_X_TELE_UPTIME'] ?? '0',
    'sd_free' => $_SERVER['HTTP_X_TELE_SD']     ?? 'ERR',
    'ver'     => $_SERVER['HTTP_X_TELE_VER']    ?? 'v?',
    'fecha'   => date("Y-m-d H:i:s"),
    'ip'      => $_SERVER['REMOTE_ADDR'] ?? ''
];

$sd_raw = $telemetria['sd_free'];
$sd_display = is_numeric($sd_raw) ? ($sd_raw > 1000 ? round($sd_raw / 1024, 1) . "GB" : $sd_raw . "MB") : "ERR";

function getCardinal($deg) {
    while ($deg < 0) $deg += 360;
    $deg = $deg % 360;
    $directions = ["N", "NNE", "NE", "ENE", "E", "ESE", "SE", "SSE", "S", "SSW", "SW", "WSW", "W", "WNW", "NW", "NNW", "N"];
    return $directions[(int)floor(($deg + 11.25) / 22.5)];
}
function getMaidenhead($lat, $lon, $precision = 8) {
    if ($lat === null || $lon === null) return "??????";
    $lat += 90; $lon += 180; $loc = "";
    $loc .= chr(ord('A') + (int)($lon / 20)); $loc .= chr(ord('A') + (int)($lat / 10));
    $lon = fmod($lon, 20); $lat = fmod($lat, 10);
    $loc .= (int)($lon / 2); $loc .= (int)($lat / 1);
    $lon = fmod($lon, 2); $lat = fmod($lat, 1);
    $loc .= chr(ord('a') + (int)($lon * 12)); $loc .= chr(ord('a') + (int)($lat * 24));
    if ($precision >= 8) { $lon = fmod($lon, 1/12); $lat = fmod($lat, 1/24); $loc .= (int)($lon * 120); $loc .= (int)($lat * 240); }
    return $loc;
}
function decToAprs($deg, $is_lat) {
    $abs = abs($deg); $d = floor($abs); $m = ($abs - $d) * 60;
    $dir = ($is_lat) ? ($deg >= 0 ? 'N' : 'S') : ($deg >= 0 ? 'E' : 'W');
    return sprintf(($is_lat ? "%02d%05.2f%s" : "%03d%05.2f%s"), $d, $m, $dir);
}
function sendAprsPacket($call, $pass, $packet) {
    $login = "user {$call} pass {$pass} vers WeatherCam 1.0";

    // 1. Método principal: TCP directo (puerto 14580)
    $socket = @fsockopen("rotate.aprs2.net", 14580, $errno, $errstr, 4);
    if ($socket) {
        fwrite($socket, $login . "\r\n");
        usleep(400000);
        fwrite($socket, $packet . "\r\n");
        fclose($socket);
        return "TCP:14580";
    }

    // 2. Fallback: HTTP POST APRS-IS (puerto 8080)
    if (function_exists('curl_init')) {
        $ch = curl_init("http://srvr.aprs-is.net:8080");
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $login . "\r\n" . $packet . "\r\n",
            CURLOPT_HTTPHEADER     => ["Content-Type: application/octet-stream"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_CONNECTTIMEOUT => 4
        ]);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode === 200 || $httpCode === 204) return "HTTP:8080";
    }
    return "ERR";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = file_get_contents('php://input');
    if ($data) {
        $im = @imagecreatefromstring($data);
        if ($im !== false) {
            if (@$cfg['enable_cropping'] === '1') {
                $ancho_orig = imagesx($im); $alto_orig = imagesy($im); $nuevo_alto = (int)floor($ancho_orig * 9 / 16);
                $crop_align = $cfg['crop_align'] ?? 'top';
                if ($crop_align === 'bottom') $offset_y = $alto_orig - $nuevo_alto;
                elseif ($crop_align === 'center') $offset_y = (int)floor(($alto_orig - $nuevo_alto) / 2);
                else $offset_y = 0;
                $im_cortada = imagecrop($im, ['x' => 0, 'y' => max(0, $offset_y), 'width' => $ancho_orig, 'height' => $nuevo_alto]);
                if ($im_cortada !== false) { imagedestroy($im); $im = $im_cortada; }
            }

            $lat = (float)($cfg['cam_lat'] ?? 0);
            $lng = (float)($cfg['cam_lng'] ?? 0);
            $az  = (int)($cfg['cam_azimuth'] ?? 0);
            $cardinal = getCardinal($az);
            $rumbo_str = "Dir: {$az}° $cardinal";
            $fecha_str = date("d/m/Y H:i");
            $nombre_web = !empty($cfg['nombre_web']) ? $cfg['nombre_web'] : 'WeatherCam';

            $resolved_temp = '--';
            $resolved_hum = '--';
            $resolved_source = '';
            $wx_success = false;

            if (@$cfg['enable_aprs'] === '1' && !empty($cfg['aprs_key']) && !empty($cfg['aprs_wx'])) {
                $aprs_callsign = $cfg['aprs_wx'];
                $val_wx_temp = null; $val_wx_hum = null; $val_tele_temp = null;

                $ctx = stream_context_create(['http' => ['timeout' => 4]]);
                $jsonWx = @file_get_contents("https://api.aprs.fi/api/get?name={$aprs_callsign}&what=wx&apikey={$cfg['aprs_key']}&format=json&limit=1", false, $ctx);
                $jsonLoc = @file_get_contents("https://api.aprs.fi/api/get?name={$aprs_callsign}&what=loc&apikey={$cfg['aprs_key']}&format=json&limit=1", false, $ctx);

                if ($jsonWx) {
                    $dataWx = json_decode($jsonWx, true);
                    if (isset($dataWx['entries'][0])) {
                        $e = $dataWx['entries'][0];
                        if (isset($e['temp'])) $val_wx_temp = $e['temp'];
                        if (isset($e['humidity'])) $val_wx_hum = $e['humidity'];
                        $telemetria['wx_temp'] = isset($e['temp']) ? number_format($e['temp'], 1) . "°C" : "--";
                        $telemetria['wx_hum'] = isset($e['humidity']) ? intval($e['humidity']) . "%" : "--";
                        $telemetria['wx_press'] = isset($e['pressure']) ? number_format($e['pressure'], 1) : "--";
                        $telemetria['wx_wind'] = isset($e['wind_speed']) ? number_format($e['wind_speed'] * 3.6, 1) . " km/h" : "--";
                    }
                }

                if ($jsonLoc) {
                    $dataLoc = json_decode($jsonLoc, true);
                    if (isset($dataLoc['entries'][0])) {
                        $e = $dataLoc['entries'][0];
                        $telemetria['wx_lasttime'] = isset($e['lasttime']) ? date("d/m H:i", $e['lasttime']) : "--";
                        $telemetria['wx_alt'] = isset($e['altitude']) ? $e['altitude'] . " m" : "--";
                        $telemetria['wx_status'] = $e['status'] ?? "";
                        $comentario = $e['comment'] ?? "";

                        if (@$cfg['enable_aprs_base91'] === '1' && preg_match('/\|([!-{]{12,})\|/', $comentario, $matches)) {
                            $b91 = $matches[1];
                            $telemetria['tele_vbatt'] = number_format(((ord($b91[2])-33)*91 + (ord($b91[3])-33)) * 0.1, 1) . ' VDC';
                            $telemetria['tele_vext']  = number_format(((ord($b91[4])-33)*91 + (ord($b91[5])-33)) * 0.1, 1) . ' VDC';
                            $telemetria['tele_iext']  = number_format(((ord($b91[6])-33)*91 + (ord($b91[7])-33)) * 10 - 2000, 0) . ' mA';
                            $telemetria['tele_pext']  = number_format(((ord($b91[8])-33)*91 + (ord($b91[9])-33)) * 0.1 - 10, 1) . ' W';
                            $val_tele_temp = ((ord($b91[10])-33)*91 + (ord($b91[11])-33)) - 100;
                            $telemetria['tele_temp']  = $val_tele_temp . ' °C';
                            $comentario = trim(str_replace($matches[0], '', $comentario));
                        }

                        $telemetria['wx_comment'] = $comentario;
                        $telemetria['wx_lat'] = $e['lat'] ?? null;
                        $telemetria['wx_lng'] = $e['lng'] ?? null;
                    }
                }

                $priority = $cfg['wx_source_priority'] ?? 'wx';
                $applyTelemetry = function() use (&$resolved_temp, &$resolved_source, $val_tele_temp, $aprs_callsign) {
                    if ($val_tele_temp !== null) {
                        $resolved_temp = number_format($val_tele_temp, 1) . "°C";
                        $resolved_source = "Fuente: {$aprs_callsign}, vía aprs.fi";
                        return true;
                    }
                    return false;
                };
                $applyMainWx = function() use (&$resolved_temp, &$resolved_hum, &$resolved_source, $val_wx_temp, $val_wx_hum, $aprs_callsign) {
                    if ($val_wx_temp !== null || $val_wx_hum !== null) {
                        if ($val_wx_temp !== null) $resolved_temp = number_format($val_wx_temp, 1) . "°C";
                        if ($val_wx_hum !== null) $resolved_hum = intval($val_wx_hum) . "%";
                        $resolved_source = "Fuente: Estación Wx {$aprs_callsign}, vía aprs.fi";
                        return true;
                    }
                    return false;
                };

                $wx_success = ($priority === 'tele') ? ($applyTelemetry() || $applyMainWx()) : ($applyMainWx() || $applyTelemetry());
            }

            if (!$wx_success && @$cfg['openmeteo_enable'] === '1' && ($lat != 0 || $lng != 0)) {
                $ctx = stream_context_create(['http' => ['timeout' => 3]]);
                $om_json = @file_get_contents("https://api.open-meteo.com/v1/forecast?latitude={$lat}&longitude={$lng}&current=temperature_2m,relative_humidity_2m", false, $ctx);
                if ($om_json) {
                    $om_data = json_decode($om_json, true);
                    if (isset($om_data['current']['temperature_2m'])) {
                        $resolved_temp = number_format($om_data['current']['temperature_2m'], 1) . "°C";
                        $resolved_hum = isset($om_data['current']['relative_humidity_2m']) ? intval($om_data['current']['relative_humidity_2m']) . "%" : "--";
                        $resolved_source = "Fuente: OpenMeteo API";
                    }
                }
            }

            $telemetria['resolved_temp'] = $resolved_temp;
            $telemetria['resolved_hum'] = $resolved_hum;
            $telemetria['resolved_source'] = $resolved_source;

            $wx_parts = [];
            if ($resolved_temp !== '--') $wx_parts[] = "T:" . str_replace('°C', 'C', $resolved_temp);
            if ($resolved_hum !== '--')  $wx_parts[] = "H:" . $resolved_hum;
            $wx_str = !empty($wx_parts) ? implode(' ', $wx_parts) : "WX: --";

            if (@$cfg['enable_aprs'] === '1') {
                $grid = getMaidenhead($lat, $lng, 8);
                $call = !empty($cfg['aprs_call']) ? $cfg['aprs_call'] : $nombre_web;
                $texto = "{$call} | $grid | $fecha_str | $wx_str | $rumbo_str";

                if (!empty($cfg['aprs_call']) && !empty($cfg['aprs_pass'])) {
                    $latStr = decToAprs($lat, true);
                    $lngStr = decToAprs($lng, false);
                    $objNamePad = str_pad(substr($cfg['aprs_obj'] ?? 'WEB-CAM', 0, 9), 9, " ", STR_PAD_RIGHT);
                    $timestamp = gmdate('dHi\z');
                    $base_url = !empty($cfg['url_web']) ? rtrim($cfg['url_web'], '/') . '/' : ((isset($_SERVER['HTTPS']) ? "https://" : "http://") . ($_SERVER['HTTP_HOST'] ?? '') . "/");
                    $comentario = "{$nombre_web} | URL: {$base_url} | RSSI:{$telemetria['rssi']}dBm U:{$telemetria['uptime']}h SD:{$sd_display}";
                    $packet = "{$cfg['aprs_call']}>APRS,TCPIP*:;{$objNamePad}*{$timestamp}{$latStr}/{$lngStr}V{$comentario}";
                    $telemetria['aprs_tx'] = sendAprsPacket($cfg['aprs_call'], $cfg['aprs_pass'], $packet);
                }
            } else {
                $texto = "{$nombre_web} | $fecha_str | $wx_str | $rumbo_str";
            }

            file_put_contents(__DIR__ . '/status.json', json_encode($telemetria));

            if (!isset($cfg['enable_overlay']) || $cfg['enable_overlay'] === '1') {
                $font = file_exists(__DIR__ . '/assets/fonts/roboto.ttf') ? __DIR__ . '/assets/fonts/roboto.ttf' : __DIR__ . '/roboto.ttf';
                $fontSize = (int)($cfg['text_size'] ?? 24);
                $margenx  = (int)($cfg['text_mx'] ?? 20);
                $margeny  = (int)($cfg['text_my'] ?? 40);
                $pos_x = $margenx; $pos_y = imagesy($im) - $margeny;

                $colorSombra = imagecolorallocate($im, 0, 0, 0);
                $colorTexto  = imagecolorallocate($im, 255, 255, 0);

                if (file_exists($font)) {
                    imagettftext($im, $fontSize, 0, $pos_x + 3, $pos_y + 3, $colorSombra, $font, $texto);
                    imagettftext($im, $fontSize, 0, $pos_x - 1, $pos_y + 1, $colorSombra, $font, $texto);
                    imagettftext($im, $fontSize, 0, $pos_x, $pos_y, $colorTexto, $font, $texto);
                } else {
                    imagestring($im, 5, $pos_x, $pos_y - 20, $texto, $colorTexto);
                }
            }

            if (!is_dir(__DIR__ . '/imagenes')) mkdir(__DIR__ . '/imagenes', 0755, true);
            imagejpeg($im, __DIR__ . '/latest.jpg', 90);
            imagejpeg($im, __DIR__ . '/imagenes/' . date("Ymd_His") . ".jpg", 85);
            imagedestroy($im);

            echo "OK v1.0";
        }
    }
}
