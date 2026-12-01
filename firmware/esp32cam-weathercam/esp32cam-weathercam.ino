/*
 * =========================================================================
 * WeatherCam - ESP32-CAM Reference Firmware v1.0-esp32cam (OV2640 & OV3660)
 * =========================================================================
 * Autores: Eduardo (CA3EAP - https://3eap.cl) & Mauricio (CE3TDM)
 *
 * Características:
 *  - Auto-detección de sensor OV2640 / OV3660 (ajuste automático de orientación y color)
 *  - Auto-AP con Portal Cautivo (si no hay WiFi configurado o falla la conexión)
 *  - Opción de hardcodear credenciales WiFi para despliegue rápido
 *  - Configuración persistente en memoria NVS (Preferences)
 *  - Panel Web en puerto 80 (3 pestañas: En Vivo, Memoria SD, Configuración)
 *  - Stream de video MJPEG dedicado en puerto 81 (navegador y VLC)
 *  - Almacenamiento en microSD organizado en carpetas mensuales (/YYYYMM/)
 *  - Visor modal (Lightbox) con descarga, eliminación y vaciado por mes
 *  - Zona horaria automática mediante reglas POSIX TZ (cambio DST automático)
 *  - mDNS (http://<hostname>.local) + Actualizaciones inalámbricas (ArduinoOTA)
 *  - Envío de telemetría (RSSI, RAM libre, Uptime, espacio SD) vía headers HTTP
 *  - Disparo remoto y control de modo mediante polling al servidor
 * =========================================================================
 */

#include <WiFi.h>
#include <WebServer.h>
#include <HTTPClient.h>
#include <Preferences.h>
#include <DNSServer.h>
#include <ESPmDNS.h>
#include <ArduinoOTA.h>
#include "esp_camera.h"
#include "FS.h"
#include "SD_MMC.h"
#include "time.h"

// =========================================================================
// CONFIGURACIÓN POR DEFECTO (OPCIONAL - DEJAR VACÍO PARA USAR AUTO-AP)
// =========================================================================
#define DEFAULT_WIFI_SSID    ""                                         // Dejar vacío para iniciar Auto-AP
#define DEFAULT_WIFI_PASS    ""                                         // Contraseña de tu red WiFi
#define DEFAULT_SERVER_URL   "http://tu-servidor.com/webcam/upload.php" // URL destino de upload.php
#define DEFAULT_API_TOKEN    "CAMBIA_ESTE_TOKEN_SECRETO"                // Debe coincidir con el servidor PHP
#define DEFAULT_HOSTNAME     "esp32cam"                                 // Accesible en http://esp32cam.local
#define DEFAULT_NTP_SERVER   "pool.ntp.org"
#define DEFAULT_TZ_RULE      "CLT4CLST,M9.1.6/24,M4.1.6/24"             // Chile Continental (DST automático)
#define DEFAULT_INTERVAL_MIN 15                                         // Captura cada X min (alineado al reloj)

const char* AP_SSID = "ESP32CAM-Setup";
const char* AP_PASS = "12345678";

// =========================================================================
// PINES CÁMARA (AI THINKER ESP32-CAM - COMPATIBLE OV2640 Y OV3660)
// =========================================================================
#define PWDN_GPIO_NUM     32
#define RESET_GPIO_NUM    -1
#define XCLK_GPIO_NUM      0
#define SIOD_GPIO_NUM     26
#define SIOC_GPIO_NUM     27
#define Y9_GPIO_NUM       35
#define Y8_GPIO_NUM       34
#define Y7_GPIO_NUM       39
#define Y6_GPIO_NUM       36
#define Y5_GPIO_NUM       21
#define Y4_GPIO_NUM       19
#define Y3_GPIO_NUM       18
#define Y2_GPIO_NUM        5
#define VSYNC_GPIO_NUM    25
#define HREF_GPIO_NUM     23
#define PCLK_GPIO_NUM     22

struct Config {
  String wifiSsid;
  String wifiPass;
  String serverUrl;
  String apiToken;
  String hostname;
  String ntpServer;
  String tzRule;
  int    intervalMin;
};

Config cfg;
Preferences prefs;
DNSServer dnsServer;
WebServer server(80);
WiFiServer streamServer(81);

bool isApMode = false;
volatile bool modoConfiguracion = false;
volatile bool triggerCaptureNow = false;
bool sdMounted = false;
int  ultimoMinutoCaptura = -1;
String lastSavedPhoto = "";

void loadConfig() {
  prefs.begin("webcam", true);
  cfg.wifiSsid    = prefs.getString("ssid", DEFAULT_WIFI_SSID);
  cfg.wifiPass    = prefs.getString("pass", DEFAULT_WIFI_PASS);
  cfg.serverUrl   = prefs.getString("url", DEFAULT_SERVER_URL);
  cfg.apiToken    = prefs.getString("token", DEFAULT_API_TOKEN);
  cfg.hostname    = prefs.getString("host", DEFAULT_HOSTNAME);
  cfg.ntpServer   = prefs.getString("ntp", DEFAULT_NTP_SERVER);
  cfg.tzRule      = prefs.getString("tz", DEFAULT_TZ_RULE);
  cfg.intervalMin = prefs.getInt("intv", DEFAULT_INTERVAL_MIN);
  prefs.end();

  if (cfg.hostname.length() == 0) cfg.hostname = DEFAULT_HOSTNAME;
  if (cfg.tzRule.length() == 0) cfg.tzRule = DEFAULT_TZ_RULE;
  if (cfg.intervalMin < 1 || cfg.intervalMin > 60) cfg.intervalMin = 15;
}

