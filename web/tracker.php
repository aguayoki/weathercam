<?php
// tracker.php - Analítica ligera basada en sesiones de 30 min
function registrar_visita($db) {
    $tiempo_sesion = 1800;
    if (isset($_COOKIE['visita_activa'])) {
        setcookie('visita_activa', '1', time() + $tiempo_sesion, '/');
        return;
    }
    try {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $ip_real = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $ip_hash = hash('sha256', $ip_real . date('Y-m-d'));
        $fecha = date("Y-m-d H:i:s");

        $raw_referer = $_SERVER['HTTP_REFERER'] ?? '';
        $referrer = 'Directo / Manual';
        if (!empty($raw_referer)) {
            $parsed_url = parse_url($raw_referer);
            if (isset($parsed_url['host'])) {
                $referrer = preg_replace('/^www\./', '', strtolower($parsed_url['host']));
                if ($referrer === ($_SERVER['HTTP_HOST'] ?? '')) return;
            }
        }

        $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
        $os = 'Otro';
        if (strpos($ua, 'windows') !== false) $os = 'Windows';
        elseif (strpos($ua, 'android') !== false) $os = 'Android';
        elseif (strpos($ua, 'iphone') !== false || strpos($ua, 'ipad') !== false) $os = 'iOS';
        elseif (strpos($ua, 'mac') !== false) $os = 'Mac';
        elseif (strpos($ua, 'linux') !== false) $os = 'Linux';

        $browser = "Otro";
        if (preg_match('/opr\/|opera\//i', $ua)) $browser = "Opera";
        elseif (preg_match('/edg\/|edge\//i', $ua)) $browser = "Edge";
        elseif (preg_match('/samsungbrowser\//i', $ua)) $browser = "Samsung Int.";
        elseif (preg_match('/firefox\/|fxios\//i', $ua)) $browser = "Firefox";
        elseif (preg_match('/chrome\/|crios\//i', $ua)) $browser = "Chrome";
        elseif (preg_match('/safari\//i', $ua) && !preg_match('/chrome\/|crios\//i', $ua)) $browser = "Safari";
        elseif (preg_match('/trident\/|msie/i', $ua)) $browser = "IE";

        $stmt = $db->prepare("INSERT INTO visitas (ip_hash, referrer, os, browser, fecha) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$ip_hash, $referrer, $os, $browser, $fecha]);
        setcookie('visita_activa', '1', time() + $tiempo_sesion, '/');
    } catch (Exception $e) {}
}
