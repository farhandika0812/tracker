<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$current_user = $auth->getCurrentUser();
$is_admin = ($current_user['role'] === 'admin');

// ========== AMBIL SETTING OFFLINE TIMEOUT ==========
$offline_timeout = 120;
$stmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'offline_timeout_seconds'");
$row = $stmt->fetch();
if ($row) {
    $offline_timeout = (int)$row['setting_value'];
}

// ========== TAMBAHAN: AMBIL SETTING MAP DARI DATABASE ==========
$map_default_lat = -7.6878878;
$map_default_lng = 109.0504579;
$map_default_zoom = 15;

$stmt = $db->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('map_default_lat', 'map_default_lng', 'map_default_zoom')");
while ($row = $stmt->fetch()) {
    if ($row['setting_key'] == 'map_default_lat') {
        $map_default_lat = (float)$row['setting_value'];
    } elseif ($row['setting_key'] == 'map_default_lng') {
        $map_default_lng = (float)$row['setting_value'];
    } elseif ($row['setting_key'] == 'map_default_zoom') {
        $map_default_zoom = (int)$row['setting_value'];
    }
}
// ========== END TAMBAHAN ==========

// Ambil jam operasional dari database
$operational_hours = [];
$stmt = $db->query("SELECT day_of_week, start_time, end_time, is_active FROM operational_hours ORDER BY day_of_week");
while ($row = $stmt->fetch()) {
    $operational_hours[$row['day_of_week']] = [
        'start' => substr($row['start_time'], 0, 5),
        'end' => substr($row['end_time'], 0, 5),
        'active' => (bool)$row['is_active']
    ];
}

// Filter berdasarkan role
$device_filter = '';
$filter_params = [];

if ($current_user['role'] !== 'admin') {
    $device_ids = json_decode($current_user['device_ids'] ?? '[]', true);
    if (!empty($device_ids)) {
        $placeholders = implode(',', array_fill(0, count($device_ids), '?'));
        $device_filter = "AND device_id IN ($placeholders)";
        $filter_params = $device_ids;
    }
}

// Ambil lokasi terbaru untuk initial load
$sql = "SELECT l1.*, COALESCE(dk.employee_name, l1.device_id) as employee_name, dk.department
        FROM gps_locations l1 
        LEFT JOIN device_api_keys dk ON l1.device_id = dk.device_id
        INNER JOIN (
            SELECT device_id, MAX(device_timestamp) as max_time 
            FROM gps_locations WHERE 1=1 $device_filter
            GROUP BY device_id
        ) l2 ON l1.device_id = l2.device_id AND l1.device_timestamp = l2.max_time
        ORDER BY l1.device_timestamp DESC
        LIMIT 200";

$stmt = $db->prepare($sql);
$stmt->execute($filter_params);
$locations = $stmt->fetchAll();