void saveConfig() {
  prefs.begin("webcam", false);
  prefs.putString("ssid", cfg.wifiSsid);
  prefs.putString("pass", cfg.wifiPass);
  prefs.putString("url", cfg.serverUrl);
  prefs.putString("token", cfg.apiToken);
  prefs.putString("host", cfg.hostname);
  prefs.putString("ntp", cfg.ntpServer);
  prefs.putString("tz", cfg.tzRule);
  prefs.putInt("intv", cfg.intervalMin);
  prefs.end();
}

void setCameraResolution(framesize_t size) {
  sensor_t * s = esp_camera_sensor_get();
  if (s) s->set_framesize(s, size);
}

void initCamera() {
  camera_config_t config;
  config.ledc_channel = LEDC_CHANNEL_0;
  config.ledc_timer   = LEDC_TIMER_0;
  config.pin_d0       = Y2_GPIO_NUM;
  config.pin_d1       = Y3_GPIO_NUM;
  config.pin_d2       = Y4_GPIO_NUM;
  config.pin_d3       = Y5_GPIO_NUM;
  config.pin_d4       = Y6_GPIO_NUM;
  config.pin_d5       = Y7_GPIO_NUM;
  config.pin_d6       = Y8_GPIO_NUM;
  config.pin_d7       = Y9_GPIO_NUM;
  config.pin_xclk     = XCLK_GPIO_NUM;
  config.pin_pclk     = PCLK_GPIO_NUM;
  config.pin_vsync    = VSYNC_GPIO_NUM;
  config.pin_href     = HREF_GPIO_NUM;
  config.pin_sscb_sda = SIOD_GPIO_NUM;
  config.pin_sscb_scl = SIOC_GPIO_NUM;
  config.pin_pwdn     = PWDN_GPIO_NUM;
  config.pin_reset    = RESET_GPIO_NUM;
  config.xclk_freq_hz = 20000000; // Si con OV3660 hay errores FB-OVF, bajar a 16000000
  config.pixel_format = PIXFORMAT_JPEG;

  if (psramFound()) {
    config.frame_size   = FRAMESIZE_UXGA;
    config.jpeg_quality = 10;
    config.fb_count     = 2;
  } else {
    config.frame_size   = FRAMESIZE_SVGA;
    config.jpeg_quality = 12;
    config.fb_count     = 1;
  }

  if (esp_camera_init(&config) != ESP_OK) {
    Serial.println("❌ Error al iniciar la cámara");
    return;
  }

  sensor_t * s = esp_camera_sensor_get();
  s->set_whitebal(s, 1);
  s->set_awb_gain(s, 1);
  s->set_wb_mode(s, 0);
  s->set_exposure_ctrl(s, 1);
  s->set_aec2(s, 1);
  s->set_gain_ctrl(s, 1);

  if (s->id.PID == OV3660_PID) {
    Serial.println("📷 Sensor detectado: OV3660 (aplicando perfil de orientación y color)");
    s->set_vflip(s, 1);
    s->set_brightness(s, 1);
    s->set_saturation(s, -2);
  } else {
    Serial.printf("📷 Sensor detectado: PID 0x%02X (perfil estándar OV2640)\n", s->id.PID);
  }
}

String getCurrentMonthDir() {
  struct tm timeinfo;
  if (getLocalTime(&timeinfo)) {
    char buf[16];
    strftime(buf, sizeof(buf), "%Y%m", &timeinfo);
    return String(buf);
  }
  return "sin_fecha";
}

void findLatestPhotoOnSD() {
  if (!sdMounted) return;
  String dirPath = "/" + getCurrentMonthDir();
  if (!SD_MMC.exists(dirPath.c_str())) { lastSavedPhoto = ""; return; }
  File root = SD_MMC.open(dirPath.c_str());
  if (!root || !root.isDirectory()) return;
  String latest = "";
  int checked = 0;
  File file = root.openNextFile();
  while (file && checked < 200) {
    if (!file.isDirectory()) {
      String fname = String(file.name());
      int slash = fname.lastIndexOf('/');
      if (slash >= 0) fname = fname.substring(slash + 1);
      if ((fname.endsWith(".jpg") || fname.endsWith(".JPG")) && fname > latest) latest = fname;
    }
    file.close();
    file = root.openNextFile();
    checked++;
    yield();
  }
  root.close();
  lastSavedPhoto = (latest.length() > 0) ? (dirPath + "/" + latest) : "";
}

void initSD() {
  Serial.println("💾 Iniciando SD...");
  if (!SD_MMC.begin("/sdcard", true) || SD_MMC.cardType() == CARD_NONE) {
    Serial.println("⚠️ SD no detectada o formato incorrecto (Usar FAT32/MBR)");
    sdMounted = false;
    return;
  }
  sdMounted = true;
  Serial.println("✅ SD Montada Correctamente");
}

