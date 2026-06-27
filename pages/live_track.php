<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$current_user = $auth->getCurrentUser();
$is_admin = ($current_user['role'] === 'admin');

// ========== AMBIL SETTING ==========
$offline_timeout = 120;
$stmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'offline_timeout_seconds'");
$row = $stmt->fetch();
if ($row) {
    $offline_timeout = (int)$row['setting_value'];
}

// ========== DEVICE YANG DIPILIH UNTUK TRACKING ==========
$selected_device = $_GET['track_device'] ?? '';

// ========== FILTER UNTUK TABEL DEVICE ==========
$device_search = isset($_GET['device_search']) ? trim($_GET['device_search']) : '';

// ========== SORTING UNTUK TABEL DEVICE ==========
$allowed_sort_columns = ['device_id', 'device_name', 'employee_name', 'department', 'phone_number', 'is_active', 'last_used', 'created_at'];
$sort_by = isset($_GET['sort_by']) && in_array($_GET['sort_by'], $allowed_sort_columns) ? $_GET['sort_by'] : 'employee_name';
$sort_order = isset($_GET['sort_order']) && strtoupper($_GET['sort_order']) == 'ASC' ? 'ASC' : 'DESC';
$opposite_order = ($sort_order == 'ASC') ? 'DESC' : 'ASC';

// ========== PAGINATION UNTUK TABEL DEVICE ==========
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
$offset = ($page - 1) * $per_page;

$allowed_per_page = [5, 10, 25, 50, 100];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 10;
}

// ========== AMBIL DAFTAR DEVICE YANG BOLEH DILIHAT USER ==========
// Jika admin, bisa lihat semua device
// Jika bukan admin, ambil dari device_ids, jika kosong maka tidak ada akses
$allowed_device_ids = [];
$device_filter_sql = "";
$access_params = [];

if ($current_user['role'] !== 'admin') {
    $device_ids_str = $current_user['device_ids'] ?? '';
    if (!empty($device_ids_str)) {
        // Coba parse sebagai JSON dulu
        $allowed_device_ids = json_decode($device_ids_str, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            // Jika bukan JSON, coba sebagai comma separated
            $allowed_device_ids = array_map('trim', explode(',', $device_ids_str));
        }
        // Filter kosong
        $allowed_device_ids = array_filter($allowed_device_ids);
        
        if (!empty($allowed_device_ids)) {
            $placeholders = implode(',', array_fill(0, count($allowed_device_ids), '?'));
            $device_filter_sql = "AND device_id IN ($placeholders)";
            $access_params = array_values($allowed_device_ids);
        } else {
            // User tidak punya akses ke device manapun
            $device_filter_sql = "AND 1=0";
        }
    } else {
        // User tidak punya akses ke device manapun
        $device_filter_sql = "AND 1=0";
    }
}

// ========== BUILD WHERE CLAUSE UNTUK TABEL DEVICE ==========
$where_conditions = [];
$params = [];

// Filter akses device (gunakan parameter terpisah)
if ($device_filter_sql) {
    $where_conditions[] = str_replace('AND', '', $device_filter_sql);
    foreach ($access_params as $i => $did) {
        $params[":access_device_$i"] = $did;
    }
}

// Pencarian di tabel device
if (!empty($device_search)) {
    $where_conditions[] = "(device_id LIKE :search OR employee_name LIKE :search OR department LIKE :search OR device_name LIKE :search OR phone_number LIKE :search)";
    $params[':search'] = "%$device_search%";
}

