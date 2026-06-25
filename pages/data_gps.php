<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$current_user = $auth->getCurrentUser();
$is_admin = ($current_user['role'] === 'admin');

// ========== PROSES HAPUS DATA ==========
$message = '';
$error = '';

// Hapus single data
if ($is_admin && isset($_GET['delete_id']) && !empty($_GET['delete_id'])) {
    $delete_id = (int)$_GET['delete_id'];
    
    $check = $db->prepare("SELECT device_timestamp, DATEDIFF(NOW(), device_timestamp) as days_old FROM gps_locations WHERE id = :id");
    $check->execute([':id' => $delete_id]);
    $data = $check->fetch();
    
    if ($data) {
        if ($data['days_old'] >= 15) {
            $stmt = $db->prepare("DELETE FROM gps_locations WHERE id = :id");
            if ($stmt->execute([':id' => $delete_id])) {
                $message = "Data ID $delete_id berhasil dihapus!";
            } else {
                $error = "Gagal menghapus data!";
            }
        } else {
            $error = "Data hanya bisa dihapus jika berusia minimal 15 hari. Data ini berusia " . $data['days_old'] . " hari.";
        }
    } else {
        $error = "Data tidak ditemukan!";
    }
}

// Hapus massal
if ($is_admin && isset($_POST['mass_delete']) && $_POST['mass_delete'] == '1') {
    $device_filter = $_POST['device_filter'] ?? '';
    $days_old = (int)($_POST['days_old'] ?? 15);
    
    $sql = "DELETE FROM gps_locations WHERE DATEDIFF(NOW(), device_timestamp) >= :days_old";
    $params = [':days_old' => $days_old];
    
    if (!empty($device_filter)) {
        $sql .= " AND device_id = :device_id";
        $params[':device_id'] = $device_filter;
    }
    
    $stmt = $db->prepare($sql);
    if ($stmt->execute($params)) {
        $deleted = $stmt->rowCount();
        $message = "Berhasil menghapus $deleted data (usia > $days_old hari)";
    } else {
        $error = "Gagal menghapus data!";
    }
}

// ========== SORTING ==========
$allowed_sort_columns = ['id', 'device_id', 'latitude', 'longitude', 'speed', 'altitude', 'battery_level', 'is_charging', 'device_timestamp', 'days_old'];
$sort_by = isset($_GET['sort_by']) && in_array($_GET['sort_by'], $allowed_sort_columns) ? $_GET['sort_by'] : 'device_timestamp';
$sort_order = isset($_GET['sort_order']) && strtoupper($_GET['sort_order']) == 'ASC' ? 'ASC' : 'DESC';
$opposite_order = ($sort_order == 'ASC') ? 'DESC' : 'ASC';

// ========== PAGINATION ==========
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 25;
$offset = ($page - 1) * $per_page;

$allowed_per_page = [10, 25, 50, 100, 250, 500];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 25;
}

$device_filter = $_GET['device_id'] ?? '';

$sql_count = "SELECT COUNT(*) as total FROM gps_locations WHERE 1=1";
$params_count = [];

if (!empty($device_filter)) {
    $sql_count .= " AND device_id = :device_id";
    $params_count[':device_id'] = $device_filter;
}