void initNTP() {
  Serial.println("🕒 Sincronizando hora...");
  configTzTime(cfg.tzRule.c_str(), cfg.ntpServer.c_str(), "time.google.com");
  struct tm timeinfo;
  int retry = 0;
  while (!getLocalTime(&timeinfo) && retry < 10) { Serial.print("."); delay(500); retry++; }
  if (retry < 10) Serial.println("\n✅ Hora obtenida: " + String(asctime(&timeinfo)));
  else Serial.println("\n⚠️ Fallo NTP");
}

void savePhotoToSD(camera_fb_t * fb) {
  if (!sdMounted || SD_MMC.cardType() == CARD_NONE) return;
  String dirPath = "/" + getCurrentMonthDir();
  if (!SD_MMC.exists(dirPath.c_str()) && !SD_MMC.mkdir(dirPath.c_str())) return;

  String path;
  struct tm timeinfo;
  if (getLocalTime(&timeinfo)) {
    char buf[32];
    strftime(buf, sizeof(buf), "/%Y%m%d_%H%M%S.jpg", &timeinfo);
    path = dirPath + String(buf);
  } else {
    path = dirPath + "/captura_" + String(millis()) + ".jpg";
  }

  File file = SD_MMC.open(path.c_str(), FILE_WRITE);
  if (file) {
    size_t w = file.write(fb->buf, fb->len);
    file.close();
    if (w == fb->len) { lastSavedPhoto = path; Serial.printf("💾 Guardada en SD: %s\n", path.c_str()); }
  }
}

bool uploadPhoto(camera_fb_t * fb) {
  if (isApMode || WiFi.status() != WL_CONNECTED) return false;
  WiFiClient client;
  HTTPClient http;
  http.setTimeout(15000);
  if (http.begin(client, cfg.serverUrl)) {
    http.addHeader("Content-Type", "image/jpeg");
    http.addHeader("X-Auth-Token", cfg.apiToken);
    http.addHeader("X-Tele-RSSI", String(WiFi.RSSI()));
    http.addHeader("X-Tele-Heap", String(ESP.getFreeHeap()));
    http.addHeader("X-Tele-Uptime", String(millis() / 3600000.0, 1));
    http.addHeader("X-Tele-Ver", "1.0-esp32cam");
    if (sdMounted && SD_MMC.cardType() != CARD_NONE) {
      float freeMB = (SD_MMC.totalBytes() - SD_MMC.usedBytes()) / (1024.0 * 1024.0);
      http.addHeader("X-Tele-SD", String(freeMB, 0));
    } else http.addHeader("X-Tele-SD", "ERR");
    int code = http.POST(fb->buf, fb->len);
    Serial.printf("⬆️ Upload HTTP %d\n", code);
    http.end();
    return (code >= 200 && code < 300);
  }
  return false;
}

void captureAndSend() {
  if (isApMode) return;
  if (WiFi.status() != WL_CONNECTED) { WiFi.reconnect(); delay(1000); }
  for (int i = 0; i < 20; i++) { camera_fb_t * fw = esp_camera_fb_get(); if (fw) esp_camera_fb_return(fw); }
  camera_fb_t * fb = esp_camera_fb_get();
  if (!fb) return;
  uploadPhoto(fb);
  savePhotoToSD(fb);
  esp_camera_fb_return(fb);
}

void streamTask(void *pvParameters) {
  streamServer.begin();
  Serial.println("🎥 Servidor MJPEG iniciado en puerto 81 (/stream)");
  while (true) {
    WiFiClient client = streamServer.available();
    if (client) {
      unsigned long t0 = millis();
      while (client.connected() && (millis() - t0) < 1000) {
        if (client.available()) { String line = client.readStringUntil('\n'); if (line == "\r" || line.length() == 0) break; }
        vTaskDelay(1);
      }
      if (!modoConfiguracion) {
        client.println("HTTP/1.1 503 Service Unavailable\r\nContent-Type: text/plain\r\nConnection: close\r\n\r\nActiva el Modo Video en Vivo desde el panel web.");
        client.stop();
      } else {
        client.print("HTTP/1.1 200 OK\r\nAccess-Control-Allow-Origin: *\r\nContent-Type: multipart/x-mixed-replace; boundary=frame\r\nCache-Control: no-cache\r\n\r\n");
        while (client.connected() && modoConfiguracion) {
          camera_fb_t * fb = esp_camera_fb_get();
          if (!fb) { vTaskDelay(20 / portTICK_PERIOD_MS); continue; }
          client.printf("--frame\r\nContent-Type: image/jpeg\r\nContent-Length: %u\r\n\r\n", (unsigned)fb->len);
          client.write(fb->buf, fb->len);
          client.print("\r\n");
          esp_camera_fb_return(fb);
          vTaskDelay(40 / portTICK_PERIOD_MS);
        }
        client.stop();
      }
    }
    vTaskDelay(20 / portTICK_PERIOD_MS);
  }
}

