# *WeatherCam* - Webcams ligeras basadas en ESP32

Sistema modular y portable de cámara meteorológica/paisajística autónoma compuesto por un **portal web ligero en PHP 8 + SQLite** y un **firmware de referencia para ESP32-CAM (AI-Thinker)**.

---

## Autores y Créditos

* **[Eduardo CA3EAP](https://3eap.cl)** — Arquitectura, desarrollo código base firmware, plataforma web.
* **[Mauricio CE3TDM](https://www.qrz.com/db/CE3TDM)** — Idea original, desarrollo firmware e implementación de webcam en alta montaña.

---

## Guía de Funcionalidades

### 1. Portal Público (`index.php`)

* **Vista actual y estado en vivo:** Muestra la última captura recibida con auto-refresco sincronizado al intervalo configurado. Si la cámara deja de reportar por más del tiempo definido, activa automáticamente un **banner de estado offline** y muestra la última imagen diurna disponible.
* **Hitos interactivos (*"¿Qué estoy viendo?"*):** Botón superpuesto que revela etiquetas sobre cerros, sectores o puntos de referencia, junto con tooltips explicativos de la barra de telemetría.
* **Clima y minihistorial:** Panel lateral con temperatura y humedad (vía **OpenMeteo** o **APRS.fi**) y las últimas 6 capturas rápidas.
* **Galería e histórico:** Pestaña de imágenes con visor modal a pantalla completa, navegación por flechas (botones y teclado), botón para **copiar enlace directo** (`?view=...`) y selector de días anteriores (cuando el histórico está activo).
* **Timelapses / Archivo diario:** Calendario organizado por año y mes para reproducir los videos diarios en `.mp4` (si el servidor tiene FFmpeg) o descargar los paquetes `.zip` (en modo Archivo).

<!-- Sugerencia de captura: Vista principal del portal público con el botón de hitos activo -->
![Portal Público WeatherCam](docs/img/portal-publico.png)

---

### 2. Panel de Administración (`admin.php`)

#### Monitor y Telemetría
* Vista en vivo, últimas 4 capturas y botón de **Forzar captura** (disparo remoto).
* Diagnóstico meteorológico, **Telemetría ESP32** (señal WiFi RSSI, RAM libre, Uptime, espacio libre en microSD, estado de transmisión APRS-IS y versión de firmware) y tarjeta de **Almacenamiento en Servidor** con barra de uso respecto a la cuota definida.

<!-- Sugerencia de captura: Pestaña Monitor mostrando la imagen, telemetría ESP32 y almacenamiento -->
![Monitor Admin](docs/img/admin-monitor.png)

#### Gestión de Imágenes y Timelapses / Archivo
* **Imágenes:** Selector por fecha para recorrer todo el histórico almacenado, casillas de selección múltiple, **eliminación masiva** y vaciado completo del día.
* **Timelapses / Archivo:** Calendario mensual con visor/descarga, botón para **vaciar un mes completo** y botón para ejecutar la limpieza de cuota sin esperar al cron diario.

<!-- Sugerencia de captura: Pestaña Imágenes con el selector de fecha y controles de eliminación masiva -->
![Gestión de Imágenes](docs/img/admin-imagenes.png)

#### Estadísticas
* Contadores generales (visitas totales con offset, archivos guardados y cadencia promedio del día).
* Gráficos interactivos (Chart.js): tráfico de los últimos 7 días, dispersión horaria de capturas, top orígenes, sistemas operativos y navegadores.

<!-- Sugerencia de captura: Pestaña Estadísticas con los gráficos cargados -->
![Estadísticas](docs/img/admin-estadisticas.png)

#### Configuración y Editor Visual de Hitos
* **Website y Operación:** Nombre, logotipo, zona horaria, token ESP32, intervalo de captura, ventana diurna y FPS del timelapse.
* **Almacenamiento y FFmpeg:** Activación de histórico, retención en días/meses, **cuota personalizada en MB/GB y % del disco**, e insignia de estado de FFmpeg con botón de re-verificación.
* **Imagen y Texto:** Recorte automático 16:9 (cielo/centro/suelo) y texto superpuesto con **vista previa en vivo**.
* **Integraciones (APRS / OpenMeteo):** Baliza APRS-IS con *fallback* automático (`TCP:14580` → `HTTP:8080`), decodificador opcional de telemetría Base91 (CH1–CH5) y soporte independiente para OpenMeteo.
* **Ubicación y Hitos (Drag & Drop):** Mapa interactivo (Leaflet) con geocodificación inversa y editor visual sobre la última foto para crear hitos con doble clic y arrastrarlos a su posición exacta.

<!-- Sugerencia de captura: Pestaña Configuración y/o Editor Visual de Hitos -->
![Configuración y Hitos](docs/img/admin-config.png)

---

### 3. Panel Local de la ESP32-CAM (`http://esp32cam.local`)

* **En Vivo:** Alterna entre Modo Normal (capturas programadas) y **Video en Vivo MJPEG** (puerto 81, accesible desde el navegador o VLC), además de permitir capturas manuales inmediatas.
* **Memoria SD:** Explorador organizado por **carpetas mensuales (`/YYYYMM/`)** con visor modal, descarga individual, eliminación y vaciado de mes.
* **Configuración:** Portal web persistente en NVS (y Auto-AP `ESP32CAM-Setup` si falla el WiFi) para ajustar red, URL de `upload.php`, Token, Hostname mDNS, Zona Horaria POSIX e intervalo.

<!-- Sugerencia de captura: Panel local de la ESP32-CAM (En Vivo o Memoria SD) -->
![Panel Local ESP32-CAM](docs/img/esp32-panel.png)

---

## Estructura de Archivos

```text
weathercam/
├── README.md
├── LICENSE
├── .gitignore
├── firmware/
│   └── esp32cam-weathercam/
│       └── esp32cam-weathercam.ino   # Firmware de referencia (OV2640 / OV3660)
└── web/
    ├── .htaccess                     # Protege database.sqlite, status.json y shoot.cmd
    ├── index.php                     # Portal público (Vista en vivo, Hitos, Galería, Timelapses/Archivo)
    ├── admin.php                     # Panel admin (Monitor, Almacenamiento, Estadísticas, Configuración)
    ├── admin.js                      # Visor modal, Leaflet, Chart.js, Cuota dual y Editor de Hitos
    ├── upload.php                    # Endpoint receptor + Overlay + OpenMeteo / APRS-IS (TCP & HTTP:8080)
    ├── cron.php                      # Generador diario de MP4/ZIP + Retención + Control de cuota
    ├── install.php                   # Instalador web inicial
    ├── auth.php / login.php / logout.php / tracker.php
    ├── assets/fonts/                 # Colocar aquí roboto.ttf para el overlay TrueType
    ├── imagenes/                     # Capturas diarias
    └── timelapse/                    # Timelapses MP4 o respaldos ZIP diarios
```

---

## Parte 1: Portal Web PHP (`web/`)

### Requisitos del Servidor
* **PHP 8.0+** con extensiones `pdo_sqlite`, `gd`, `curl`, `zip`.
* **Permisos de escritura** en la carpeta `web/`.
* *(Opcional)* **FFmpeg** para compilar timelapses `.mp4`. Si el servidor no dispone de FFmpeg, WeatherCam lo detecta automáticamente, cambia el menú de *Timelapses* a *Archivo* y genera paquetes `.zip` diarios.

### Instalación
1. Sube el contenido de `web/` a tu servidor (ej. `/public_html/webcam/`).
2. *(Opcional)* Coloca `roboto.ttf` en `web/assets/fonts/roboto.ttf`.
3. Abre `https://tu-dominio.com/webcam/install.php`, completa los datos y **copia el Token ESP32**.
4. **Elimina `install.php`** al terminar y verifica que `database.sqlite` devuelva `403 Forbidden`.
5. Configura el Cron Job diario a las `00:10`:
   ```bash
   10 0 * * * /usr/bin/php /ruta/absoluta/a/web/cron.php >/dev/null 2>&1
   ```

### API de Recepción (`upload.php`) para Clientes Alternativos
Cualquier dispositivo (ESP32, Raspberry Pi, script puente) puede enviar imágenes haciendo `HTTP POST` con el cuerpo binario JPEG y estos headers:
* `X-Auth-Token`: Token configurado en `admin.php` *(obligatorio)*.
* `Content-Type`: `image/jpeg`.
* `X-Tele-RSSI`, `X-Tele-Heap`, `X-Tele-Uptime`, `X-Tele-SD`, `X-Tele-Ver` *(opcionales, para telemetría)*.

---

## Parte 2: Firmware de Referencia ESP32-CAM (`firmware/`)

El sketch `esp32cam-weathercam.ino` es un cliente de referencia modificable para placas **AI-Thinker ESP32-CAM** (con auto-detección de sensores **OV2640** y **OV3660**):
* **Auto-AP (`ESP32CAM-Setup` / `12345678`)** con portal cautivo y guardado en memoria NVS.
* **Puerto 80:** Panel web de 3 pestañas (*En Vivo*, *Memoria SD* por carpetas `/YYYYMM/` con Lightbox, *Configuración*).
* **Puerto 81:** Stream MJPEG dedicado (`/stream`) compatible con navegadores y VLC.
* **mDNS + OTA:** Accesible en `http://esp32cam.local` y actualizable vía ArduinoOTA.

---

## Roadmap
* **v1.1:** Soporte para cámaras IP (MJPEG / RTSP) mediante cliente puente liviano (`clients/rtsp-bridge/`).
* **Independizar el firmware:** Implementar un repositorio independiente para el desarrollo colectivo del firmware, pensando en distintas variantes de placas, cámaras y conexiones, además de considerar escenarios de instalación donde se requiera gestión energética para optimización de baterías solares y otras situaciones afines.
