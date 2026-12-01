// admin.js - WeatherCam Admin Panel (Sanitized V2.4)

const viewerModalEl = document.getElementById('viewerModal');
const viewerBody = document.getElementById('viewerBody');
const viewerTitle = document.getElementById('viewerTitle');

let currentMediaUrl = '';
let currentMediaType = '';
let galleryImages = [];
let currentGalleryIndex = -1;
let viewerModalInstance = null;

function setDeleteTarget(url, type) {
    currentMediaUrl = url;
    currentMediaType = type;
}

function openViewer(url, type, title) {
    if (typeof currentShareUrl !== 'undefined') currentShareUrl = url;

    const vTitle = document.getElementById('viewerTitle');
    const vBody = document.getElementById('viewerBody');
    const vModalEl = document.getElementById('viewerModal');

    vTitle.innerText = title;
    vBody.innerHTML = '<div class="spinner-border text-primary my-5"></div>';

    const btnShare = document.getElementById('btnShareMedia');
    if (btnShare) btnShare.style.display = url.includes('latest.jpg') ? 'none' : 'inline-block';

    const btnDel = document.getElementById('btnDeleteMedia');
    if (btnDel) {
        const canDelete = !url.includes('latest.jpg') && (type === 'image' || type === 'video' || type === 'zip');
        btnDel.style.display = canDelete ? 'inline-block' : 'none';
        setDeleteTarget(canDelete ? url : '', canDelete ? type : '');
    }

    if (type === 'image') {
        if (!url.includes('latest.jpg')) {
            const allThumbs = Array.from(document.querySelectorAll('img[onclick*="openViewer"]')).filter(img => !img.src.includes('latest.jpg'));
            const uniqueUrls = new Set();
            galleryImages = [];

            allThumbs.forEach(img => {
                const match = img.getAttribute('onclick').match(/openViewer\(['"]([^'"]+)['"]\s*,\s*['"]image['"]\s*,\s*['"]([^'"]+)['"]/);
                if (match && !uniqueUrls.has(match[1])) {
                    uniqueUrls.add(match[1]);
                    galleryImages.push({ url: match[1], title: match[2] });
                }
            });

            const targetFilename = url.split('/').pop();
            currentGalleryIndex = galleryImages.findIndex(img => img.url.split('/').pop() === targetFilename);
        } else {
            currentGalleryIndex = -1;
            galleryImages = [];
        }

        const img = new Image();
        img.src = url;
        img.className = "img-fluid";
        img.style.maxHeight = "85vh";
        img.style.objectFit = "contain";

        img.onload = () => {
            vBody.innerHTML = '';
            vBody.appendChild(img);

            if (currentGalleryIndex > 0) {
                vBody.innerHTML += `<button class="btn btn-dark position-absolute top-50 start-0 translate-middle-y ms-2 ms-md-4 shadow border-secondary rounded-circle" onclick="navigateGallery(-1)" style="z-index: 1055; background: rgba(0,0,0,0.6); width: 45px; height: 45px;"><i class="fas fa-chevron-left"></i></button>`;
            }
            if (currentGalleryIndex !== -1 && currentGalleryIndex < galleryImages.length - 1) {
                vBody.innerHTML += `<button class="btn btn-dark position-absolute top-50 end-0 translate-middle-y me-2 me-md-4 shadow border-secondary rounded-circle" onclick="navigateGallery(1)" style="z-index: 1055; background: rgba(0,0,0,0.6); width: 45px; height: 45px;"><i class="fas fa-chevron-right"></i></button>`;
            }
        };
    } else if (type === 'zip') { currentGalleryIndex = -1; vBody.innerHTML = `<div class='p-5 text-center'><i class='fas fa-file-archive fa-4x text-warning mb-3'></i><br><a href='${url}' class='btn btn-primary'><i class='fas fa-download me-2'></i>Descargar ZIP</a></div>`; } else if (type === 'video') {
        currentGalleryIndex = -1;
        vBody.innerHTML = `<video src="${url}" controls autoplay class="w-100" style="max-height: 85vh; outline:none; background:#000;"></video>`;
    }

    if (!viewerModalInstance) viewerModalInstance = new bootstrap.Modal(vModalEl);
    viewerModalInstance.show();
}

function navigateGallery(direction) {
    if (currentGalleryIndex === -1 || galleryImages.length <= 1) return;
    let newIndex = currentGalleryIndex + direction;
    if (newIndex >= 0 && newIndex < galleryImages.length) {
        const nextImg = galleryImages[newIndex];
        openViewer(nextImg.url, 'image', nextImg.title);
    }
}

if (!window.galleryKeydownListenerAdded) {
    document.addEventListener('keydown', (e) => {
        const vModalEl = document.getElementById('viewerModal');
        if (vModalEl && vModalEl.classList.contains('show') && currentGalleryIndex !== -1) {
            if (e.key === 'ArrowLeft') navigateGallery(-1);
            if (e.key === 'ArrowRight') navigateGallery(1);
        }
    });
    window.galleryKeydownListenerAdded = true;
}

if (viewerModalEl) {
    viewerModalEl.addEventListener('hidden.bs.modal', () => { viewerBody.innerHTML = ''; });
}

function deleteCurrentMedia() {
    if (!currentMediaUrl) return;
    if (confirm("¿Estás seguro de eliminar este archivo permanentemente?")) {
        document.getElementById('deleteAction').value = ((currentMediaType === 'video' || currentMediaType === 'zip')) ? 'delete_video' : 'delete_image';
        document.getElementById('deleteFilename').value = currentMediaUrl;
        document.getElementById('deleteMediaForm').submit();
    }
}

function showYear(year) {
    document.querySelectorAll('.year-container').forEach(el => el.style.display = 'none');
    const activeYear = document.getElementById('year-' + year);
    if (activeYear) activeYear.style.display = 'flex';
}

// --- MAPA LEAFLET Y GEOCODIFICACIÓN ---
let map = null, markerCam = null, markerWx = null;

function reverseGeocode() {
    const lat = document.getElementById('inp_lat').value;
    const lng = document.getElementById('inp_lng').value;
    if (!lat || !lng) return;

    const btn = document.querySelector('button[onclick="reverseGeocode()"]');
    const oldText = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Consultando...';
    btn.disabled = true;

    fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}&zoom=10`)
        .then(r => r.json())
        .then(data => {
            const city = data.address.city || data.address.town || data.address.village || data.address.county || "";
            const country = data.address.country || "";
            document.getElementById('loc_name').value = city ? `${city}, ${country}` : country;
        })
        .catch(() => alert('No se pudo obtener la ubicación automáticamente.'))
        .finally(() => { btn.innerHTML = oldText; btn.disabled = false; });
}

function inheritWx() {
    if (window.AdminConfig.wxLat && window.AdminConfig.wxLng && markerCam) {
        const newLat = window.AdminConfig.wxLat - 0.00025;
        const newLng = window.AdminConfig.wxLng - 0.00025;
        markerCam.setLatLng([newLat, newLng]);
        document.getElementById('inp_lat').value = newLat.toFixed(6);
        document.getElementById('inp_lng').value = newLng.toFixed(6);
        map.panTo([newLat, newLng]);
    }
}

function initLeafletMap() {
    if (window.mapInit || !document.getElementById('mapaConfig')) return;
    const lat = parseFloat(document.getElementById('inp_lat').value) || -33.446;
    const lng = parseFloat(document.getElementById('inp_lng').value) || -70.660;

    map = L.map('mapaConfig').setView([lat, lng], 15);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OSM' }).addTo(map);

    const iconC = L.divIcon({className: 'custom-div-icon', html: "<i class='fas fa-camera fa-2x' style='color:#2ed573; text-shadow:2px 2px 4px #000;'></i>", iconSize: [30, 42], iconAnchor: [15, 42]});
    markerCam = L.marker([lat, lng], {draggable: true, icon: iconC, zIndexOffset: 1000, title: 'Cámara'}).addTo(map);
    markerCam.on('dragend', () => {
        const p = markerCam.getLatLng();
        document.getElementById('inp_lat').value = p.lat.toFixed(6);
        document.getElementById('inp_lng').value = p.lng.toFixed(6);
    });

    if (window.AdminConfig.isAprsEnabled && window.AdminConfig.wxLat !== null && window.AdminConfig.wxLng !== null) {
        const iconW = L.divIcon({className: 'custom-div-icon', html: "<i class='fas fa-broadcast-tower fa-2x' style='color:#0d6efd; text-shadow:2px 2px 4px #000; opacity: 0.8;'></i>", iconSize: [30, 42], iconAnchor: [15, 42]});
        markerWx = L.marker([window.AdminConfig.wxLat, window.AdminConfig.wxLng], {draggable: false, icon: iconW, title: 'Estación WX'}).addTo(map);
    }
    setTimeout(() => { map.invalidateSize(); }, 200);
    window.mapInit = true;
}

// --- OVERLAY TEXT PREVIEW ---
function updateTextPreview() {
    const pText = document.getElementById('previewText'); if (!pText) return;
    const aprsSwitch = document.getElementById('aprsSwitch');
    const isAprs = aprsSwitch ? aprsSwitch.checked : false;
    const callsignInput = document.querySelector('input[name="cfg[aprs_call]"]');
    const siteNameInput = document.querySelector('input[name="cfg[nombre_web]"]');
    const prefix = isAprs ? (callsignInput && callsignInput.value ? callsignInput.value : 'CALLSIGN') : (siteNameInput && siteNameInput.value ? siteNameInput.value : 'WeatherCam');

    const fontSize = document.getElementById('cfg_text_size') ? document.getElementById('cfg_text_size').value : 24;
    const marginX = document.getElementById('cfg_text_mx') ? document.getElementById('cfg_text_mx').value : 20;
    const marginY = document.getElementById('cfg_text_my') ? document.getElementById('cfg_text_my').value : 40;
    const az = document.getElementById('inp_az') ? document.getElementById('inp_az').value : 0;

    pText.innerText = isAprs
        ? `${prefix} | FF46qn10 | 24/11/2026 18:30 | WX: -- | Dir: ${az}°`
        : `${prefix} | 24/11/2026 18:30 | WX: -- | Dir: ${az}°`;
    pText.style.fontSize = fontSize + 'px';
    pText.style.left = marginX + 'px';
    pText.style.bottom = (marginY - 5) + 'px';
}

// --- GRÁFICOS (CHART.JS) ---
let chartsAreLoaded = false;
function renderCharts() {
    const ctxVisitas = document.getElementById('chartVisitas');
    const ctxOS = document.getElementById('chartOS');
    const ctxBrowser = document.getElementById('chartBrowser');
    const ctxCapturas = document.getElementById('chartCapturas');
    if (!ctxVisitas || !ctxOS || !ctxBrowser || !ctxCapturas) return;

    new Chart(ctxVisitas, {
        type: 'line',
        data: { labels: window.AdminConfig.chartDiasLabels, datasets: [{ label: 'Visitas', data: window.AdminConfig.chartDiasData, borderColor: '#0d6efd', backgroundColor: 'rgba(13,110,253,0.1)', fill: true, tension: 0.4 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, grid: { color: '#333' } }, x: { grid: { display: false } } } }
    });
    new Chart(ctxOS, {
        type: 'doughnut',
        data: { labels: window.AdminConfig.chartOsLabels, datasets: [{ data: window.AdminConfig.chartOsData, backgroundColor: ['#0d6efd', '#2ed573', '#ffa502', '#ff4757', '#a0a0a0'] }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'right', labels: { color: '#ccc' } } }, borderWidth: 0 }
    });
    new Chart(ctxBrowser, {
        type: 'doughnut',
        data: { labels: window.AdminConfig.chartBrowserLabels, datasets: [{ data: window.AdminConfig.chartBrowserData, backgroundColor: ['#ff4757', '#ffa502', '#2ed573', '#1e90ff', '#a4b0be', '#3742fa'] }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'right', labels: { color: '#ccc' } } }, borderWidth: 0 }
    });
    new Chart(ctxCapturas, {
        type: 'scatter',
        data: { datasets: [{ label: 'Minuto exacto', data: window.AdminConfig.chartCapturasScatter, backgroundColor: '#2ed573', pointRadius: 5, pointHoverRadius: 7 }] },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: (ctx) => `Captura a las ${String(ctx.parsed.x).padStart(2, '0')}:${String(ctx.parsed.y).padStart(2, '0')}` } } },
            scales: { x: { type: 'linear', position: 'bottom', min: 0, max: 23, ticks: { stepSize: 1, callback: (v) => v + 'h' }, grid: { color: '#333' } }, y: { min: -5, max: 60, ticks: { stepSize: 15, callback: (v) => v + 'm' }, grid: { color: '#333' } } }
        }
    });
}

function initStatsCharts() {
    if (chartsAreLoaded) return;
    chartsAreLoaded = true;
    if (typeof Chart === 'undefined') {
        const s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/chart.js';
        s.onload = renderCharts;
        document.head.appendChild(s);
    } else {
        renderCharts();
    }
}

// --- AUTO-RECARGA INTELIGENTE ---
function setupSmartReload() {
    const interval = (window.AdminConfig && window.AdminConfig.captureInterval) ? window.AdminConfig.captureInterval : 15;
    const now = new Date();
    const minutes = now.getMinutes();
    const seconds = now.getSeconds();
    const nextInterval = interval - (minutes % interval);
    let delayMs = (nextInterval * 60000) - (seconds * 1000) + 60000;

    const nextTime = new Date(now.getTime() + delayMs);
    const hoursStr = nextTime.getHours().toString().padStart(2, '0');
    const minsStr = nextTime.getMinutes().toString().padStart(2, '0');

    const refreshText = document.getElementById('refresh-text');
    if (refreshText) refreshText.innerText = `Próximo refresco a las ${hoursStr}:${minsStr}`;

    setTimeout(() => {
        const configTab = document.querySelector('a[href="#config"]');
        if (configTab && !configTab.classList.contains('active')) window.location.reload();
        else setupSmartReload();
    }, delayMs);
}

// --- EDITOR DRAG & DROP DE HITOS ---
let activePinIndex = null;
let isDraggingPin = false;

function addHitoRow(name = "Nuevo Hito", x = 50, y = 50, desc = "") {
    const tbody = document.getElementById('hitosTableBody');
    if (!tbody) return;
    const tr = document.createElement('tr');
    tr.className = "hito-row";
    tr.innerHTML = `
        <td><input type="text" class="form-control form-control-sm hito-input-name" value="${name}" required></td>
        <td><input type="text" class="form-control form-control-sm hito-input-desc" value="${desc}" placeholder="Opcional"></td>
        <td><input type="number" class="form-control form-control-sm hito-input-x" value="${x}" min="0" max="100" required></td>
        <td><input type="number" class="form-control form-control-sm hito-input-y" value="${y}" min="0" max="100" required></td>
        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove(); updateAllHitos();"><i class="fas fa-trash"></i></button></td>
    `;
    tbody.appendChild(tr);
    updateAllHitos();
    const newInput = tr.querySelector('.hito-input-name');
    if (newInput) newInput.select();
}

function serializeHitos() {
    const rows = document.querySelectorAll('#hitosTableBody tr.hito-row');
    const hitos = [];
    rows.forEach(row => {
        const nameInput = row.querySelector('.hito-input-name');
        const descInput = row.querySelector('.hito-input-desc');
        const xInput = row.querySelector('.hito-input-x');
        const yInput = row.querySelector('.hito-input-y');
        if (!nameInput || !xInput || !yInput) return;
        const name = nameInput.value.trim();
        const desc = descInput ? descInput.value.trim() : '';
        const x = parseInt(xInput.value) || 0;
        const y = parseInt(yInput.value) || 0;
        if (name) hitos.push({ name, desc, x, y });
    });
    const hiddenInput = document.getElementById('hitosJsonInput');
    if (hiddenInput) hiddenInput.value = JSON.stringify(hitos);
}

function renderVisualPins() {
    const layer = document.getElementById('visualPinsLayer');
    if (!layer) return;
    layer.innerHTML = '';

    const rows = document.querySelectorAll('#hitosTableBody tr.hito-row');
    rows.forEach((row, idx) => {
        row.dataset.index = idx;
        const nameInput = row.querySelector('.hito-input-name');
        const descInput = row.querySelector('.hito-input-desc');
        const xInput = row.querySelector('.hito-input-x');
        const yInput = row.querySelector('.hito-input-y');
        if (!nameInput || !xInput || !yInput) return;

        const name = nameInput.value.trim() || 'Hito';
        const desc = descInput ? descInput.value.trim() : '';
        const x = parseFloat(xInput.value) || 0;
        const y = parseFloat(yInput.value) || 0;

        const pin = document.createElement('div');
        pin.className = 'admin-hito-pin';
        pin.style.left = x + '%';
        pin.style.top = y + '%';
        pin.innerText = name;
        pin.dataset.index = idx;
        pin.title = desc ? `${name}: ${desc}` : `Arrastrar para reposicionar (${x}%, ${y}%)`;

        pin.addEventListener('mousedown', startDragPin);
        pin.addEventListener('touchstart', startDragPin, { passive: false });
        layer.appendChild(pin);
    });
}

function updateAllHitos() { serializeHitos(); renderVisualPins(); }

function startDragPin(e) {
    e.preventDefault(); e.stopPropagation();
    isDraggingPin = true; activePinIndex = this.dataset.index;
    this.classList.add('dragging');
    document.addEventListener('mousemove', dragPin);
    document.addEventListener('mouseup', stopDragPin);
    document.addEventListener('touchmove', dragPin, { passive: false });
    document.addEventListener('touchend', stopDragPin);
}

function dragPin(e) {
    if (!isDraggingPin || activePinIndex === null) return;
    e.preventDefault();
    const container = document.getElementById('visualHitosContainer');
    const rect = container.getBoundingClientRect();
    const clientX = e.touches ? e.touches[0].clientX : e.clientX;
    const clientY = e.touches ? e.touches[0].clientY : e.clientY;
    let x = Math.max(0, Math.min(100, Math.round(((clientX - rect.left) / rect.width) * 100)));
    let y = Math.max(0, Math.min(100, Math.round(((clientY - rect.top) / rect.height) * 100)));

    const pin = document.querySelector(`.admin-hito-pin[data-index="${activePinIndex}"]`);
    if (pin) { pin.style.left = x + '%'; pin.style.top = y + '%'; }
    const row = document.querySelector(`#hitosTableBody tr.hito-row[data-index="${activePinIndex}"]`);
    if (row) { row.querySelector('.hito-input-x').value = x; row.querySelector('.hito-input-y').value = y; }
    serializeHitos();
}

function stopDragPin() {
    if (activePinIndex !== null) {
        const pin = document.querySelector(`.admin-hito-pin[data-index="${activePinIndex}"]`);
        if (pin) pin.classList.remove('dragging');
    }
    isDraggingPin = false; activePinIndex = null;
    document.removeEventListener('mousemove', dragPin);
    document.removeEventListener('mouseup', stopDragPin);
    document.removeEventListener('touchmove', dragPin);
    document.removeEventListener('touchend', stopDragPin);
}

// --- INICIALIZACIÓN ---
document.addEventListener("DOMContentLoaded", function() {
    const bindSwitch = (swId, fieldSelector) => {
        const sw = document.getElementById(swId);
        const fields = document.querySelectorAll(fieldSelector);
        const toggle = () => { fields.forEach(f => { f.disabled = !sw.checked; f.style.opacity = sw.checked ? '1' : '0.5'; }); };
        if (sw) { sw.addEventListener('change', toggle); toggle(); }
    };
    bindSwitch('aprsSwitch', '.aprs-field');
    bindSwitch('cropSwitch', '#cfg_crop_align');

    const ovSw = document.getElementById('overlaySwitch');
    const ovFields = document.querySelectorAll('.overlay-field');
    const ovCanvas = document.getElementById('textPreviewCanvas');
    const toggleOv = () => {
        ovFields.forEach(f => f.disabled = !ovSw.checked);
        if (ovCanvas) ovCanvas.style.opacity = ovSw.checked ? '1' : '0.2';
        const pText = document.getElementById('previewText');
        if (pText) pText.style.display = ovSw.checked ? 'block' : 'none';
    };
    if (ovSw) { ovSw.addEventListener('change', toggleOv); toggleOv(); }

    const aprsSwEl = document.getElementById('aprsSwitch');
    if (aprsSwEl) aprsSwEl.addEventListener('change', updateTextPreview);
    document.querySelectorAll('input[name="cfg[nombre_web]"], input[name="cfg[aprs_call]"], #inp_az, #cfg_text_size, #cfg_text_mx, #cfg_text_my').forEach(el => {
        if (el) el.addEventListener('input', updateTextPreview);
    });
    updateTextPreview();

    document.querySelectorAll('a[data-bs-toggle="tab"]').forEach(tabLink => {
        tabLink.addEventListener('shown.bs.tab', function (e) {
            const targetId = e.target.getAttribute('href').replace('#', '');
            const url = new URL(window.location);
            if (targetId === 'overview') url.searchParams.delete('tab');
            else url.searchParams.set('tab', targetId);
            window.history.replaceState({}, document.title, url);
            if (targetId === 'stats') setTimeout(initStatsCharts, 200);
            if (targetId === 'config') setTimeout(() => { initLeafletMap(); updateAllHitos(); }, 200);
        });
    });

    const tabStats = document.querySelector('a[href="#stats"]');
    if (tabStats && tabStats.classList.contains('active')) setTimeout(initStatsCharts, 200);
    const tabConfig = document.querySelector('a[href="#config"]');
    if (tabConfig && tabConfig.classList.contains('active')) setTimeout(() => { initLeafletMap(); updateAllHitos(); }, 200);

    const hitosContainer = document.getElementById('visualHitosContainer');
    if (hitosContainer) {
        hitosContainer.addEventListener('dblclick', (e) => {
            if (e.target.classList.contains('admin-hito-pin')) return;
            const rect = hitosContainer.getBoundingClientRect();
            let x = Math.round(((e.clientX - rect.left) / rect.width) * 100);
            let y = Math.round(((e.clientY - rect.top) / rect.height) * 100);
            addHitoRow("Nuevo Hito", x, y);
        });
    }

    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('hito-input-name') || e.target.classList.contains('hito-input-desc') || e.target.classList.contains('hito-input-x') || e.target.classList.contains('hito-input-y')) {
            updateAllHitos();
        }
    });

    const configForm = document.querySelector('input[name="action"][value="update_config"]')?.closest('form');
    if (configForm) configForm.addEventListener('submit', () => serializeHitos());

    setupSmartReload();
    updateAllHitos();

    const saveAlert = document.getElementById('saveAlert');
    if (saveAlert) {
        setTimeout(() => {
            saveAlert.style.transition = "opacity 0.5s ease";
            saveAlert.style.opacity = "0";
            setTimeout(() => {
                saveAlert.remove();
                const url = new URL(window.location);
                url.searchParams.delete('saved');
                window.history.replaceState({}, document.title, url);
            }, 500);
        }, 3000);
    }
});