void handleRoot() {
  String ipStr = isApMode ? WiFi.softAPIP().toString() : WiFi.localIP().toString();
  struct TzOpt { const char* rule; const char* label; };
  const TzOpt tzList[] = {
    { "CLT4CLST,M9.1.6/24,M4.1.6/24",   "Chile Continental (Auto Verano/Invierno)" },
    { "<-03>3",                         "Chile Magallanes / Argentina / Uruguay (UTC-3)" },
    { "EASST5EAST,M9.1.6/22,M4.1.6/22", "Chile Isla de Pascua" },
    { "BOT4",                           "Bolivia / Venezuela / Paraguay (UTC-4)" },
    { "COT5",                           "Colombia / Perú / Ecuador (UTC-5)" },
    { "CST6",                           "México Centro (UTC-6)" },
    { "EST5EDT,M3.2.0,M11.1.0",         "EE.UU. Este (Auto DST)" },
    { "CET-1CEST,M3.5.0,M10.5.0/3",     "España Península / Europa Central (Auto DST)" },
    { "UTC0",                           "UTC / Tiempo Universal (UTC+0)" }
  };
  String tzOptions = "";
  for (size_t i = 0; i < sizeof(tzList) / sizeof(tzList[0]); i++) {
    tzOptions += "<option value='" + String(tzList[i].rule) + "'" + (cfg.tzRule == tzList[i].rule ? " selected" : "") + ">" + String(tzList[i].label) + "</option>";
  }
  String html = "<!DOCTYPE html><html lang='es'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>" + cfg.hostname + " | ESP32-CAM</title>"
                "<style>body{font-family:'Segoe UI',sans-serif;background:#121212;color:#e0e0e0;margin:0;padding:15px;}.wrap{max-width:740px;margin:0 auto;}.header{text-align:center;margin-bottom:15px;}h2{color:#00d2ff;margin:0 0 4px 0;}.tabs{display:flex;gap:6px;margin-bottom:15px;}.tab-btn{flex:1;padding:10px;background:#1e1e1e;color:#aaa;border:1px solid #333;border-radius:6px;cursor:pointer;font-weight:bold;}.tab-btn.active{background:#0d6efd;color:#fff;border-color:#0d6efd;}.tab-pane{display:none;}.tab-pane.active{display:block;}.card{background:#1e1e1e;padding:18px;border-radius:10px;border:1px solid #333;margin-bottom:15px;}.status{font-weight:bold;padding:10px;border-radius:6px;text-align:center;margin-bottom:12px;}.status.normal{background:#1b4d3e;color:#a3f7bf;}.status.config{background:#5c3c00;color:#ffd880;}button.action{padding:11px;font-size:14px;font-weight:bold;border:none;border-radius:6px;cursor:pointer;width:100%;margin-top:8px;}.btn-config{background:#ff9800;color:#000;}.btn-normal{background:#2ed573;color:#000;}.btn-blue{background:#0d6efd;color:#fff;}.btn-danger{background:#dc3545;color:#fff;}label{display:block;font-size:13px;color:#aaa;margin-top:10px;margin-bottom:4px;}input,select{width:100%;padding:9px;border-radius:5px;border:1px solid #444;background:#2b2b2b;color:#fff;box-sizing:border-box;}.row{display:flex;gap:10px;flex-wrap:wrap;}.row>div{flex:1;min-width:200px;}.preview-img{width:100%;border-radius:6px;border:1px solid #333;background:#000;display:block;margin-top:10px;}table{width:100%;border-collapse:collapse;margin-top:10px;font-size:13px;}th,td{padding:8px;border-bottom:1px solid #333;text-align:left;}.sm-btn{padding:5px 9px;border:none;border-radius:4px;cursor:pointer;font-size:12px;text-decoration:none;color:#fff;margin-right:4px;}.modal{display:none;position:fixed;z-index:999;inset:0;background:rgba(0,0,0,0.88);align-items:center;justify-content:center;padding:15px;}.modal.open{display:flex;}.modal-box{background:#1e1e1e;border:1px solid #444;border-radius:10px;max-width:900px;width:100%;padding:12px;text-align:center;}.modal-img{max-width:100%;max-height:70vh;border-radius:6px;background:#000;}.modal-bar{display:flex;justify-content:space-between;align-items:center;margin-top:10px;gap:6px;flex-wrap:wrap;}</style></head><body><div class='wrap'>"
                "<div class='header'><h2>📸 " + cfg.hostname + ".local</h2><small style='color:#888;'>IP: " + ipStr + (isApMode ? " (Auto-AP)" : "") + "</small></div>"
                "<div class='tabs'><button class='tab-btn active' onclick=\"openTab('tab-live',this)\">📷 En Vivo</button><button class='tab-btn' onclick=\"openTab('tab-sd',this);loadSD();\">💾 Memoria SD</button><button class='tab-btn' onclick=\"openTab('tab-cfg',this)\">⚙️ Configuración</button></div>"
                "<div id='tab-live' class='tab-pane active'><div class='card'>"
                + String(isApMode ? "<div class='status config'>Modo Auto-AP Activo - Configura tu WiFi en Configuración</div>" : "<div id='status-box' class='status " + String(modoConfiguracion ? "config" : "normal") + "'>" + String(modoConfiguracion ? "Estado: MODO VIDEO EN VIVO" : "Estado: MODO NORMAL (cada " + String(cfg.intervalMin) + " min)") + "</div>") +
                "<div class='row'><div><button id='btn-toggle' class='action btn-config' onclick='toggleMode(true)' style='display:" + String(modoConfiguracion ? "none" : "block") + ";'>🎥 Activar Video en Vivo</button><button id='btn-normal' class='action btn-normal' onclick='toggleMode(false)' style='display:" + String(modoConfiguracion ? "block" : "none") + ";'>▶️ Volver a Modo Normal</button></div><div><button id='btn-shot' class='action btn-blue' onclick='captureNow()'>📸 Capturar Foto Ahora</button></div></div>"
                "<div id='stream-box' style='display:" + String(modoConfiguracion ? "block" : "none") + ";'><p style='margin-bottom:4px;color:#ffd880;font-size:13px;'>🔴 Video MJPEG (VLC: <code>http://" + ipStr + ":81/stream</code>)</p><img id='stream-img' class='preview-img' src='" + String(modoConfiguracion ? "http://" + ipStr + ":81/stream" : "") + "'></div>"
                "<div id='latest-box' style='display:" + String(modoConfiguracion ? "none" : "block") + ";'><p style='margin-bottom:4px;color:#aaa;font-size:13px;'>Última captura en SD:</p><img id='latest-img' class='preview-img' src='/latest.jpg?t=" + String(millis()) + "'></div></div></div>"
                "<div id='tab-sd' class='tab-pane'><div class='card'><div style='display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px;'><span id='sd-info' style='font-size:13px;color:#00d2ff;'>Cargando SD...</span><div style='display:flex;gap:6px;align-items:center;'><select id='sd-dir' style='width:auto;padding:5px;' onchange='loadSD(this.value)'></select><button class='sm-btn' style='background:#0d6efd;' onclick='loadSD(curDir)'>🔄</button><button class='sm-btn' style='background:#dc3545;' onclick='clearSD()'>🗑️ Vaciar Mes</button></div></div><table><thead><tr><th>Archivo</th><th>Tamaño</th><th>Acciones</th></tr></thead><tbody id='sd-list'><tr><td colspan='3'>Cargando...</td></tr></tbody></table></div></div>"
                "<div id='tab-cfg' class='tab-pane'><div class='card'><form method='POST' action='/save'>"
                "<div class='row'><div><label>Red WiFi (SSID)</label><input type='text' name='ssid' value='" + cfg.wifiSsid + "' required></div><div><label>Contraseña WiFi</label><input type='password' name='pass' placeholder='••••••••'></div></div>"
                "<label>URL del Servidor (upload.php)</label><input type='url' name='url' value='" + cfg.serverUrl + "' required>"
                "<div class='row'><div><label>API Token</label><input type='text' name='token' value='" + cfg.apiToken + "' required></div><div><label>Hostname mDNS (.local)</label><input type='text' name='host' value='" + cfg.hostname + "' required></div></div>"
                "<label>Zona Horaria</label><select name='tz'>" + tzOptions + "</select>"
                "<div class='row'><div><label>Servidor NTP</label><input type='text' name='ntp' value='" + cfg.ntpServer + "'></div><div><label>Intervalo (min)</label><input type='number' name='intv' min='1' max='60' value='" + String(cfg.intervalMin) + "'></div></div>"
                "<button type='submit' class='action btn-blue' style='margin-top:15px;'>💾 Guardar y Reiniciar</button></form><button class='action btn-danger' onclick=\"if(confirm('¿Resetear?')) location.href='/reset';\">🗑️ Resetear Configuración</button></div></div></div>"
                "<div id='sdModal' class='modal' onclick=\"if(event.target===this)closeModal()\"><div class='modal-box'><div style='display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;'><strong id='m-title' style='color:#00d2ff;'></strong><button class='sm-btn' style='background:#444;' onclick='closeModal()'>✖</button></div><img id='m-img' class='modal-img' src=''><div class='modal-bar'><div><button class='sm-btn' style='background:#333;' onclick='navModal(-1)'>⬅</button><button class='sm-btn' style='background:#333;' onclick='navModal(1)'>➡</button></div><div><a id='m-dl' class='sm-btn' style='background:#198754;' href='#'>⬇️</a><button class='sm-btn' style='background:#dc3545;' onclick='delCurrentModal()'>🗑️</button></div></div></div></div>"
                "<script>let sdFiles=[],curIdx=-1,curDir='';function openTab(id,btn){document.querySelectorAll('.tab-pane').forEach(p=>p.classList.remove('active'));document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));document.getElementById(id).classList.add('active');btn.classList.add('active');}"
                "function toggleMode(state){const s=document.getElementById('status-box'),bc=document.getElementById('btn-toggle'),bn=document.getElementById('btn-normal'),sb=document.getElementById('stream-box'),lb=document.getElementById('latest-box'),img=document.getElementById('stream-img');if(!state)img.src='';fetch('/mode?state='+(state?'1':'0')).then(()=>{if(state){if(s){s.className='status config';s.innerHTML='Estado: MODO VIDEO EN VIVO';}bc.style.display='none';bn.style.display='block';sb.style.display='block';lb.style.display='none';img.src='http://'+location.hostname+':81/stream?t='+Date.now();}else{if(s){s.className='status normal';s.innerHTML='Estado: MODO NORMAL';}bc.style.display='block';bn.style.display='none';sb.style.display='none';lb.style.display='block';document.getElementById('latest-img').src='/latest.jpg?t='+Date.now();}});}"
                "function captureNow(){const b=document.getElementById('btn-shot');b.disabled=true;b.innerText='⏳ Capturando...';fetch('/capture').then(r=>{if(!r.ok)alert('Desactiva el modo video primero');else setTimeout(()=>{document.getElementById('latest-img').src='/latest.jpg?t='+Date.now();},3500);}).finally(()=>{setTimeout(()=>{b.disabled=false;b.innerText='📸 Capturar Foto Ahora';},3500);});}"
                "function loadSD(dir){fetch('/sd/list'+(dir?'?dir='+encodeURIComponent(dir):'')).then(r=>r.json()).then(d=>{const info=document.getElementById('sd-info'),tb=document.getElementById('sd-list'),sel=document.getElementById('sd-dir');if(!d.mounted){info.innerText='❌ Sin SD';tb.innerHTML='<tr><td colspan=3>Sin SD</td></tr>';return;}curDir=d.currentDir;const dirs=d.dirs.sort().reverse();if(!dirs.includes(curDir))dirs.unshift(curDir);sel.innerHTML=dirs.map(m=>`<option value='${m}' ${m===curDir?'selected':''}>📁 ${m}</option>`).join('');sdFiles=d.files.sort((a,b)=>b.name.localeCompare(a.name));info.innerText=`SD: ${d.usedMB}/${d.totalMB} MB (${sdFiles.length} en /${curDir})`;tb.innerHTML=sdFiles.length?sdFiles.map((f,i)=>`<tr><td style='cursor:pointer;color:#6ea8fe;' onclick='openModal(${i})'>${f.name}</td><td>${(f.size/1024).toFixed(1)} KB</td><td><button class='sm-btn' style='background:#0d6efd;' onclick='openModal(${i})'>👁️</button><a class='sm-btn' style='background:#198754;' href='/sd/file?dir=${encodeURIComponent(curDir)}&name=${encodeURIComponent(f.name)}&dl=1'>⬇️</a><button class='sm-btn' style='background:#dc3545;' onclick=\"delSD('${f.name}')\">🗑️</button></td></tr>`).join(''):'<tr><td colspan=3>Vacío</td></tr>';});}"
                "function openModal(i){if(i<0||i>=sdFiles.length)return;curIdx=i;const n=sdFiles[i].name,b='/sd/file?dir='+encodeURIComponent(curDir)+'&name='+encodeURIComponent(n);document.getElementById('m-title').innerText=curDir+'/'+n;document.getElementById('m-img').src=b;document.getElementById('m-dl').href=b+'&dl=1';document.getElementById('sdModal').classList.add('open');}"
                "function closeModal(){document.getElementById('sdModal').classList.remove('open');document.getElementById('m-img').src='';}function navModal(d){openModal(curIdx+d);}function delCurrentModal(){const n=sdFiles[curIdx].name;if(confirm('¿Eliminar?'))fetch('/sd/delete?dir='+encodeURIComponent(curDir)+'&name='+encodeURIComponent(n)).then(()=>{closeModal();loadSD(curDir);});}"
                "function delSD(n){if(confirm('¿Eliminar?'))fetch('/sd/delete?dir='+encodeURIComponent(curDir)+'&name='+encodeURIComponent(n)).then(()=>loadSD(curDir));}function clearSD(){if(confirm('¿Vaciar /'+curDir+'?'))fetch('/sd/clear?dir='+encodeURIComponent(curDir)).then(()=>loadSD(curDir));}</script></body></html>";
  server.send(200, "text/html", html);
}