$where_sql = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// ========== AMBIL DATA DEVICE API KEYS UNTUK TABEL ==========
// Hitung total
$count_sql = "SELECT COUNT(*) as total FROM device_api_keys $where_sql";
$stmt = $db->prepare($count_sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$total_devices = $stmt->fetch()['total'];
$total_pages = ceil($total_devices / $per_page);

// Query data dengan sorting dan pagination
$sql = "SELECT * FROM device_api_keys 
        $where_sql 
        ORDER BY $sort_by $sort_order 
        LIMIT :limit OFFSET :offset";

$stmt = $db->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$devices = $stmt->fetchAll();

// ========== AMBIL LOKASI TERBARU UNTUK SEMUA DEVICE ==========
$latest_locations = [];
if (!empty($devices)) {
    $device_ids_list = array_column($devices, 'device_id');
    $placeholders = implode(',', array_fill(0, count($device_ids_list), '?'));
    
    $loc_sql = "SELECT l1.device_id, l1.latitude, l1.longitude, l1.speed, l1.battery_level, 
                       l1.device_timestamp, l1.is_charging, l1.battery_status,
                       COALESCE(dk.employee_name, l1.device_id) as employee_name,
                       dk.department
                FROM gps_locations l1 
                LEFT JOIN device_api_keys dk ON l1.device_id = dk.device_id
                INNER JOIN (
                    SELECT device_id, MAX(device_timestamp) as max_time 
                    FROM gps_locations 
                    WHERE device_id IN ($placeholders)
                    GROUP BY device_id
                ) l2 ON l1.device_id = l2.device_id AND l1.device_timestamp = l2.max_time";
    
    $stmt = $db->prepare($loc_sql);
    foreach ($device_ids_list as $i => $did) {
        $stmt->bindValue($i + 1, $did);
    }
    $stmt->execute();
    $latest_locations_raw = $stmt->fetchAll();
    
    // Index by device_id untuk akses cepat
    $latest_locations = [];
    foreach ($latest_locations_raw as $loc) {
        $latest_locations[$loc['device_id']] = $loc;
    }
}

// ========== AMBIL DATA UNTUK DEVICE YANG SEDANG DI-TRACK ==========
$track_stats = [
    'total_points' => 0,
    'avg_speed' => 0,
    'max_speed' => 0,
    'avg_battery' => 0,
    'min_battery' => 100,
    'first_time' => null,
    'last_time' => null,
    'is_online' => false,
    'device_name' => '',
    'employee_name' => '',
    'department' => '',
    'phone_number' => '',
    'api_key' => '',
    'is_active' => false
];

if (!empty($selected_device)) {
    // Cek apakah user memiliki akses ke device ini
    $has_access = false;
    if ($current_user['role'] === 'admin') {
        $has_access = true;
    } else {
        $has_access = in_array($selected_device, $allowed_device_ids);
    }
    
    if ($has_access) {
        // Ambil info device dari device_api_keys
        $stmt = $db->prepare("SELECT * FROM device_api_keys WHERE device_id = :device_id");
        $stmt->execute([':device_id' => $selected_device]);
        $device_info = $stmt->fetch();
        
        if ($device_info) {
            $track_stats['device_name'] = $device_info['device_name'] ?? '';
            $track_stats['employee_name'] = $device_info['employee_name'] ?? '';
            $track_stats['department'] = $device_info['department'] ?? '';
            $track_stats['phone_number'] = $device_info['phone_number'] ?? '';
            $track_stats['api_key'] = $device_info['api_key'] ?? '';
            $track_stats['is_active'] = $device_info['is_active'] ?? false;
        }
        
        // Ambil statistik lokasi untuk tracking
        $stats_sql = "SELECT 
                        COUNT(*) as total_points,
                        ROUND(AVG(speed), 1) as avg_speed,
                        MAX(speed) as max_speed,
                        ROUND(AVG(battery_level), 0) as avg_battery,
                        MIN(battery_level) as min_battery,
                        MIN(device_timestamp) as first_time,
                        MAX(device_timestamp) as last_time
                      FROM gps_locations 
                      WHERE device_id = :device_id";
        $stmt = $db->prepare($stats_sql);
        $stmt->execute([':device_id' => $selected_device]);
        $stats_data = $stmt->fetch();
        
        if ($stats_data && $stats_data['total_points'] > 0) {
            $track_stats['total_points'] = $stats_data['total_points'];
            $track_stats['avg_speed'] = $stats_data['avg_speed'];
            $track_stats['max_speed'] = $stats_data['max_speed'];
            $track_stats['avg_battery'] = $stats_data['avg_battery'];
            $track_stats['min_battery'] = $stats_data['min_battery'];
            $track_stats['first_time'] = $stats_data['first_time'];
            $track_stats['last_time'] = $stats_data['last_time'];
            
            $last_time = strtotime($track_stats['last_time']);
            $track_stats['is_online'] = (time() - $last_time) <= $offline_timeout;
        }
    }
}

// ========== HITUNG STATISTIK UNTUK CARD ==========
$total_active = 0;
$online_count = 0;

if (!empty($devices)) {
    // Hitung device aktif dari data yang sudah difilter
    foreach ($devices as $d) {
        if ($d['is_active']) $total_active++;
    }
    
    // Hitung device online dari lokasi terbaru
    foreach ($latest_locations as $loc) {
        $timestamp = strtotime($loc['device_timestamp']);
        if ((time() - $timestamp) <= $offline_timeout) {
            $online_count++;
        }
    }
}

// ========== AMBIL SEMUA DEVICE UNTUK DROPDOWN TRACKING (HANYA YANG BOLEH DILIHAT) ==========
$track_device_sql = "SELECT device_id, employee_name FROM device_api_keys WHERE 1=1";
$track_params = [];

if ($current_user['role'] !== 'admin') {
    if (!empty($allowed_device_ids)) {
        $placeholders = implode(',', array_fill(0, count($allowed_device_ids), '?'));
        $track_device_sql .= " AND device_id IN ($placeholders)";
        $track_params = array_values($allowed_device_ids);
    } else {
        $track_device_sql .= " AND 1=0";
    }
}
$track_device_sql .= " ORDER BY employee_name, device_id";
$stmt = $db->prepare($track_device_sql);
$stmt->execute($track_params);
$all_devices = $stmt->fetchAll();

// ========== FUNGSI SORTING ==========
function sortUrl($column, $current_sort, $current_order, $opposite_order) {
    $params = $_GET;
    $params['sort_by'] = $column;
    if ($current_sort == $column) {
        $params['sort_order'] = $opposite_order;
    } else {
        $params['sort_order'] = 'DESC';
    }
    $params['page'] = 1;
    return '?' . http_build_query($params);
}

function sortIcon($column, $current_sort, $current_order) {
    if ($current_sort != $column) {
        return '<i class="fas fa-sort" style="opacity:0.3; margin-left:5px;"></i>';
    }
    if ($current_order == 'ASC') {
        return '<i class="fas fa-sort-up" style="margin-left:5px; color:#4CAF50;"></i>';
    }
    return '<i class="fas fa-sort-down" style="margin-left:5px; color:#4CAF50;"></i>';
}

// ========== AMBIL SERVER URL UNTUK COPY ==========
$server_url = 'http://192.168.204.195';
$stmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'server_url'");
$row = $stmt->fetch();
if ($row) {
    $server_url = $row['setting_value'];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Live Track - GPS Tracking System</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        /* (CSS sama seperti sebelumnya - tidak berubah) */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; padding: 20px; }
        .dashboard-container { max-width: 1600px; margin: 0 auto; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .stat-card { background: white; border-radius: 16px; padding: 20px; display: flex; align-items: center; gap: 18px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); transition: transform 0.2s, box-shadow 0.2s; }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.12); }
        .stat-icon { width: 55px; height: 55px; border-radius: 14px; display: flex; align-items: center; justify-content: center; }
        .stat-icon i { font-size: 24px; color: white; }
        .stat-info h3 { font-size: 12px; color: #888; margin-bottom: 5px; }
        .stat-info .value { font-size: 28px; font-weight: bold; color: #1a1a2e; }
        .stat-info .trend { font-size: 11px; margin-top: 5px; }
        .main-grid { display: grid; grid-template-columns: 1fr 400px; gap: 20px; margin-bottom: 25px; }
        .map-card { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .map-card h2 { font-size: 16px; margin-bottom: 15px; display: flex; align-items: center; gap: 10px; padding-bottom: 12px; border-bottom: 2px solid #f0f2f5; }
        .map-card h2 i { color: #667eea; }
        #trackMap { height: 450px; border-radius: 12px; width: 100%; }
        .info-card { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .info-card h2 { font-size: 16px; margin-bottom: 15px; display: flex; align-items: center; gap: 10px; padding-bottom: 12px; border-bottom: 2px solid #f0f2f5; }
        .info-card h2 i { color: #667eea; }
        .device-info { background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%); color: white; border-radius: 12px; padding: 18px; margin-bottom: 20px; }
        .device-info h3 { font-size: 18px; margin-bottom: 5px; word-break: break-all; }
        .device-info .status { font-size: 12px; margin-top: 8px; }
        .status.online { color: #4CAF50; }
        .status.offline { color: #f44336; }
        .info-detail { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-top: 15px; }
        .info-item { background: #f8f9fa; padding: 10px; border-radius: 10px; text-align: center; }
        .info-item .label { font-size: 11px; color: #888; margin-bottom: 5px; }
        .info-item .value { font-size: 16px; font-weight: bold; color: #1a1a2e; }
        .alert-time { background: #fff3e0; border-left: 4px solid #ff9800; padding: 12px; border-radius: 8px; margin-top: 15px; font-size: 12px; }
        .track-filter-card { background: white; border-radius: 16px; padding: 20px; margin-bottom: 25px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); border-left: 4px solid #4CAF50; }
        .track-filter-bar { display: flex; gap: 15px; align-items: flex-end; flex-wrap: wrap; }
        .track-filter-group { display: flex; flex-direction: column; gap: 6px; }
        .track-filter-group label { font-size: 12px; font-weight: 600; color: #555; }
        .track-filter-group select { padding: 10px 15px; border: 1px solid #ddd; border-radius: 8px; font-size: 13px; min-width: 260px; background: white; }
        .btn-track-filter { background: linear-gradient(135deg, #4CAF50, #45a049); color: white; border: none; padding: 10px 25px; border-radius: 8px; cursor: pointer; font-size: 13px; }
        .btn-refresh { background: #2196F3; color: white; border: none; padding: 10px 25px; border-radius: 8px; cursor: pointer; font-size: 13px; display: inline-flex; align-items: center; gap: 8px; }
        .data-card { background: white; border-radius: 16px; padding: 20px; margin-top: 25px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .data-card h2 { font-size: 16px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; padding-bottom: 12px; border-bottom: 2px solid #f0f2f5; }
        .data-card h2 i { color: #667eea; }
        .table-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .entries-info { font-size: 13px; color: #666; }
        .per-page-select { display: flex; align-items: center; gap: 8px; }
        .per-page-select select { padding: 6px 10px; border: 1px solid #ddd; border-radius: 6px; font-size: 13px; background: white; cursor: pointer; }
        .search-box { display: flex; gap: 10px; align-items: center; }
        .search-box input { padding: 8px 15px; border: 1px solid #ddd; border-radius: 8px; font-size: 13px; width: 250px; }
        .search-box button { background: #667eea; color: white; border: none; padding: 8px 15px; border-radius: 8px; cursor: pointer; }
        .table-container { overflow-x: auto; border-radius: 12px; border: 1px solid #eee; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: #f8f9fa; font-weight: 600; color: #555; padding: 12px; text-align: left; cursor: pointer; white-space: nowrap; }
        th:hover { background: #e9ecef; }
        td { padding: 12px; border-bottom: 1px solid #eee; color: #333; vertical-align: middle; }
        tr:hover { background: #f8f9fa; }
        .status-active { display: inline-block; padding: 3px 10px; background: #4CAF50; color: white; border-radius: 20px; font-size: 11px; }
        .status-inactive { display: inline-block; padding: 3px 10px; background: #f44336; color: white; border-radius: 20px; font-size: 11px; }
        .status-online { display: inline-block; padding: 3px 10px; background: #c6f6d5; color: #22543d; border-radius: 20px; font-size: 11px; }
        .status-offline { display: inline-block; padding: 3px 10px; background: #fed7d7; color: #742a2a; border-radius: 20px; font-size: 11px; }
        .status-no-data { display: inline-block; padding: 3px 10px; background: #e2e8f0; color: #4a5568; border-radius: 20px; font-size: 11px; }
        .btn-copy-url { background: #4CAF50; color: white; border: none; padding: 5px 10px; border-radius: 4px; cursor: pointer; font-size: 11px; }
        .btn-track-table { background: #2196F3; color: white; border: none; padding: 5px 10px; border-radius: 4px; cursor: pointer; font-size: 11px; margin-right: 5px; }
        .badge-count { background: #667eea; color: white; padding: 2px 8px; border-radius: 20px; font-size: 11px; margin-left: 8px; }
        .pagination-container { display: flex; justify-content: space-between; align-items: center; margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee; flex-wrap: wrap; gap: 15px; }
        .pagination { display: flex; gap: 5px; flex-wrap: wrap; }
        .page-btn { min-width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; padding: 0 10px; border: 1px solid #ddd; background: white; color: #555; border-radius: 8px; cursor: pointer; font-size: 13px; transition: all 0.2s; }
        .page-btn:hover { background: #667eea; border-color: #667eea; color: white; }
        .page-btn.active { background: #667eea; border-color: #667eea; color: white; }
        .page-btn.disabled { opacity: 0.5; cursor: not-allowed; }
        .no-data { text-align: center; padding: 50px; color: #999; }
        .refresh-indicator { position: fixed; bottom: 20px; right: 20px; background: rgba(0,0,0,0.8); color: white; padding: 8px 15px; border-radius: 30px; font-size: 12px; z-index: 1000; backdrop-filter: blur(10px); }
        @media (max-width: 1024px) { .main-grid { grid-template-columns: 1fr; } }
        @media (max-width: 768px) { body { padding: 12px; } .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 12px; } .stat-card { padding: 12px; } .stat-icon { width: 40px; height: 40px; } .stat-icon i { font-size: 18px; } .stat-info .value { font-size: 20px; } .track-filter-bar { flex-direction: column; align-items: stretch; } .track-filter-group select { width: 100%; } th, td { padding: 8px; font-size: 11px; } .table-header { flex-direction: column; align-items: stretch; } .search-box { width: 100%; } .search-box input { flex: 1; } .pagination-container { flex-direction: column; align-items: center; } }
    </style>
</head>
<body>
<div class="dashboard-container">
    
    <!-- STATISTIK CARD -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                <i class="fas fa-microchip"></i>
            </div>
            <div class="stat-info">
                <h3>TOTAL DEVICE</h3>
                <div class="value"><?= number_format($total_devices) ?></div>
                <div class="trend">Device terdaftar</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50, #45a049);">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-info">
                <h3>DEVICE AKTIF</h3>
                <div class="value"><?= number_format($total_active) ?></div>
                <div class="trend">Status Active = Ya</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: linear-gradient(135deg, #2196F3, #1976D2);">
                <i class="fas fa-map-marker-alt"></i>
            </div>
            <div class="stat-info">
                <h3>DEVICE ONLINE</h3>
                <div class="value"><?= number_format($online_count) ?></div>
                <div class="trend">Mengirim data GPS</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon" style="background: linear-gradient(135deg, #FF9800, #F57C00);">
                <i class="fas fa-user-shield"></i>
            </div>
            <div class="stat-info">
                <h3>AKSES</h3>
                <div class="value"><?= ucfirst($current_user['role']) ?></div>
                <div class="trend"><?= $is_admin ? 'Admin (Full Access)' : 'User (Terbatas)' ?></div>
            </div>
        </div>
    </div>
    
    <!-- FILTER UNTUK TRACKING -->
    <div class="track-filter-card">
        <div class="track-filter-bar">
            <div class="track-filter-group">
                <label><i class="fas fa-microchip"></i> Pilih Device untuk Tracking Live</label>
                <select id="trackDeviceSelect">
                    <option value="">-- Pilih Device --</option>
                    <?php foreach ($all_devices as $device): ?>
                    <option value="<?= htmlspecialchars($device['device_id']) ?>" 
                        <?= $selected_device == $device['device_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($device['employee_name'] ?? $device['device_id']) ?> (<?= htmlspecialchars($device['device_id']) ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="track-filter-group">
                <label>&nbsp;</label>
                <button class="btn-track-filter" id="startTrackBtn">
                    <i class="fas fa-play"></i> Mulai Tracking
                </button>
            </div>
            <div class="track-filter-group">
                <label>&nbsp;</label>
                <button class="btn-refresh" id="refreshMapBtn">
                    <i class="fas fa-sync-alt"></i> Refresh Peta
                </button>
            </div>
        </div>
    </div>
    
    <!-- MAP & INFO PANEL -->
    <div class="main-grid">
        <div class="map-card">
            <h2><i class="fas fa-map-marked-alt"></i> Live Tracking 
                <?php if (!empty($selected_device)): ?>
                <span class="badge-count"><?= htmlspecialchars($track_stats['employee_name'] ?: $selected_device) ?></span>
                <?php endif; ?>
            </h2>
            <div id="trackMap"></div>
        </div>
        
        <div class="info-card">
            <h2><i class="fas fa-info-circle"></i> Informasi Device</h2>
            
            <?php if (!empty($selected_device)): ?>
            <div class="device-info">
                <h3><i class="fas fa-microchip"></i> <?= htmlspecialchars($selected_device) ?></h3>
                <?php if ($track_stats['employee_name']): ?>
                <p><i class="fas fa-user"></i> <?= htmlspecialchars($track_stats['employee_name']) ?></p>
                <?php endif; ?>
                <?php if ($track_stats['department']): ?>
                <p><i class="fas fa-building"></i> <?= htmlspecialchars($track_stats['department']) ?></p>
                <?php endif; ?>
                <?php if ($track_stats['phone_number']): ?>
                <p><i class="fas fa-phone"></i> <?= htmlspecialchars($track_stats['phone_number']) ?></p>
                <?php endif; ?>
                <div class="status <?= $track_stats['is_online'] ? 'online' : 'offline' ?>">
                    <i class="fas <?= $track_stats['is_online'] ? 'fa-circle' : 'fa-circle' ?>"></i>
                    <?= $track_stats['is_online'] ? 'ONLINE' : 'OFFLINE' ?>
                    <?php if (!$track_stats['is_online'] && $track_stats['last_time']): ?>
                    (Offline > <?= $offline_timeout ?> detik)
                    <?php endif; ?>
                </div>
                <?php if (!$track_stats['is_active']): ?>
                <div class="status offline" style="margin-top: 5px;">
                    <i class="fas fa-ban"></i> Device Nonaktif
                </div>
                <?php endif; ?>
            </div>
            
            <div class="info-detail">
                <div class="info-item">
                    <div class="label"><i class="fas fa-database"></i> Total Data</div>
                    <div class="value"><?= number_format($track_stats['total_points']) ?></div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-tachometer-alt"></i> Max Speed</div>
                    <div class="value"><?= $track_stats['max_speed'] ?> km/h</div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-battery-full"></i> Rata Baterai</div>
                    <div class="value"><?= $track_stats['avg_battery'] ?>%</div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-clock"></i> Terakhir Update</div>
                    <div class="value" style="font-size: 12px;"><?= $track_stats['last_time'] ? date('H:i:s', strtotime($track_stats['last_time'])) : '-' ?></div>
                </div>
            </div>
            
            <?php if ($track_stats['first_time'] && $track_stats['last_time']): ?>
            <div class="alert-time">
                <i class="fas fa-calendar-alt"></i> Periode data: <br>
                <strong><?= date('d/m/Y H:i:s', strtotime($track_stats['first_time'])) ?></strong> s/d <br>
                <strong><?= date('d/m/Y H:i:s', strtotime($track_stats['last_time'])) ?></strong>
            </div>
            <?php endif; ?>
            
            <?php else: ?>
            <div style="text-align: center; padding: 40px; color: #999;">
                <i class="fas fa-microchip" style="font-size: 48px; opacity: 0.3;"></i>
                <p style="margin-top: 10px;">Pilih device dari dropdown di atas</p>
                <p style="font-size: 12px; margin-top: 5px;">Klik "Mulai Tracking" untuk mulai monitoring</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- DATA TABLE - DAFTAR SEMUA DEVICE -->
    <div class="data-card">
        <h2><i class="fas fa-list"></i> Daftar Device</h2>
        
        <div class="table-header">
            <div class="entries-info">
                Menampilkan <strong><?= $offset + 1 ?></strong> - <strong><?= min($offset + $per_page, $total_devices) ?></strong> 
                dari <strong><?= number_format($total_devices) ?></strong> device
            </div>
            <div class="per-page-select">
                <label>Tampilkan</label>
                <select id="perPageSelect">
                    <option value="5" <?= $per_page == 5 ? 'selected' : '' ?>>5</option>
                    <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10</option>
                    <option value="25" <?= $per_page == 25 ? 'selected' : '' ?>>25</option>
                    <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50</option>
                    <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100</option>
                </select>
                <label>device</label>
            </div>
            <div class="search-box">
                <input type="text" id="searchInput" placeholder="🔍 Cari Device ID, Nama, Departemen..." value="<?= htmlspecialchars($device_search) ?>">
                <button id="searchBtn"><i class="fas fa-search"></i></button>
                <?php if (!empty($device_search)): ?>
                <button id="clearSearchBtn" style="background:#718096;"><i class="fas fa-times"></i> Clear</button>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="table-container">
            <?php if (count($devices) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th onclick="window.location.href='<?= sortUrl('device_id', $sort_by, $sort_order, $opposite_order) ?>&device_search=<?= urlencode($device_search) ?>'">
                            Device ID <?= sortIcon('device_id', $sort_by, $sort_order) ?>
                        </th>
                        <th onclick="window.location.href='<?= sortUrl('device_name', $sort_by, $sort_order, $opposite_order) ?>&device_search=<?= urlencode($device_search) ?>'">
                            Device Name <?= sortIcon('device_name', $sort_by, $sort_order) ?>
                        </th>
                        <th onclick="window.location.href='<?= sortUrl('employee_name', $sort_by, $sort_order, $opposite_order) ?>&device_search=<?= urlencode($device_search) ?>'">
                            Nama Karyawan <?= sortIcon('employee_name', $sort_by, $sort_order) ?>
                        </th>
                        <th onclick="window.location.href='<?= sortUrl('department', $sort_by, $sort_order, $opposite_order) ?>&device_search=<?= urlencode($device_search) ?>'">
                            Departemen <?= sortIcon('department', $sort_by, $sort_order) ?>
                        </th>
                        <th onclick="window.location.href='<?= sortUrl('phone_number', $sort_by, $sort_order, $opposite_order) ?>&device_search=<?= urlencode($device_search) ?>'">
                            No. Telepon <?= sortIcon('phone_number', $sort_by, $sort_order) ?>
                        </th>
                        <th onclick="window.location.href='<?= sortUrl('is_active', $sort_by, $sort_order, $opposite_order) ?>&device_search=<?= urlencode($device_search) ?>'">
                            Status Device <?= sortIcon('is_active', $sort_by, $sort_order) ?>
                        </th>
                        <th>Status GPS</th>
                        <th>Lokasi Terakhir</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($devices as $device): 
                        $loc = $latest_locations[$device['device_id']] ?? null;
                        $is_online = false;
                        $last_time_str = '-';
                        $last_coord = '-';
                        if ($loc) {
                            $timestamp = strtotime($loc['device_timestamp']);
                            $is_online = (time() - $timestamp) <= $offline_timeout;
                            $last_time_str = date('d/m/Y H:i:s', $timestamp);
                            $last_coord = number_format($loc['latitude'], 6) . ', ' . number_format($loc['longitude'], 6);
                        }
                    ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($device['device_id']) ?></strong></td>
                        <td><?= htmlspecialchars($device['device_name'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($device['employee_name'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($device['department'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($device['phone_number'] ?? '-') ?></td>
                        <td>
                            <?php if ($device['is_active']): ?>
                            <span class="status-active">Aktif</span>
                            <?php else: ?>
                            <span class="status-inactive">Nonaktif</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($loc): ?>
                                <?php if ($is_online): ?>
                                <span class="status-online"><i class="fas fa-circle" style="font-size: 8px;"></i> Online</span>
                                <?php else: ?>
                                <span class="status-offline"><i class="fas fa-circle" style="font-size: 8px;"></i> Offline</span>
                                <?php endif; ?>
                            <?php else: ?>
                            <span class="status-no-data">No Data</span>
                            <?php endif; ?>
                        </td>
                        <td style="font-size: 11px;">
                            <?php if ($loc): ?>
                            <?= $last_coord ?><br>
                            <small><?= $last_time_str ?></small>
                            <?php else: ?>
                            -
                            <?php endif; ?>
                        </td>
                        <td>
                            <button class="btn-track-table" onclick="trackDevice('<?= htmlspecialchars($device['device_id']) ?>')" title="Track Device ini">
                                <i class="fas fa-map-marker-alt"></i> Track
                            </button>
                            <?php if ($is_admin && $device['api_key']): ?>
                            <?php 
                            $full_url = $server_url . "/tracker/api/v1/location.php?device_id=" . urlencode($device['device_id']) . "&api_key=" . urlencode($device['api_key']);
                            ?>
                            <button class="btn-copy-url" onclick="copyToClipboard('<?= addslashes($full_url) ?>', '<?= htmlspecialchars($device['employee_name'] ?? $device['device_id']) ?>')" title="Copy URL API">
                                <i class="fas fa-copy"></i>
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="no-data">
                <i class="fas fa-microchip" style="font-size: 48px; opacity: 0.3;"></i>
                <p style="margin-top: 10px;">Tidak ada device yang tersedia</p>
                <?php if ($current_user['role'] !== 'admin'): ?>
                <p style="font-size: 12px; margin-top: 5px;">Admin belum memberikan akses device ke akun Anda.</p>
                <p style="font-size: 12px;">Silakan hubungi admin untuk menambahkan device_ids ke user Anda.</p>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        
        <?php if ($total_pages > 1): ?>
        <div class="pagination-container">
            <div class="page-info">Halaman <?= $page ?> dari <?= $total_pages ?></div>
            <div class="pagination">
                <button class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>" onclick="goToPage(<?= $page - 1 ?>)">
                    <i class="fas fa-chevron-left"></i> Prev
                </button>
                <?php
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);
                if ($start_page > 1) {
                    echo '<button class="page-btn" onclick="goToPage(1)">1</button>';
                    if ($start_page > 2) echo '<span style="padding: 0 5px;">...</span>';
                }
                for ($i = $start_page; $i <= $end_page; $i++) {
                    $active = $i == $page ? 'active' : '';
                    echo '<button class="page-btn ' . $active . '" onclick="goToPage(' . $i . ')">' . $i . '</button>';
                }
                if ($end_page < $total_pages) {
                    if ($end_page < $total_pages - 1) echo '<span style="padding: 0 5px;">...</span>';
                    echo '<button class="page-btn" onclick="goToPage(' . $total_pages . ')">' . $total_pages . '</button>';
                }
                ?>
                <button class="page-btn <?= $page >= $total_pages ? 'disabled' : '' ?>" onclick="goToPage(<?= $page + 1 ?>)">
                    Next <i class="fas fa-chevron-right"></i>
                </button>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="refresh-indicator" id="refreshIndicator">
    <i class="fas fa-sync-alt fa-spin"></i> <span id="countdown">30</span> detik
</div>

<script>
    // ========== VARIABEL ==========
    var map = null;
    var marker = null;
    var polyline = null;
    var trackPoints = [];
    var refreshInterval = null;
    var countdown = 30;
    var selectedDevice = '<?= addslashes($selected_device) ?>';
    var offlineTimeout = <?= $offline_timeout ?>;
    
    // ========== INIT MAP ==========
    function initMap(lat, lng) {
        if (map === null) {
            map = L.map('trackMap').setView([lat, lng], 15);
            L.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png', {
                attribution: '&copy; OSM',
                subdomains: 'abcd',
                maxZoom: 19
            }).addTo(map);
        } else {
            map.setView([lat, lng], 15);
        }
    }
    
    // ========== TAMBAHAN VARIABEL BARU ==========
    var historyMarkers = null;

    // ========== UPDATE MAP DENGAN DATA (VERSI BARU) ==========
    function updateMapWithData(data) {
        if (!data || data.length === 0) {
            if (marker) map.removeLayer(marker);
            if (polyline) map.removeLayer(polyline);
            if (historyMarkers) map.removeLayer(historyMarkers);
            marker = null;
            polyline = null;
            trackPoints = [];
            return;
        }
        
        // Buat atau bersihkan layer titik riwayat
        if (!historyMarkers) {
            historyMarkers = L.layerGroup().addTo(map);
        } else {
            historyMarkers.clearLayers();
        }
        
        // Urutkan data dari waktu terlama ke terbaru
        var sortedData = [...data].sort((a, b) => 
            new Date(a.device_timestamp) - new Date(b.device_timestamp)
        );
        
        var lastPoint = sortedData[sortedData.length - 1];
        var lastLat = parseFloat(lastPoint.latitude);
        var lastLng = parseFloat(lastPoint.longitude);
        
        trackPoints = [];
        
        // Looping untuk membuat rute dan titik-titik kecil di sepanjang jalan
        sortedData.forEach(function(point, index) {
            var lat = parseFloat(point.latitude);
            var lng = parseFloat(point.longitude);
            
            // Masukkan ke array rute (garis)
            trackPoints.push([lat, lng]);
            
            // JANGAN buat titik kecil untuk lokasi terakhir (karena akan ditimpa marker utama)
            if (index < sortedData.length - 1) {
                var pointTime = new Date(point.device_timestamp).toLocaleString('id-ID');
                
                // Buat titik kecil (circle)
                var circle = L.circleMarker([lat, lng], {
                    radius: 4,               // Ukuran titik
                    fillColor: '#FF9800',    // Warna oranye
                    color: '#ffffff',        // Garis tepi putih
                    weight: 1,
                    opacity: 1,
                    fillOpacity: 0.9
                });
                
                // Info yang muncul saat titik kecil diklik
                var popupContent = `<div style="font-size:12px; min-width:150px;">
                    <strong>Titik Riwayat #${index + 1}</strong><br>
                    <i class="fas fa-clock"></i> ${pointTime}<br>
                    <i class="fas fa-tachometer-alt"></i> Speed: ${point.speed} km/h<br>
                    <i class="fas fa-battery-half"></i> Baterai: ${point.battery_level}%
                </div>`;
                
                circle.bindPopup(popupContent);
                historyMarkers.addLayer(circle);
            }
        });
        
        // --- PROSES MARKER UTAMA (LOKASI TERAKHIR) ---
        var isOnline = (Date.now() / 1000 - new Date(lastPoint.device_timestamp).getTime() / 1000) <= offlineTimeout;
        var markerColor = isOnline ? '#4CAF50' : '#f44336'; // Hijau jika online, Merah jika offline
        
        var svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="18" height="18">
            <circle cx="10" cy="10" r="8" fill="${markerColor}" stroke="white" stroke-width="2"/>
            ${isOnline ? `<circle cx="10" cy="10" r="8" fill="none" stroke="${markerColor}" stroke-width="1.5" opacity="0.6">
                <animate attributeName="r" values="8;13;8" dur="1.5s" repeatCount="indefinite"/>
                <animate attributeName="opacity" values="0.6;0;0.6" dur="1.5s" repeatCount="indefinite"/>
            </circle>` : ''}
        </svg>`;
        
        var icon = L.divIcon({ html: svg, iconSize: [18, 18], className: 'simple-marker' });
        
        if (marker) {
            marker.setLatLng([lastLat, lastLng]);
            marker.setIcon(icon);
        } else {
            marker = L.marker([lastLat, lastLng], { icon: icon }).addTo(map);
            if (marker.setZIndexOffset) marker.setZIndexOffset(1000); // Pastikan marker utama selalu di depan
        }
        
        var mainPopup = `<div style="min-width:200px;">
            <strong>${lastPoint.device_id} (LOKASI TERAKHIR)</strong><br>
            <i class="fas fa-map-marker-alt"></i> ${lastLat.toFixed(6)}, ${lastLng.toFixed(6)}<br>
            <i class="fas fa-tachometer-alt"></i> Speed: ${lastPoint.speed} km/h<br>
            <i class="fas fa-battery-full"></i> Battery: ${lastPoint.battery_level}%<br>
            <i class="far fa-clock"></i> ${new Date(lastPoint.device_timestamp).toLocaleString('id-ID')}
        </div>`;
        marker.bindPopup(mainPopup);
        
        // --- PROSES GARIS RUTE ---
        if (polyline) {
            map.removeLayer(polyline);
        }
        if (trackPoints.length > 1) {
            polyline = L.polyline(trackPoints, { color: '#667eea', weight: 3, opacity: 0.7 }).addTo(map);
        }
        
        // Fokuskan peta ke rute
        if (trackPoints.length > 1 && map) {
            map.fitBounds(polyline.getBounds(), { padding: [50, 50], maxZoom: 17 });
        } else {
            map.setView([lastLat, lastLng], map.getZoom());
        }
    }
    
    // ========== FETCH DATA UNTUK MAP ==========
    function fetchTrackData() {
        if (!selectedDevice) return;
        
        var limit = 500;
        fetch('../api/v1/get_locations.php?device_id=' + encodeURIComponent(selectedDevice) + '&limit=' + limit)
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data && data.data.length > 0) {
                    updateMapWithData(data.data);
                } else {
                    if (marker) map.removeLayer(marker);
                    if (polyline) map.removeLayer(polyline);
                    marker = null;
                    polyline = null;
                }
            })
            .catch(err => console.error('Fetch error:', err));
    }
    
    // ========== TRACK DEVICE DARI TABEL ==========
    function trackDevice(deviceId) {
        var url = new URL(window.location.href);
        url.searchParams.set('track_device', deviceId);
        url.searchParams.delete('page');
        window.location.href = url.toString();
    }
    
    // ========== COPY URL ==========
    function copyToClipboard(text, deviceName) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function() {
                Swal.fire({
                    icon: 'success',
                    title: 'URL Disalin!',
                    text: 'URL untuk ' + deviceName + ' telah disalin.',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2000,
                    background: '#1a1a2e',
                    color: '#fff'
                });
            }).catch(function() { fallbackCopy(text, deviceName); });
        } else {
            fallbackCopy(text, deviceName);
        }
    }
    
    function fallbackCopy(text, deviceName) {
        var textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.style.position = 'fixed';
        textarea.style.top = '-9999px';
        textarea.style.left = '-9999px';
        document.body.appendChild(textarea);
        textarea.select();
        try {
            var success = document.execCommand('copy');
            document.body.removeChild(textarea);
            if (success) {
                Swal.fire({
                    icon: 'success',
                    title: 'URL Disalin!',
                    text: 'URL untuk ' + deviceName + ' telah disalin.',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2000,
                    background: '#1a1a2e',
                    color: '#fff'
                });
            }
        } catch (err) {
            document.body.removeChild(textarea);
        }
    }
    
    // ========== PAGINATION FUNCTION ==========
    function goToPage(page) {
        if (page < 1 || page > <?= $total_pages ?>) return;
        var url = new URL(window.location.href);
        url.searchParams.set('page', page);
        url.searchParams.set('per_page', document.getElementById('perPageSelect').value);
        url.searchParams.set('sort_by', '<?= $sort_by ?>');
        url.searchParams.set('sort_order', '<?= $sort_order ?>');
        var search = document.getElementById('searchInput').value;
        if (search) url.searchParams.set('device_search', search);
        var trackDevice = document.getElementById('trackDeviceSelect').value;
        if (trackDevice) url.searchParams.set('track_device', trackDevice);
        window.location.href = url.toString();
    }
    
    // ========== EVENT LISTENERS ==========
    document.getElementById('startTrackBtn').addEventListener('click', function() {
        var device = document.getElementById('trackDeviceSelect').value;
        if (device) {
            trackDevice(device);
        } else {
            Swal.fire({
                icon: 'warning',
                title: 'Pilih Device',
                text: 'Silakan pilih device terlebih dahulu!',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 2000,
                background: '#1a1a2e',
                color: '#fff'
            });
        }
    });
    
    document.getElementById('refreshMapBtn').addEventListener('click', function() {
        if (selectedDevice) {
            fetchTrackData();
            countdown = 30;
            document.getElementById('countdown').innerText = countdown;
            Swal.fire({
                icon: 'info',
                title: 'Refresh Peta',
                text: 'Memperbarui posisi terbaru...',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 1500,
                background: '#1a1a2e',
                color: '#fff'
            });
        }
    });
    
    document.getElementById('perPageSelect').addEventListener('change', function() {
        var url = new URL(window.location.href);
        url.searchParams.set('page', 1);
        url.searchParams.set('per_page', this.value);
        url.searchParams.set('sort_by', '<?= $sort_by ?>');
        url.searchParams.set('sort_order', '<?= $sort_order ?>');
        var search = document.getElementById('searchInput').value;
        if (search) url.searchParams.set('device_search', search);
        var trackDevice = document.getElementById('trackDeviceSelect').value;
        if (trackDevice) url.searchParams.set('track_device', trackDevice);
        window.location.href = url.toString();
    });
    
    document.getElementById('searchBtn').addEventListener('click', function() {
        var url = new URL(window.location.href);
        url.searchParams.set('device_search', document.getElementById('searchInput').value);
        url.searchParams.set('page', 1);
        window.location.href = url.toString();
    });
    
    document.getElementById('searchInput').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            document.getElementById('searchBtn').click();
        }
    });
    
    <?php if (!empty($device_search)): ?>
    document.getElementById('clearSearchBtn')?.addEventListener('click', function() {
        var url = new URL(window.location.href);
        url.searchParams.delete('device_search');
        url.searchParams.set('page', 1);
        window.location.href = url.toString();
    });
    <?php endif; ?>
    
    // ========== AUTO REFRESH TIMER ==========
    function startAutoRefresh() {
        if (refreshInterval) clearInterval(refreshInterval);
        refreshInterval = setInterval(function() {
            countdown--;
            document.getElementById('countdown').innerText = countdown;
            if (countdown <= 0) {
                countdown = 30;
                if (selectedDevice) {
                    fetchTrackData();
                }
            }
        }, 1000);
    }
    
    // ========== INITIAL LOAD ==========
    if (selectedDevice) {
        fetch('../api/v1/get_locations.php?device_id=' + encodeURIComponent(selectedDevice) + '&limit=1')
            .then(response => response.json())
            .then(data => {
                if (data.success && data.data && data.data.length > 0) {
                    var last = data.data[0];
                    initMap(parseFloat(last.latitude), parseFloat(last.longitude));
                    fetchTrackData();
                } else {
                    initMap(-7.6878878, 109.0504579);
                }
            })
            .catch(err => {
                initMap(-7.6878878, 109.0504579);
            });
        
        startAutoRefresh();
    } else {
        initMap(-7.6878878, 109.0504579);
    }
    
    document.addEventListener('visibilitychange', function() {
        if (!document.hidden && selectedDevice) {
            fetchTrackData();
            countdown = 30;
            document.getElementById('countdown').innerText = countdown;
        }
    });
</script>
</body>
</html>