// Hitung status online/offline untuk initial data
$now = time();
foreach ($locations as &$loc) {
    $timestamp = strtotime($loc['device_timestamp']);
    $loc['is_online'] = ($now - $timestamp) <= $offline_timeout;
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Live Map - GPS Tracking System</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; height: 100vh; overflow: hidden; }
        .app-container { display: flex; height: 100%; width: 100%; }
        
        /* SIDEBAR */
        .device-sidebar {
            width: 340px;
            background: #1a1a2e;
            color: white;
            display: flex;
            flex-direction: column;
            z-index: 500;
            box-shadow: 2px 0 10px rgba(0,0,0,0.3);
            transition: all 0.3s;
        }
        .sidebar-header {
            padding: 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .sidebar-header h3 { font-size: 16px; margin-bottom: 5px; display: flex; align-items: center; gap: 8px; }
        .sidebar-header p { font-size: 12px; opacity: 0.7; }
        .sidebar-stats {
            display: flex;
            gap: 15px;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid rgba(255,255,255,0.1);
        }
        .sidebar-stats .stat { text-align: center; flex: 1; }
        .sidebar-stats .stat .number { font-size: 20px; font-weight: bold; }
        .sidebar-stats .stat .label { font-size: 10px; opacity: 0.7; }
        .sidebar-stats .stat.online .number { color: #4CAF50; }
        .sidebar-stats .stat.offline .number { color: #f44336; }
        
        .search-box { padding: 15px; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .search-box input {
            width: 100%;
            padding: 10px 15px;
            border: none;
            border-radius: 25px;
            background: rgba(255,255,255,0.1);
            color: white;
            font-size: 13px;
            outline: none;
        }
        .search-box input:focus { background: rgba(255,255,255,0.2); }
        .search-box input::placeholder { color: rgba(255,255,255,0.5); }
        
        .device-list {
            flex: 1;
            overflow-y: auto;
            padding: 10px 0;
        }
        .device-list::-webkit-scrollbar { width: 4px; }
        .device-list::-webkit-scrollbar-track { background: rgba(255,255,255,0.1); }
        .device-list::-webkit-scrollbar-thumb { background: #667eea; border-radius: 4px; }
        
        .device-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 15px;
            margin: 5px 10px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.2s;
            background: rgba(255,255,255,0.05);
        }
        .device-item:hover { background: rgba(255,255,255,0.1); transform: translateX(3px); }
        .device-item.active { background: rgba(102,126,234,0.3); border-left: 3px solid #667eea; }
        
        .device-info-left {
            display: flex;
            align-items: center;
            gap: 12px;
            flex: 1;
            min-width: 0;
        }
        .status-indicator {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .status-indicator.online {
            background: #4CAF50;
            box-shadow: 0 0 5px #4CAF50;
            animation: pulse-green 1.5s infinite;
        }
        .status-indicator.offline {
            background: #f44336;
            box-shadow: 0 0 5px #f44336;
        }
        @keyframes pulse-green {
            0% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.5; transform: scale(1.2); }
            100% { opacity: 1; transform: scale(1); }
        }
        .device-name { font-size: 14px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .device-sub { font-size: 10px; color: rgba(255,255,255,0.5); margin-top: 2px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .device-detail { font-size: 10px; color: rgba(255,255,255,0.5); margin-top: 4px; }
        .device-detail i { margin-right: 2px; }
        .device-speed {
            font-size: 11px;
            background: rgba(255,255,255,0.1);
            padding: 4px 8px;
            border-radius: 15px;
            font-family: monospace;
            flex-shrink: 0;
            margin-left: 8px;
        }
        
        /* MAP */
        .map-container { flex: 1; position: relative; }
        #map { height: 100%; width: 100%; }
        .toggle-sidebar {
            position: absolute;
            top: 20px;
            left: 20px;
            background: rgba(0,0,0,0.7);
            backdrop-filter: blur(10px);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            z-index: 1000;
            display: none;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }
        .info-panel {
            position: absolute;
            bottom: 20px;
            right: 20px;
            background: rgba(0,0,0,0.85);
            backdrop-filter: blur(10px);
            color: white;
            padding: 12px 20px;
            border-radius: 30px;
            font-size: 13px;
            z-index: 1000;
            font-family: monospace;
        }
        .refresh-indicator {
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(0,0,0,0.7);
            color: white;
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 13px;
            z-index: 1000;
            backdrop-filter: blur(10px);
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .refresh-btn {
            background: #4CAF50;
            border: none;
            color: white;
            padding: 6px 12px;
            border-radius: 20px;
            cursor: pointer;
            font-size: 11px;
            transition: all 0.3s;
        }
        .refresh-btn:hover { background: #45a049; transform: scale(1.02); }
        .offline-mode-badge {
            position: absolute;
            top: 80px;
            right: 20px;
            background: #f44336;
            color: white;
            padding: 8px 15px;
            border-radius: 30px;
            font-size: 12px;
            z-index: 1000;
            font-weight: bold;
            display: none;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }
        .simple-marker { background: transparent; border: none; }
        .moving-marker { animation: bounce 0.3s ease-in-out; }
        @keyframes bounce {
            0% { transform: scale(1); }
            50% { transform: scale(1.2); }
            100% { transform: scale(1); }
        }
        
        @media (max-width: 768px) {
            .device-sidebar {
                position: absolute;
                left: -340px;
                height: 100%;
                z-index: 2000;
            }
            .device-sidebar.open { left: 0; }
            .toggle-sidebar { display: flex; }
            .info-panel, .refresh-indicator { font-size: 10px; padding: 6px 12px; }
            .offline-mode-badge { font-size: 10px; top: 70px; right: 10px; }
        }
    </style>
</head>
<body>
<div class="app-container">
    <div class="device-sidebar" id="deviceSidebar">
        <div class="sidebar-header">
            <h3><i class="fas fa-map-marker-alt"></i> Daftar Karyawan</h3>
            <div class="sidebar-stats">
                <div class="stat online"><div class="number" id="sidebarOnlineCount">0</div><div class="label">Online</div></div>
                <div class="stat offline"><div class="number" id="sidebarOfflineCount">0</div><div class="label">Offline</div></div>
                <div class="stat total"><div class="number" id="sidebarTotalCount">0</div><div class="label">Total</div></div>
            </div>
        </div>
        <div class="search-box">
            <input type="text" id="searchDevice" placeholder="🔍 Cari nama atau ID karyawan...">
        </div>
        <div class="device-list" id="deviceList">
            <div style="text-align:center;padding:20px;color:rgba(255,255,255,0.5);"><i class="fas fa-spinner fa-spin"></i> Memuat data...</div>
        </div>
    </div>
    
    <div class="map-container">
        <button class="toggle-sidebar" id="toggleSidebar"><i class="fas fa-bars"></i></button>
        <div id="map"></div>
        <div class="refresh-indicator">
            <i class="fas fa-sync-alt fa-spin"></i><span id="countdown">20</span> detik
            <button class="refresh-btn" id="forceRefreshBtn"><i class="fas fa-sync-alt"></i> Refresh</button>
        </div>
        <div class="info-panel">
            <i class="fas fa-map-marker-alt"></i> 
            <span id="onlineCount">0</span> Online / 
            <span id="totalCount">0</span> Total
            <span style="margin-left:10px;">🔍 Zoom: <span id="zoomLevel"><?php echo $map_default_zoom; ?></span></span>
        </div>
        <div id="offlineModeBadge" class="offline-mode-badge">
            ⏰ DI LUAR JAM OPERASIONAL
        </div>
    </div>
</div>

<script>
    // ========== DATA DARI PHP ==========
    var operationalHours = <?php echo json_encode($operational_hours); ?>;
    var refreshIntervalTime = 20;
    var offlineTimeout = <?php echo (int)$offline_timeout; ?>;
    
    // ========== PERUBAHAN: AMBIL SETTING MAP DARI PHP ==========
    var mapDefaultLat = <?php echo $map_default_lat; ?>;
    var mapDefaultLng = <?php echo $map_default_lng; ?>;
    var mapDefaultZoom = <?php echo $map_default_zoom; ?>;
    // ============================================================
    
    // ========== PERUBAHAN: INISIALISASI MAP PAKAI SETTING ==========
    var map = L.map('map').setView([mapDefaultLat, mapDefaultLng], mapDefaultZoom);
    // ================================================================
    
    L.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OSM</a>',
        subdomains: 'abcd',
        maxZoom: 19
    }).addTo(map);
    
    // ========== VARIABEL GLOBAL ==========
    var markers = {};
    var lastPositions = {};
    var devicesData = [];
    var countdown = refreshIntervalTime;
    var refreshInterval;
    var animationFrames = {};
    
    // ========== FUNGSI CEK JAM OPERASIONAL (HANYA UNTUK BADGE) ==========
    function isOperationalHourFrontend() {
        var now = new Date();
        var day = now.getDay();
        var dbDay = (day === 0) ? 6 : day - 1;
        var today = operationalHours[dbDay];
        
        if (!today || !today.active) return false;
        
        var nowMinutes = now.getHours() * 60 + now.getMinutes();
        var startMinutes = parseInt(today.start.split(':')[0]) * 60 + parseInt(today.start.split(':')[1]);
        var endMinutes = parseInt(today.end.split(':')[0]) * 60 + parseInt(today.end.split(':')[1]);
        
        return (nowMinutes >= startMinutes && nowMinutes <= endMinutes);
    }
    
    // Update badge offline mode
    function updateOfflineModeBadge() {
        var isOperational = isOperationalHourFrontend();
        var badge = document.getElementById('offlineModeBadge');
        if (!isOperational) {
            badge.style.display = 'block';
        } else {
            badge.style.display = 'none';
        }
        return isOperational;
    }
    
    // ========== FUNGSI MEMBUAT MARKER ==========
    function createSimpleMarker(online) {
        var color = online ? '#4CAF50' : '#f44336';
        var size = 14;
        var svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="${size}" height="${size}">
            <circle cx="10" cy="10" r="8" fill="${color}" stroke="white" stroke-width="2"/>
            ${online ? `<circle cx="10" cy="10" r="8" fill="none" stroke="${color}" stroke-width="1.5" opacity="0.6">
                <animate attributeName="r" values="8;12;8" dur="1.5s" repeatCount="indefinite"/>
                <animate attributeName="opacity" values="0.6;0;0.6" dur="1.5s" repeatCount="indefinite"/>
            </circle>` : ''}
        </svg>`;
        return L.divIcon({ html: svg, iconSize: [size, size], popupAnchor: [0, -size/2], className: 'simple-marker' });
    }
    
    // ========== FUNGSI FORMAT WAKTU ==========
    function formatTimeAgo(timestamp) {
        var date = new Date(timestamp);
        var now = new Date();
        var seconds = Math.floor((now - date) / 1000);
        
        if (seconds < 60) return seconds + ' detik';
        var minutes = Math.floor(seconds / 60);
        if (minutes < 60) return minutes + ' menit';
        var hours = Math.floor(minutes / 60);
        if (hours < 24) return hours + ' jam';
        return Math.floor(hours / 24) + ' hari';
    }
    
    function formatLastUpdate(timestamp) {
        var date = new Date(timestamp);
        return date.toLocaleDateString('id-ID') + ' ' + date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
    
    function escapeHtml(str) {
        if (!str) return '';
        return str.replace(/[&<>]/g, function(m) {
            if (m === '&') return '&amp;';
            if (m === '<') return '&lt;';
            if (m === '>') return '&gt;';
            return m;
        });
    }
    
    // ========== RENDER SIDEBAR ==========
    function renderSidebar(devices) {
        var deviceList = document.getElementById('deviceList');
        var onlineCount = devices.filter(d => d.online).length;
        var offlineCount = devices.length - onlineCount;
        
        document.getElementById('sidebarOnlineCount').innerText = onlineCount;
        document.getElementById('sidebarOfflineCount').innerText = offlineCount;
        document.getElementById('sidebarTotalCount').innerText = devices.length;
        
        if (devices.length === 0) {
            deviceList.innerHTML = '<div style="text-align:center;padding:20px;color:rgba(255,255,255,0.5);"><i class="fas fa-map-marker-alt"></i><p>Tidak ada device</p></div>';
            return;
        }
        
        var html = '';
        devices.forEach(function(device) {
            var statusClass = device.online ? 'online' : 'offline';
            var timeAgo = formatTimeAgo(device.time);
            var displayName = device.employee_name || device.id;
            var dept = device.department ? ' • ' + device.department : '';
            var batteryIcon = device.battery > 70 ? 'full' : (device.battery > 30 ? 'half' : 'quarter');
            
            html += `
                <div class="device-item" data-device-id="${device.id}" data-lat="${device.lat}" data-lng="${device.lng}">
                    <div class="device-info-left">
                        <div class="status-indicator ${statusClass}"></div>
                        <div style="flex:1; min-width:0;">
                            <div class="device-name">${escapeHtml(displayName)}${dept}</div>
                            <div class="device-sub"><i class="fas fa-microchip"></i> ${escapeHtml(device.id)}</div>
                            <div class="device-detail">
                                <i class="fas fa-battery-${batteryIcon}"></i> ${device.battery}% 
                                ${device.charging ? '<i class="fas fa-plug" style="color:#FFD700;"></i>' : ''}
                                <span style="margin-left:8px;"><i class="far fa-clock"></i> ${timeAgo} lalu</span>
                            </div>
                        </div>
                    </div>
                    <div class="device-speed"><i class="fas fa-tachometer-alt"></i> ${device.speed} km/h</div>
                </div>
            `;
        });
        
        deviceList.innerHTML = html;
        
        // Event listener untuk klik device
        document.querySelectorAll('.device-item').forEach(function(item) {
            item.addEventListener('click', function() {
                var lat = parseFloat(this.dataset.lat);
                var lng = parseFloat(this.dataset.lng);
                var deviceId = this.dataset.deviceId;
                
                map.setView([lat, lng], 18);
                
                document.querySelectorAll('.device-item').forEach(el => el.classList.remove('active'));
                this.classList.add('active');
            });
        });
    }
    
    // ========== FUNGSI SEARCH ==========
    function initSearch() {
        var searchInput = document.getElementById('searchDevice');
        if (searchInput && !searchInput._listener) {
            searchInput._listener = function(e) {
                var search = e.target.value.toLowerCase();
                var items = document.querySelectorAll('.device-item');
                items.forEach(function(item) {
                    var text = item.innerText.toLowerCase();
                    item.style.display = text.includes(search) ? 'flex' : 'none';
                });
            };
            searchInput.addEventListener('input', searchInput._listener);
        }
    }
    
    // ========== ANIMASI MARKER BERGERAK ==========
    function animateMarkerMovement(marker, fromLat, fromLng, toLat, toLng, deviceId, duration = 500) {
        if (animationFrames[deviceId]) cancelAnimationFrame(animationFrames[deviceId]);
        var startTime = null;
        
        function animate(currentTime) {
            if (!startTime) startTime = currentTime;
            var elapsed = currentTime - startTime;
            var progress = Math.min(1, elapsed / duration);
            var easeProgress = 1 - Math.pow(1 - progress, 3);
            marker.setLatLng([fromLat + (toLat - fromLat) * easeProgress, fromLng + (toLng - fromLng) * easeProgress]);
            
            if (progress < 1) {
                animationFrames[deviceId] = requestAnimationFrame(animate);
            } else {
                delete animationFrames[deviceId];
                var element = marker._icon;
                if (element) {
                    element.classList.add('moving-marker');
                    setTimeout(function() { if (element) element.classList.remove('moving-marker'); }, 300);
                }
            }
        }
        animationFrames[deviceId] = requestAnimationFrame(animate);
    }
    
    // ========== UPDATE MARKERS ==========
    function updateMarkersAndSidebar(devices) {
        var newOnlineCount = 0;
        var newDevicesMap = {};
        
        devices.forEach(function(device) {
            if (device.online) newOnlineCount++;
            newDevicesMap[device.id] = device;
        });
        
        devicesData = devices.slice();
        
        devices.forEach(function(device) {
            var displayName = device.employee_name || device.id;
            var dept = device.department ? ' • ' + device.department : '';
            var timeAgo = formatTimeAgo(device.time);
            var lastUpdateStr = formatLastUpdate(device.time);
            var batteryIcon = device.battery > 70 ? 'full' : (device.battery > 30 ? 'half' : 'quarter');
            
            // Popup content
            var popupContent = `<div style="min-width:240px;padding:12px;">
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;border-bottom:1px solid #e0e0e0;padding-bottom:10px;">
                    <div style="width:45px;height:45px;background:${device.online ? '#4CAF50' : '#f44336'};border-radius:50%;display:flex;align-items:center;justify-content:center;">
                        <i class="fas fa-user" style="color:white;font-size:20px;"></i>
                    </div>
                    <div>
                        <strong style="font-size:15px;color:#1a1a2e;">${escapeHtml(displayName)}</strong><br>
                        <span style="font-size:11px;color:#666;"><i class="fas fa-microchip"></i> ${escapeHtml(device.id)}</span><br>
                        ${device.department ? '<span style="font-size:11px;color:#666;"><i class="fas fa-building"></i> ' + escapeHtml(device.department) + '</span>' : ''}
                        <span style="font-size:11px;color:${device.online ? '#4CAF50' : '#f44336'};margin-left:8px;">
                            <i class="fas ${device.online ? 'fa-circle' : 'fa-circle'}"></i> ${device.online ? 'Online' : 'Offline'}
                        </span>
                    </div>
                </div>
                <div style="font-size:12px;margin-bottom:8px;">
                    <i class="fas fa-tachometer-alt" style="width:20px;color:#667eea;"></i> 
                    <strong>Speed:</strong> ${device.speed} km/h
                </div>
                <div style="font-size:12px;margin-bottom:8px;">
                    <i class="fas fa-battery-${batteryIcon}" style="width:20px;color:#667eea;"></i> 
                    <strong>Battery:</strong> ${device.battery}% ${device.charging ? '<i class="fas fa-plug" style="color:#4CAF50;"></i>' : ''}
                </div>
                <div style="font-size:12px;margin-bottom:8px;">
                    <i class="fas fa-map-marker-alt" style="width:20px;color:#667eea;"></i> 
                    <strong>Location:</strong><br>
                    <span style="font-family:monospace;font-size:11px;">${device.lat.toFixed(6)}, ${device.lng.toFixed(6)}</span>
                </div>
                <div style="font-size:11px;margin-top:10px;padding-top:8px;border-top:1px solid #e0e0e0;color:#888;">
                    <i class="far fa-clock"></i> Last update: ${lastUpdateStr} (${timeAgo} lalu)<br>
                    <i class="fas fa-info-circle"></i> Batas offline: ${offlineTimeout} detik
                </div>
                <button onclick="window.open('https://www.google.com/maps?q=${device.lat},${device.lng}', '_blank')" style="margin-top:12px;width:100%;padding:8px;background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);color:white;border:none;border-radius:8px;cursor:pointer;font-size:12px;">
                    <i class="fas fa-external-link-alt"></i> Buka Google Maps
                </button>
            </div>`;
            
            if (markers[device.id]) {
                // Update marker yang sudah ada
                var oldPos = lastPositions[device.id];
                if (oldPos && (Math.abs(oldPos.lat - device.lat) > 0.00001 || Math.abs(oldPos.lng - device.lng) > 0.00001)) {
                    animateMarkerMovement(markers[device.id], oldPos.lat, oldPos.lng, device.lat, device.lng, device.id, 600);
                } else {
                    markers[device.id].setLatLng([device.lat, device.lng]);
                }
                lastPositions[device.id] = { lat: device.lat, lng: device.lng };
                markers[device.id].setIcon(createSimpleMarker(device.online));
                markers[device.id].setPopupContent(popupContent);
            } else {
                // Buat marker baru
                var icon = createSimpleMarker(device.online);
                var marker = L.marker([device.lat, device.lng], { icon: icon })
                    .bindPopup(popupContent, { className: 'custom-popup' })
                    .addTo(map);
                markers[device.id] = marker;
                lastPositions[device.id] = { lat: device.lat, lng: device.lng };
            }
        });
        
        // Hapus marker yang tidak ada lagi
        for (var id in markers) {
            if (!newDevicesMap[id]) {
                map.removeLayer(markers[id]);
                delete markers[id];
                delete lastPositions[id];
            }
        }
        
        // Update counter
        document.getElementById('onlineCount').innerText = newOnlineCount;
        document.getElementById('totalCount').innerText = devices.length;
        renderSidebar(devicesData);
        initSearch();
    }
    
    // ========== LOAD DATA DARI API ==========
    function loadData() {
        fetch('../api/v1/get_locations.php')
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data) {
                    var devices = [];
                    
                    data.data.forEach(function(device) {
                        // ✅ LANGSUNG GUNAKAN is_online DARI SERVER
                        // Server sudah menghitung berdasarkan offline_timeout dan jam operasional
                        var isOnline = (device.is_online === true || device.is_online === 1);
                        
                        devices.push({
                            id: device.device_id,
                            lat: parseFloat(device.latitude),
                            lng: parseFloat(device.longitude),
                            speed: parseFloat(device.speed),
                            battery: parseInt(device.battery_level),
                            charging: device.is_charging == 1,
                            time: device.device_timestamp,
                            online: isOnline,  // ✅ LANGSUNG DARI SERVER
                            employee_name: device.employee_name,
                            department: device.department
                        });
                    });
                    
                    updateMarkersAndSidebar(devices);
                }
                updateOfflineModeBadge();
            })
            .catch(err => console.error('Fetch error:', err));
    }
    
    // ========== FORCE REFRESH ==========
    function forceRefresh() {
        countdown = refreshIntervalTime;
        document.getElementById('countdown').innerText = countdown;
        loadData();
        Swal.fire({
            icon: 'info',
            title: 'Refresh Data',
            text: 'Memperbarui data semua device...',
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 1500,
            background: '#1a1a2e',
            color: '#fff'
        });
    }
    
    // ========== INITIALISASI ==========
    map.on('zoomend', function() {
        document.getElementById('zoomLevel').innerText = map.getZoom();
    });
    
    document.getElementById('toggleSidebar').addEventListener('click', function() {
        document.getElementById('deviceSidebar').classList.toggle('open');
    });
    
    document.getElementById('forceRefreshBtn').addEventListener('click', function() {
        forceRefresh();
    });
    
    // Auto refresh timer
    if (refreshInterval) clearInterval(refreshInterval);
    refreshInterval = setInterval(function() {
        countdown--;
        document.getElementById('countdown').innerText = countdown;
        if (countdown <= 0) {
            countdown = refreshIntervalTime;
            loadData();
        }
    }, 1000);
    
    // Refresh saat tab aktif kembali
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            loadData();
            countdown = refreshIntervalTime;
            document.getElementById('countdown').innerText = countdown;
        }
    });
    
    // Load pertama kali
    loadData();
    updateOfflineModeBadge();
    
    // Cek jam operasional setiap menit (untuk badge)
    setInterval(function() {
        updateOfflineModeBadge();
    }, 60000);
    
    // Notifikasi awal
    Swal.fire({
        icon: 'success',
        title: 'Live Map Aktif',
        html: `<div style="font-size:11px;line-height:1.4;">
            Sistem tracking berjalan.<br><br>
            ✅ Status online/offline dari server<br>
            ✅ Auto refresh ${refreshIntervalTime} detik<br>
            ✅ Batas offline: ${offlineTimeout} detik<br>
            ✅ Posisi awal: (${mapDefaultLat}, ${mapDefaultLng}) zoom ${mapDefaultZoom}
        </div>`,
        timer: 4000,
        showConfirmButton: false,
        background: '#1a1a2e',
        color: '#fff',
        position: 'top-end',
        toast: true
    });
</script>
</body>
</html>