void handleMode() {
  if (server.hasArg("state")) {
    modoConfiguracion = (server.arg("state") == "1");
    setCameraResolution(modoConfiguracion ? FRAMESIZE_VGA : (psramFound() ? FRAMESIZE_UXGA : FRAMESIZE_SVGA));
    if (!modoConfiguracion) { struct tm ti; if (getLocalTime(&ti)) ultimoMinutoCaptura = ti.tm_min; }
  }
  server.send(200, "text/plain", "OK");
}
void handleCapture() { if (modoConfiguracion) { server.send(400, "text/plain", "ERR"); return; } triggerCaptureNow = true; server.send(200, "text/plain", "OK"); }
void handleLatest() {
  if (lastSavedPhoto.length() == 0) findLatestPhotoOnSD();
  if (!sdMounted || lastSavedPhoto.length() == 0 || !SD_MMC.exists(lastSavedPhoto.c_str())) { server.send(404, "text/plain", "Sin imagen"); return; }
  File f = SD_MMC.open(lastSavedPhoto.c_str(), FILE_READ); server.streamFile(f, "image/jpeg"); f.close();
}
void handleSdList() {
  if (!sdMounted) { server.send(200, "application/json", "{\"mounted\":false,\"dirs\":[],\"files\":[]}"); return; }
  uint64_t totalMB = SD_MMC.totalBytes() / (1024ULL * 1024ULL), usedMB = SD_MMC.usedBytes() / (1024ULL * 1024ULL);
  String targetDir = (server.hasArg("dir") && server.arg("dir").length() > 0) ? server.arg("dir") : getCurrentMonthDir();
  if (targetDir.indexOf("..") >= 0 || targetDir.indexOf('/') >= 0) targetDir = getCurrentMonthDir();
  String dirsJson = "["; bool fd = true;
  File root = SD_MMC.open("/");
  if (root && root.isDirectory()) {
    File e = root.openNextFile();
    while (e) {
      if (e.isDirectory()) {
        String dn = String(e.name()); int sl = dn.lastIndexOf('/'); if (sl >= 0) dn = dn.substring(sl + 1);
        if (dn.length() > 0 && !dn.startsWith(".") && dn != "System Volume Information") { if (!fd) dirsJson += ","; dirsJson += "\"" + dn + "\""; fd = false; }
      }
      e.close(); e = root.openNextFile();
    }
    root.close();
  }
  dirsJson += "]";
  String json = "{\"mounted\":true,\"totalMB\":" + String((unsigned long)totalMB) + ",\"usedMB\":" + String((unsigned long)usedMB) + ",\"currentDir\":\"" + targetDir + "\",\"dirs\":" + dirsJson + ",\"files\":[";
  String dirPath = "/" + targetDir;
  if (SD_MMC.exists(dirPath.c_str())) {
    File dir = SD_MMC.open(dirPath.c_str()); bool first = true; int count = 0;
    if (dir && dir.isDirectory()) {
      File file = dir.openNextFile();
      while (file && count < 100) {
        if (!file.isDirectory()) {
          String fn = String(file.name()); int sl = fn.lastIndexOf('/'); if (sl >= 0) fn = fn.substring(sl + 1);
          if (fn.endsWith(".jpg") || fn.endsWith(".JPG")) { if (!first) json += ","; json += "{\"name\":\"" + fn + "\",\"size\":" + String((unsigned long)file.size()) + "}"; first = false; count++; }
        }
        file.close(); file = dir.openNextFile();
      }
      dir.close();
    }
  }
  json += "]}";
  server.send(200, "application/json", json);
}
void handleSdFile() {
  if (!sdMounted || !server.hasArg("name") || !server.hasArg("dir")) { server.send(404, "text/plain", "404"); return; }
  String d = server.arg("dir"), n = server.arg("name");
  if (d.indexOf("..") >= 0 || d.indexOf('/') >= 0 || n.indexOf("..") >= 0 || n.indexOf('/') >= 0) { server.send(403, "text/plain", "403"); return; }
  String p = "/" + d + "/" + n;
  if (!SD_MMC.exists(p.c_str())) { server.send(404, "text/plain", "404"); return; }
  File f = SD_MMC.open(p.c_str(), FILE_READ);
  if (server.hasArg("dl") && server.arg("dl") == "1") server.sendHeader("Content-Disposition", "attachment; filename=\"" + n + "\"");
  server.streamFile(f, "image/jpeg"); f.close();
}
void handleSdDelete() {
  if (!sdMounted || !server.hasArg("name") || !server.hasArg("dir")) { server.send(400, "text/plain", "ERR"); return; }
  String d = server.arg("dir"), n = server.arg("name");
  if (d.indexOf("..") >= 0 || d.indexOf('/') >= 0 || n.indexOf("..") >= 0 || n.indexOf('/') >= 0) { server.send(403, "text/plain", "ERR"); return; }
  bool ok = SD_MMC.remove(("/" + d + "/" + n).c_str());
  if (ok) findLatestPhotoOnSD();
  server.send(200, "text/plain", ok ? "OK" : "ERR");
}
void handleSdClear() {
  if (!sdMounted || !server.hasArg("dir")) { server.send(400, "text/plain", "ERR"); return; }
  String d = server.arg("dir");
  if (d.indexOf("..") >= 0 || d.indexOf('/') >= 0) { server.send(403, "text/plain", "ERR"); return; }
  String dp = "/" + d;
  if (SD_MMC.exists(dp.c_str())) {
    File dir = SD_MMC.open(dp.c_str());
    if (dir && dir.isDirectory()) {
      File f = dir.openNextFile();
      while (f) {
        if (!f.isDirectory()) { String fn = String(f.name()); int sl = fn.lastIndexOf('/'); if (sl >= 0) fn = fn.substring(sl + 1); f.close(); if (fn.endsWith(".jpg") || fn.endsWith(".JPG")) SD_MMC.remove((dp + "/" + fn).c_str()); }
        else f.close();
        f = dir.openNextFile(); yield();
      }
      dir.close();
    }
  }
  findLatestPhotoOnSD();
  server.send(200, "text/plain", "OK");
}
void handleSave() {
  if (server.hasArg("ssid") && server.arg("ssid").length() > 0) cfg.wifiSsid = server.arg("ssid");
  if (server.hasArg("pass") && server.arg("pass").length() > 0) cfg.wifiPass = server.arg("pass");
  if (server.hasArg("url")  && server.arg("url").length()  > 0) cfg.serverUrl = server.arg("url");
  if (server.hasArg("token")&& server.arg("token").length()> 0) cfg.apiToken = server.arg("token");
  if (server.hasArg("host") && server.arg("host").length() > 0) cfg.hostname = server.arg("host");
  if (server.hasArg("tz")   && server.arg("tz").length()   > 0) cfg.tzRule = server.arg("tz");
  if (server.hasArg("ntp")  && server.arg("ntp").length()  > 0) cfg.ntpServer = server.arg("ntp");
  if (server.hasArg("intv")) cfg.intervalMin = server.arg("intv").toInt();
  saveConfig();
  server.send(200, "text/html", "<html><body style='background:#121212;color:#fff;font-family:sans-serif;text-align:center;padding:40px;'><h2>✅ Guardado</h2><p>Reiniciando...</p></body></html>");
  delay(1500); ESP.restart();
}
void handleReset() { prefs.begin("webcam", false); prefs.clear(); prefs.end(); server.send(200, "text/plain", "OK"); delay(1000); ESP.restart(); }