$stmt = $db->prepare($sql_count);
foreach ($params_count as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$total_records = $stmt->fetch()['total'];
$total_pages = ceil($total_records / $per_page);

// ========== QUERY DENGAN SORTING ==========
$sql = "SELECT *, DATEDIFF(NOW(), device_timestamp) as days_old FROM gps_locations WHERE 1=1";
if (!empty($device_filter)) {
    $sql .= " AND device_id = :device_id";
}
$sql .= " ORDER BY $sort_by $sort_order LIMIT :limit OFFSET :offset";

$stmt = $db->prepare($sql);
if (!empty($device_filter)) {
    $stmt->bindValue(':device_id', $device_filter);
}
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$locations = $stmt->fetchAll();

// Ambil daftar device untuk filter
$devices = $db->query("SELECT DISTINCT device_id FROM gps_locations ORDER BY device_id")->fetchAll();

$total_devices = $db->query("SELECT COUNT(DISTINCT device_id) as total FROM gps_locations")->fetch()['total'];
$total_data = $db->query("SELECT COUNT(*) as total FROM gps_locations")->fetch()['total'];
$deletable_count = $db->query("SELECT COUNT(*) as total FROM gps_locations WHERE DATEDIFF(NOW(), device_timestamp) >= 15")->fetch()['total'];

// Fungsi untuk membuat URL sorting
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

// Fungsi untuk icon sorting
function sortIcon($column, $current_sort, $current_order) {
    if ($current_sort != $column) {
        return '<i class="fas fa-sort" style="opacity:0.4; margin-left:6px; font-size:11px;"></i>';
    }
    if ($current_order == 'ASC') {
        return '<i class="fas fa-sort-up" style="margin-left:6px; color:#4CAF50; font-size:12px;"></i>';
    }
    return '<i class="fas fa-sort-down" style="margin-left:6px; color:#4CAF50; font-size:12px;"></i>';
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data GPS - GPS Tracking System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f0f2f5;
            padding: 20px;
        }
        
        .dashboard-container {
            max-width: 1400px;
            margin: 0 auto;
        }
        
        /* Stats Grid - SAMA DENGAN DASHBOARD */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 18px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.12);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .stat-icon i {
            font-size: 28px;
            color: white;
        }
        
        .stat-info h3 {
            font-size: 13px;
            color: #888;
            margin-bottom: 6px;
            letter-spacing: 0.5px;
        }
        
        .stat-info .value {
            font-size: 32px;
            font-weight: bold;
            color: #1a1a2e;
        }
        
        /* Card - SAMA DENGAN DASHBOARD */
        .recent-section {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .recent-section h3 {
            font-size: 16px;
            color: #1a1a2e;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f0f2f5;
        }
        
        .recent-section h3 i {
            color: #667eea;
        }
        
        /* Filter Bar */
        .filter-bar {
            background: #f8f9fa;
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .filter-group {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .filter-group label {
            font-size: 13px;
            font-weight: 500;
            color: #555;
        }
        
        .filter-group select, .filter-group input {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 13px;
            background: white;
        }
        
        .btn-filter {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            transition: all 0.3s;
        }
        
        .btn-filter:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .btn-reset {
            background: #718096;
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
        }
        
        .btn-delete-mass {
            background: #f44336;
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .btn-delete-mass:hover {
            background: #d32f2f;
        }
        
        /* Table Header Info - SAMA DENGAN DASHBOARD */
        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .entries-info {
            font-size: 13px;
            color: #666;
        }
        
        .per-page-select {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .per-page-select select {
            padding: 6px 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 13px;
            background: white;
            cursor: pointer;
        }
        
        /* Table - SAMA DENGAN DASHBOARD */
        .table-container {
            overflow-x: auto;
            border-radius: 12px;
            border: 1px solid #eee;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
            color: #555;
            padding: 12px;
            text-align: left;
            cursor: pointer;
            white-space: nowrap;
            transition: background 0.2s;
            border-bottom: 1px solid #eee;
        }
        
        th:hover {
            background: #e9ecef;
        }
        
        th i {
            font-size: 11px;
        }
        
        td {
            padding: 12px;
            border-bottom: 1px solid #eee;
            color: #333;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .badge-charging {
            display: inline-block;
            background: #c6f6d5;
            color: #22543d;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 11px;
        }
        
        .battery-indicator {
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .battery-bar {
            width: 40px;
            height: 6px;
            background: #e0e0e0;
            border-radius: 3px;
            overflow: hidden;
        }
        
        .battery-fill {
            height: 100%;
            border-radius: 3px;
        }
        
        .btn-delete {
            background: #f44336;
            color: white;
            border: none;
            padding: 4px 8px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 11px;
        }
        
        .btn-delete:hover {
            background: #d32f2f;
        }
        
        .btn-delete:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        
        /* Pagination - SAMA DENGAN DASHBOARD */
        .pagination-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid #eee;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .pagination {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        
        .page-btn {
            min-width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 10px;
            border: 1px solid #ddd;
            background: white;
            color: #555;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            transition: all 0.2s;
        }
        
        .page-btn:hover {
            background: #667eea;
            border-color: #667eea;
            color: white;
        }
        
        .page-btn.active {
            background: #667eea;
            border-color: #667eea;
            color: white;
        }
        
        .page-btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        .alert-success {
            background: #c6f6d5;
            color: #22543d;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .alert-error {
            background: #fed7d7;
            color: #742a2a;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .no-data {
            text-align: center;
            padding: 50px;
            color: #999;
        }
        
        .sort-info {
            font-size: 11px;
            color: #888;
            margin-bottom: 15px;
        }
        
        @media (max-width: 768px) {
            body { padding: 12px; }
            .recent-section { padding: 15px; }
            .filter-bar { flex-direction: column; align-items: stretch; }
            .filter-group { justify-content: space-between; }
            th, td { padding: 8px; font-size: 11px; }
            .pagination-container { flex-direction: column; align-items: center; }
            th { cursor: pointer; }
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 12px;
            }
            .stat-card { padding: 15px; }
            .stat-icon { width: 45px; height: 45px; }
            .stat-icon i { font-size: 20px; }
            .stat-info .value { font-size: 24px; }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        
        <!-- STATISTIK CARD - SAMA DENGAN DASHBOARD -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                    <i class="fas fa-database"></i>
                </div>
                <div class="stat-info">
                    <h3>TOTAL DATA GPS</h3>
                    <div class="value"><?= number_format($total_data) ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50, #45a049);">
                    <i class="fas fa-microchip"></i>
                </div>
                <div class="stat-info">
                    <h3>TOTAL DEVICE</h3>
                    <div class="value"><?= $total_devices ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f44336, #d32f2f);">
                    <i class="fas fa-trash-alt"></i>
                </div>
                <div class="stat-info">
                    <h3>DATA > 15 HARI</h3>
                    <div class="value"><?= number_format($deletable_count) ?></div>
                </div>
            </div>
        </div>
        
        <!-- DATA GPS SECTION - SAMA DENGAN DASHBOARD -->
        <div class="recent-section">
            <h3><i class="fas fa-map-marker-alt"></i> Data GPS</h3>
            
            <?php if ($message): ?>
            <div class="alert-success"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
            <div class="alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <!-- FILTER BAR -->
            <div class="filter-bar">
                <div class="filter-group">
                    <label><i class="fas fa-microchip"></i> Device:</label>
                    <select id="deviceFilter">
                        <option value="">Semua Device</option>
                        <?php foreach ($devices as $d): ?>
                        <option value="<?= htmlspecialchars($d['device_id']) ?>" <?= $device_filter == $d['device_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($d['device_id']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <button class="btn-filter" onclick="applyFilter()">
                        <i class="fas fa-search"></i> Filter
                    </button>
                    <button class="btn-reset" onclick="resetFilter()">
                        <i class="fas fa-undo-alt"></i> Reset
                    </button>
                    <?php if ($is_admin): ?>
                    <button class="btn-delete-mass" onclick="massDelete()">
                        <i class="fas fa-trash-alt"></i> Hapus Data
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Informasi Sorting -->
            
            <!-- TABLE HEADER INFO -->
            <div class="table-header">
                <div class="entries-info">
                    Menampilkan <strong><?= $offset + 1 ?></strong> - <strong><?= min($offset + $per_page, $total_records) ?></strong> dari <strong><?= number_format($total_records) ?></strong> data
                </div>
                <div class="per-page-select">
                    <label>Tampilkan</label>
                    <select id="perPageSelect">
                        <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10</option>
                        <option value="25" <?= $per_page == 25 ? 'selected' : '' ?>>25</option>
                        <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50</option>
                        <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100</option>
                        <option value="250" <?= $per_page == 250 ? 'selected' : '' ?>>250</option>
                        <option value="500" <?= $per_page == 500 ? 'selected' : '' ?>>500</option>
                    </select>
                    <label>data</label>
                </div>
            </div>
            
            <!-- TABLE DENGAN SORTING HEADER - STYLE SAMA DENGAN DASHBOARD -->
            <div class="table-container">
                <?php if (count($locations) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th onclick="window.location.href='<?= sortUrl('id', $sort_by, $sort_order, $opposite_order) ?>'">
                                ID <?= sortIcon('id', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('device_id', $sort_by, $sort_order, $opposite_order) ?>'">
                                Device ID <?= sortIcon('device_id', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('latitude', $sort_by, $sort_order, $opposite_order) ?>'">
                                Latitude <?= sortIcon('latitude', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('longitude', $sort_by, $sort_order, $opposite_order) ?>'">
                                Longitude <?= sortIcon('longitude', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('speed', $sort_by, $sort_order, $opposite_order) ?>'">
                                Speed <?= sortIcon('speed', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('altitude', $sort_by, $sort_order, $opposite_order) ?>'">
                                Altitude <?= sortIcon('altitude', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('battery_level', $sort_by, $sort_order, $opposite_order) ?>'">
                                Battery <?= sortIcon('battery_level', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('is_charging', $sort_by, $sort_order, $opposite_order) ?>'">
                                Status <?= sortIcon('is_charging', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('device_timestamp', $sort_by, $sort_order, $opposite_order) ?>'">
                                Waktu <?= sortIcon('device_timestamp', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('days_old', $sort_by, $sort_order, $opposite_order) ?>'">
                                Umur <?= sortIcon('days_old', $sort_by, $sort_order) ?>
                            </th>
                            <?php if ($is_admin): ?>
                            <th>Aksi</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($locations as $loc): ?>
                        <?php 
                        $can_delete = ($loc['days_old'] >= 15);
                        ?>
                        <tr>
                            <td><?= $loc['id'] ?></td>
                            <td><strong><?= htmlspecialchars($loc['device_id']) ?></strong></td>
                            <td><?= number_format($loc['latitude'], 7) ?></td>
                            <td><?= number_format($loc['longitude'], 7) ?></td>
                            <td><?= $loc['speed'] ?> km/h</td>
                            <td><?= $loc['altitude'] ?> m</td>
                            <td>
                                <div class="battery-indicator">
                                    <div class="battery-bar">
                                        <div class="battery-fill" style="width: <?= $loc['battery_level'] ?>%; background: <?= $loc['battery_level'] > 50 ? '#4CAF50' : ($loc['battery_level'] > 20 ? '#FF9800' : '#f44336') ?>;"></div>
                                    </div>
                                    <?= $loc['battery_level'] ?>%
                                </div>
                            </td>
                            <td>
                                <?php if ($loc['is_charging']): ?>
                                <span class="badge-charging"><i class="fas fa-plug"></i> Charging</span>
                                <?php else: ?>
                                <span><i class="fas fa-battery-quarter"></i> <?= $loc['battery_status'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= date('d/m/Y H:i:s', strtotime($loc['device_timestamp'])) ?></td>
                            <td><?= $loc['days_old'] ?> hari</td>
                            <?php if ($is_admin): ?>
                            <td>
                                <?php if ($can_delete): ?>
                                <button class="btn-delete" onclick="deleteSingle(<?= $loc['id'] ?>, '<?= htmlspecialchars($loc['device_id']) ?>')">
                                    <i class="fas fa-trash"></i> Hapus
                                </button>
                                <?php else: ?>
                                <button class="btn-delete" disabled style="background:#ccc; cursor:not-allowed;" title="Data harus berusia minimal 15 hari untuk dihapus">
                                    <i class="fas fa-trash"></i> Hapus
                                </button>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="no-data">
                    <i class="fas fa-database" style="font-size: 48px; opacity: 0.3;"></i>
                    <p style="margin-top: 10px;">Belum ada data GPS</p>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- PAGINATION - SAMA DENGAN DASHBOARD -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination-container">
                <div class="page-info">
                    Halaman <?= $page ?> dari <?= $total_pages ?>
                </div>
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
    
    <script>
        function applyFilter() {
            let device = document.getElementById('deviceFilter').value;
            let perPage = document.getElementById('perPageSelect').value;
            let url = window.location.pathname + '?page=1&per_page=' + perPage;
            if (device) url += '&device_id=' + encodeURIComponent(device);
            url += '&sort_by=<?= $sort_by ?>&sort_order=<?= $sort_order ?>';
            window.location.href = url;
        }
        
        function resetFilter() {
            let perPage = document.getElementById('perPageSelect').value;
            window.location.href = window.location.pathname + '?page=1&per_page=' + perPage + '&sort_by=device_timestamp&sort_order=DESC';
        }
        
        function goToPage(page) {
            if (page < 1 || page > <?= $total_pages ?>) return;
            let device = document.getElementById('deviceFilter').value;
            let perPage = document.getElementById('perPageSelect').value;
            let url = window.location.pathname + '?page=' + page + '&per_page=' + perPage;
            if (device) url += '&device_id=' + encodeURIComponent(device);
            url += '&sort_by=<?= $sort_by ?>&sort_order=<?= $sort_order ?>';
            window.location.href = url;
        }
        
        document.getElementById('perPageSelect').addEventListener('change', function() {
            let device = document.getElementById('deviceFilter').value;
            let url = window.location.pathname + '?page=1&per_page=' + this.value;
            if (device) url += '&device_id=' + encodeURIComponent(device);
            url += '&sort_by=<?= $sort_by ?>&sort_order=<?= $sort_order ?>';
            window.location.href = url;
        });
        
        <?php if ($is_admin): ?>
        function deleteSingle(id, deviceId) {
            Swal.fire({
                title: 'Hapus Data?',
                html: "Data ID <strong>" + id + "</strong> dari device <strong>" + deviceId + "</strong> akan dihapus permanen!<br><br><span style='color:#f44336;'>⚠️ Data hanya bisa dihapus jika berusia minimal 15 hari.</span>",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#f44336',
                cancelButtonColor: '#718096',
                confirmButtonText: 'Ya, Hapus!',
                cancelButtonText: 'Batal',
                background: '#1a1a2e',
                color: '#fff'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = '?delete_id=' + id;
                }
            });
        }
        
        function massDelete() {
            let device = document.getElementById('deviceFilter').value;
            let deviceText = device ? device : 'Semua Device';
            
            Swal.fire({
                title: 'Hapus Data Massal?',
                html: "Akan menghapus semua data GPS yang berusia <strong>> 15 hari</strong> untuk device <strong>" + deviceText + "</strong>.<br><br><span style='color:#f44336;'>⚠️ Tindakan ini tidak dapat dibatalkan!</span>",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#f44336',
                cancelButtonColor: '#718096',
                confirmButtonText: 'Ya, Hapus!',
                cancelButtonText: 'Batal',
                background: '#1a1a2e',
                color: '#fff'
            }).then((result) => {
                if (result.isConfirmed) {
                    let form = document.createElement('form');
                    form.method = 'POST';
                    form.action = window.location.pathname;
                    let input1 = document.createElement('input');
                    input1.type = 'hidden';
                    input1.name = 'mass_delete';
                    input1.value = '1';
                    let input2 = document.createElement('input');
                    input2.type = 'hidden';
                    input2.name = 'device_filter';
                    input2.value = device;
                    let input3 = document.createElement('input');
                    input3.type = 'hidden';
                    input3.name = 'days_old';
                    input3.value = '15';
                    form.appendChild(input1);
                    form.appendChild(input2);
                    form.appendChild(input3);
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        }
        <?php endif; ?>
    </script>
</body>
</html>