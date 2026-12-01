<?php
// auth.php - Helpers de sesión, BD, FFmpeg y Almacenamiento
session_start();

function check_auth() {
    if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
        header("Location: login.php");
        exit;
    }
}

function get_db() {
    $db = new PDO("sqlite:" . __DIR__ . "/database.sqlite");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $db;
}

function check_ffmpeg() {
    if (!function_exists('exec')) return false;
    $disabled = explode(',', (string)ini_get('disable_functions'));
    if (in_array('exec', array_map('trim', $disabled))) return false;
    $out = [];
    $ret = 1;
    @exec('ffmpeg -version 2>&1', $out, $ret);
    return ($ret === 0);
}

function get_dir_size($dir) {
    $size = 0;
    if (!is_dir($dir)) return 0;
    foreach (glob(rtrim($dir, '/') . '/*') ?: [] as $f) {
        if (is_file($f)) $size += filesize($f);
    }
    return $size;
}