void startWebServers() {
  server.on("/", HTTP_GET, handleRoot); server.on("/mode", HTTP_GET, handleMode); server.on("/capture", HTTP_GET, handleCapture);
  server.on("/latest.jpg", HTTP_GET, handleLatest); server.on("/sd/list", HTTP_GET, handleSdList); server.on("/sd/file", HTTP_GET, handleSdFile);
  server.on("/sd/delete", HTTP_GET, handleSdDelete); server.on("/sd/clear", HTTP_GET, handleSdClear); server.on("/save", HTTP_POST, handleSave);
  server.on("/reset", HTTP_GET, handleReset); server.onNotFound(handleRoot); server.begin();
  xTaskCreatePinnedToCore(streamTask, "mjpegStream", 8192, NULL, 1, NULL, 0);
}

void startAutoAP() { isApMode = true; WiFi.mode(WIFI_AP); WiFi.softAP(AP_SSID, AP_PASS); delay(200); dnsServer.start(53, "*", WiFi.softAPIP()); }
bool connectWiFi() {
  if (cfg.wifiSsid.length() == 0) return false;
  WiFi.mode(WIFI_STA); WiFi.setHostname(cfg.hostname.c_str()); WiFi.begin(cfg.wifiSsid.c_str(), cfg.wifiPass.c_str());
  unsigned long t0 = millis();
  while (WiFi.status() != WL_CONNECTED && (millis() - t0) < 15000) delay(500);
  return (WiFi.status() == WL_CONNECTED);
}
void setupOTAandMDNS() { ArduinoOTA.setHostname(cfg.hostname.c_str()); ArduinoOTA.begin(); MDNS.addService("http", "tcp", 80); }
void checkRemoteCommand() {
  if (isApMode || WiFi.status() != WL_CONNECTED) return;
  HTTPClient http; http.begin(cfg.serverUrl + "?action=check"); http.addHeader("X-Auth-Token", cfg.apiToken);
  if (http.GET() > 0) {
    String p = http.getString(); p.trim();
    if (p == "SHOOT") captureAndSend();
    else if (p == "CONFIG_ON" && !modoConfiguracion) { modoConfiguracion = true; setCameraResolution(FRAMESIZE_VGA); }
    else if (p == "CONFIG_OFF" && modoConfiguracion) { modoConfiguracion = false; setCameraResolution(psramFound() ? FRAMESIZE_UXGA : FRAMESIZE_SVGA); }
  }
  http.end();
}