// --- SELECCIÓN MASIVA DE IMÁGENES ---
function toggleSelectAllImages() {
    const cbs = document.querySelectorAll('.img-select-cb');
    const allChecked = Array.from(cbs).every(cb => cb.checked);
    cbs.forEach(cb => cb.checked = !allChecked);
}
function submitBulkDelete() {
    const checked = document.querySelectorAll('.img-select-cb:checked');
    if (!checked.length) { alert('Selecciona al menos una imagen.'); return; }
    if (confirm(`¿Eliminar ${checked.length} imágenes seleccionadas permanentemente?`)) {
        document.getElementById('bulkDeleteForm').submit();
    }
}

// --- CALCULADORA DUAL DE CUOTA (MB/GB <-> %) ---
document.addEventListener('DOMContentLoaded', () => {
    const qVal = document.getElementById('quotaVal');
    const qUnit = document.getElementById('quotaUnit');
    const qPct = document.getElementById('quotaPctInput');
    const qHid = document.getElementById('quotaMbHidden');
    const totalMB = (window.AdminConfig && window.AdminConfig.diskTotalMB) ? window.AdminConfig.diskTotalMB : 51200;

    function syncFromVal() {
        if (!qVal || !qUnit || !qHid) return;
        const v = parseFloat(qVal.value) || 0;
        const mb = qUnit.value === 'GB' ? Math.round(v * 1024) : Math.round(v);
        qHid.value = mb;
        if (qPct && totalMB > 0) qPct.value = ((mb / totalMB) * 100).toFixed(1);
    }
    function syncFromPct() {
        if (!qPct || !qVal || !qUnit || !qHid) return;
        const pct = Math.max(0, Math.min(100, parseFloat(qPct.value) || 0));
        const mb = Math.round((pct / 100) * totalMB);
        qHid.value = mb;
        if (mb >= 1024) { qUnit.value = 'GB'; qVal.value = (mb / 1024).toFixed(2); }
        else { qUnit.value = 'MB'; qVal.value = mb; }
    }
    if (qVal) qVal.addEventListener('input', syncFromVal);
    if (qUnit) qUnit.addEventListener('change', syncFromVal);
    if (qPct) qPct.addEventListener('input', syncFromPct);
});