void setup() {
  Serial.begin(115200); delay(1000);
  pinMode(33, OUTPUT); digitalWrite(33, HIGH); pinMode(4, OUTPUT); digitalWrite(4, LOW);
  loadConfig();
  if (connectWiFi()) {
    setupOTAandMDNS(); initNTP(); initSD(); initCamera(); startWebServers();
    captureAndSend();
    struct tm ti; if (getLocalTime(&ti)) ultimoMinutoCaptura = ti.tm_min;
  } else { initSD(); initCamera(); startAutoAP(); startWebServers(); }
}

void loop() {
  if (isApMode) { dnsServer.processNextRequest(); server.handleClient(); delay(5); return; }
  ArduinoOTA.handle(); server.handleClient();
  if (!modoConfiguracion) {
    if (triggerCaptureNow) { triggerCaptureNow = false; captureAndSend(); }
    unsigned long now = millis();
    static unsigned long lc = 0; if (now - lc >= 60000) { lc = now; checkRemoteCommand(); }
    static unsigned long lt = 0; if (now - lt >= 1000) {
      lt = now; struct tm ti;
      if (getLocalTime(&ti) && ti.tm_min % cfg.intervalMin == 0 && ti.tm_min != ultimoMinutoCaptura) {
        captureAndSend(); ultimoMinutoCaptura = ti.tm_min;
      }
    }
  }
}
