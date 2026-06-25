<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$auth->requireRole('admin');

// ========== PENCARIAN ==========
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// ========== SORTING ==========
$allowed_sort_columns = ['id', 'device_id', 'latitude', 'longitude', 'speed', 'device_timestamp', 'created_at', 'reject_reason'];
$sort_by = isset($_GET['sort_by']) && in_array($_GET['sort_by'], $allowed_sort_columns) ? $_GET['sort_by'] : 'created_at';
$sort_order = isset($_GET['sort_order']) && strtoupper($_GET['sort_order']) == 'ASC' ? 'ASC' : 'DESC';
$opposite_order = ($sort_order == 'ASC') ? 'DESC' : 'ASC';

// ========== PAGINATION ==========
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 25;
$offset = ($page - 1) * $per_page;

$allowed_per_page = [10, 25, 50, 100, 250];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 25;
}

// ========== FILTER ==========
$device_filter = $_GET['device_id'] ?? '';
$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$reason_filter = $_GET['reason'] ?? '';

// Build WHERE clause dengan pencarian
$where = [];
$params = [];

// Pencarian (Device ID atau Alasan)
if (!empty($search)) {
    $where[] = "(device_id LIKE :search OR reject_reason LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($device_filter)) {
    $where[] = "device_id = :device_id";
    $params[':device_id'] = $device_filter;
}
if (!empty($date_from)) {
    $where[] = "DATE(created_at) >= :date_from";
    $params[':date_from'] = $date_from;
}
if (!empty($date_to)) {
    $where[] = "DATE(created_at) <= :date_to";
    $params[':date_to'] = $date_to;
}
if (!empty($reason_filter)) {
    $where[] = "reject_reason LIKE :reason";
    $params[':reason'] = "%$reason_filter%";
}

$where_sql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

// ========== TOTAL RECORDS ==========
$count_sql = "SELECT COUNT(*) as total FROM gps_locations_rejected $where_sql";
$stmt = $db->prepare($count_sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$total_records = $stmt->fetch()['total'];
$total_pages = ceil($total_records / $per_page);

// ========== GET DATA DENGAN SORTING ==========
$sql = "SELECT * FROM gps_locations_rejected 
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
$rejected = $stmt->fetchAll();

// ========== AMBIL DATA UNTUK FILTER DEVICE ==========
$devices = $db->query("SELECT DISTINCT device_id FROM gps_locations_rejected ORDER BY device_id")->fetchAll();

// ========== STATISTIK ==========
$total_rejected = $db->query("SELECT COUNT(*) as total FROM gps_locations_rejected")->fetch()['total'];
$total_today = $db->query("SELECT COUNT(*) as total FROM gps_locations_rejected WHERE DATE(created_at) = CURDATE()")->fetch()['total'];
$top_device = $db->query("SELECT device_id, COUNT(*) as total FROM gps_locations_rejected GROUP BY device_id ORDER BY total DESC LIMIT 1")->fetch();
$total_all = $db->query("SELECT COUNT(*) as total FROM gps_locations")->fetch()['total'];
$percent = ($total_rejected + $total_all) > 0 ? round(($total_rejected / ($total_rejected + $total_all)) * 100, 1) : 0;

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
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Rejected - GPS Tracking System</title>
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
        
        .badge-count {
            background: #f44336;
            color: white;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
            margin-left: 8px;
        }
        
        /* Search Bar */
        .search-section {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .search-form {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .search-input {
            padding: 8px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 13px;
            width: 260px;
            background: white;
        }
        
        .search-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 2px rgba(102,126,234,0.1);
        }
        
        .btn-search {
            background: linear-gradient(135deg, #667eea, #764ba2);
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
        
        .btn-clear {
            background: #718096;
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }
        
        .btn-export {
            background: #4CAF50;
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
        
        .search-info {
            font-size: 12px;
            color: #4CAF50;
            margin-bottom: 15px;
            padding: 8px 12px;
            background: #e8f5e9;
            border-radius: 8px;
            display: inline-block;
        }
        
        /* Filter Bar - SAMA DENGAN DASHBOARD */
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
            font-size: 12px;
        }
        
        td {
            padding: 12px;
            border-bottom: 1px solid #eee;
            color: #333;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        /* Badge Styles */
        .device-badge {
            font-family: monospace;
            font-size: 12px;
            font-weight: 600;
            background: #e2e8f0;
            padding: 4px 10px;
            border-radius: 8px;
            display: inline-block;
        }
        
        .reject-badge {
            display: inline-block;
            padding: 4px 12px;
            background: #fee2e2;
            color: #dc2626;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .coordinates-text {
            font-family: monospace;
            font-size: 11px;
            color: #64748b;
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
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 12px;
            }
            .stat-card { padding: 15px; }
            .stat-icon { width: 45px; height: 45px; }
            .stat-icon i { font-size: 20px; }
            .stat-info .value { font-size: 24px; }
            .recent-section { padding: 15px; }
            .filter-bar { flex-direction: column; align-items: stretch; }
            .filter-group { justify-content: space-between; }
            .search-section { flex-direction: column; align-items: stretch; }
            .search-form { flex-direction: column; align-items: stretch; }
            .search-input { width: 100%; }
            .btn-search, .btn-clear, .btn-export { justify-content: center; }
            th, td { padding: 8px; font-size: 11px; }
            .pagination-container { flex-direction: column; align-items: center; }
        }
    </style>
</head>
<body>
<div class="dashboard-container">
    
    <!-- STATISTICS CARDS - SAMA DENGAN DASHBOARD -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon" style="background: linear-gradient(135deg, #f44336, #d32f2f);">
                <i class="fas fa-trash-alt"></i>
            </div>
            <div class="stat-info">
                <h3>TOTAL DATA DITOLAK</h3>
                <div class="value"><?php echo number_format($total_rejected); ?></div>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon" style="background: linear-gradient(135deg, #FF9800, #F57C00);">
                <i class="fas fa-calendar-day"></i>
            </div>
            <div class="stat-info">
                <h3>DITOLAK HARI INI</h3>
                <div class="value"><?php echo number_format($total_today); ?></div>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon" style="background: linear-gradient(135deg, #2196F3, #1976D2);">
                <i class="fas fa-microchip"></i>
            </div>
            <div class="stat-info">
                <h3>TOP DEVICE</h3>
                <div class="value"><?php echo htmlspecialchars($top_device['device_id'] ?? '-'); ?></div>
            </div>
        </div>
        
        <div class="stat-card">
            <div class="stat-icon" style="background: linear-gradient(135deg, #9C27B0, #7B1FA2);">
                <i class="fas fa-percent"></i>
            </div>
            <div class="stat-info">
                <h3>PERSENTASE DITOLAK</h3>
                <div class="value"><?php echo $percent; ?>%</div>
            </div>
        </div>
    </div>
    
    <!-- MAIN SECTION - SAMA DENGAN DASHBOARD -->
    <div class="recent-section">
        <h3>
            <i class="fas fa-ban"></i>
            Data Rejected (Ditolak)
            <span class="badge-count"><?php echo number_format($total_records); ?></span>
        </h3>
        
        <!-- SEARCH SECTION -->
        <div class="search-section">
            <form method="GET" class="search-form" id="searchForm">
                <input type="text" name="search" class="search-input" placeholder="🔍 Cari Device ID atau Alasan..." value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" class="btn-search"><i class="fas fa-search"></i> Cari</button>
                <?php if (!empty($search)): ?>
                <a href="?" class="btn-clear"><i class="fas fa-times"></i> Hapus</a>
                <?php endif; ?>
            </form>
          
        </div>
        
        <?php if (!empty($search)): ?>
        <div class="search-info">
            <i class="fas fa-search"></i> Menampilkan hasil pencarian: "<strong><?php echo htmlspecialchars($search); ?></strong>" (ditemukan <?php echo $total_records; ?> data)
        </div>
        <?php endif; ?>
        
        <!-- FILTER BAR -->
        <div class="filter-bar">
            <div class="filter-group">
                <label><i class="fas fa-microchip"></i> Device:</label>
                <select id="deviceFilter">
                    <option value="">Semua Device</option>
                    <?php foreach ($devices as $d): ?>
                    <option value="<?php echo htmlspecialchars($d['device_id']); ?>" <?php echo $device_filter == $d['device_id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($d['device_id']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="filter-group">
                <label><i class="fas fa-calendar-alt"></i> Dari Tgl:</label>
                <input type="date" id="dateFrom" value="<?php echo $date_from; ?>">
            </div>
            
            <div class="filter-group">
                <label><i class="fas fa-calendar-alt"></i> Sampai Tgl:</label>
                <input type="date" id="dateTo" value="<?php echo $date_to; ?>">
            </div>
            
            <div class="filter-group">
                <label><i class="fas fa-tag"></i> Alasan:</label>
                <select id="reasonFilter">
                    <option value="">Semua Alasan</option>
                    <option value="jam operasional" <?php echo strpos($reason_filter, 'jam operasional') !== false ? 'selected' : ''; ?>>Di luar jam operasional</option>
                    <option value="invalid" <?php echo strpos($reason_filter, 'invalid') !== false ? 'selected' : ''; ?>>Data invalid</option>
                    <option value="duplicate" <?php echo strpos($reason_filter, 'duplicate') !== false ? 'selected' : ''; ?>>Data duplikat</option>
                </select>
            </div>
            
            <div class="filter-group">
                <button class="btn-filter" onclick="applyFilter()">
                    <i class="fas fa-search"></i> Filter
                </button>
                <button class="btn-reset" onclick="resetFilter()">
                    <i class="fas fa-undo-alt"></i> Reset
                </button>
            </div>
        </div>
        
        <!-- TABLE HEADER INFO -->
        <div class="table-header">
            <div class="entries-info">
                Menampilkan <strong><?php echo $offset + 1; ?></strong> - <strong><?php echo min($offset + $per_page, $total_records); ?></strong>
                dari <strong><?php echo number_format($total_records); ?></strong> data
            </div>
            <div class="per-page-select">
                <label>Tampilkan</label>
                <select id="perPageSelect">
                    <option value="10" <?php echo $per_page == 10 ? 'selected' : ''; ?>>10</option>
                    <option value="25" <?php echo $per_page == 25 ? 'selected' : ''; ?>>25</option>
                    <option value="50" <?php echo $per_page == 50 ? 'selected' : ''; ?>>50</option>
                    <option value="100" <?php echo $per_page == 100 ? 'selected' : ''; ?>>100</option>
                    <option value="250" <?php echo $per_page == 250 ? 'selected' : ''; ?>>250</option>
                </select>
                <label>data</label>
            </div>
        </div>
        
        <!-- TABLE DENGAN SORTING HEADER - FORMAT SAMA DENGAN DASHBOARD -->
        <div class="table-container">
            <?php if (count($rejected) > 0): ?>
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
                        <th onclick="window.location.href='<?= sortUrl('device_timestamp', $sort_by, $sort_order, $opposite_order) ?>'">
                            Waktu Device <?= sortIcon('device_timestamp', $sort_by, $sort_order) ?>
                        </th>
                        <th onclick="window.location.href='<?= sortUrl('created_at', $sort_by, $sort_order, $opposite_order) ?>'">
                            Waktu Ditolak <?= sortIcon('created_at', $sort_by, $sort_order) ?>
                        </th>
                        <th onclick="window.location.href='<?= sortUrl('reject_reason', $sort_by, $sort_order, $opposite_order) ?>'">
                            Alasan <?= sortIcon('reject_reason', $sort_by, $sort_order) ?>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rejected as $row): ?>
                    <tr>
                        <td style="font-family: monospace;"><?php echo $row['id']; ?></td>
                        <td><span class="device-badge"><?php echo htmlspecialchars($row['device_id']); ?></span></td>
                        <td class="coordinates-text"><?php echo number_format((float)$row['latitude'], 7); ?></td>
                        <td class="coordinates-text"><?php echo number_format((float)$row['longitude'], 7); ?></td>
                        <td><?php echo $row['speed']; ?> km/h</td>
                        <td style="font-family: monospace; font-size: 11px;"><?php echo date('d/m/Y H:i:s', strtotime($row['device_timestamp'])); ?></td>
                        <td style="font-family: monospace; font-size: 11px;"><?php echo date('d/m/Y H:i:s', strtotime($row['created_at'])); ?></td>
                        <td><span class="reject-badge"><i class="fas fa-ban"></i> <?php echo htmlspecialchars($row['reject_reason'] ?? 'Unknown'); ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="no-data">
                <i class="fas fa-database" style="font-size: 48px; opacity: 0.3;"></i>
                <p style="margin-top: 10px;">Tidak ada data yang ditolak</p>
                <p style="font-size: 12px; margin-top: 8px;">Data akan muncul jika ada pengiriman di luar jam operasional</p>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- PAGINATION - SAMA DENGAN DASHBOARD -->
        <?php if ($total_pages > 1): ?>
        <div class="pagination-container">
            <div class="page-info">
                Halaman <?php echo $page; ?> dari <?php echo $total_pages; ?>
            </div>
            <div class="pagination">
                <button class="page-btn <?php echo $page <= 1 ? 'disabled' : ''; ?>" onclick="goToPage(<?php echo $page - 1; ?>)">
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
                <button class="page-btn <?php echo $page >= $total_pages ? 'disabled' : ''; ?>" onclick="goToPage(<?php echo $page + 1; ?>)">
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
        let dateFrom = document.getElementById('dateFrom').value;
        let dateTo = document.getElementById('dateTo').value;
        let reason = document.getElementById('reasonFilter').value;
        let perPage = document.getElementById('perPageSelect').value;
        let search = document.querySelector('input[name="search"]')?.value || '';
        
        let url = window.location.pathname + '?page=1&per_page=' + perPage;
        if (device) url += '&device_id=' + encodeURIComponent(device);
        if (dateFrom) url += '&date_from=' + dateFrom;
        if (dateTo) url += '&date_to=' + dateTo;
        if (reason) url += '&reason=' + encodeURIComponent(reason);
        if (search) url += '&search=' + encodeURIComponent(search);
        url += '&sort_by=<?= $sort_by ?>&sort_order=<?= $sort_order ?>';
        
        window.location.href = url;
    }
    
    function resetFilter() {
        let perPage = document.getElementById('perPageSelect').value;
        window.location.href = window.location.pathname + '?page=1&per_page=' + perPage + '&sort_by=created_at&sort_order=DESC';
    }
    
    function exportData() {
        let device = document.getElementById('deviceFilter').value;
        let dateFrom = document.getElementById('dateFrom').value;
        let dateTo = document.getElementById('dateTo').value;
        let reason = document.getElementById('reasonFilter').value;
        let search = document.querySelector('input[name="search"]')?.value || '';
        
        let url = '../export_rejected.php';
        let params = [];
        if (device) params.push('device_id=' + encodeURIComponent(device));
        if (dateFrom) params.push('date_from=' + dateFrom);
        if (dateTo) params.push('date_to=' + dateTo);
        if (reason) params.push('reason=' + encodeURIComponent(reason));
        if (search) params.push('search=' + encodeURIComponent(search));
        
        if (params.length > 0) url += '?' + params.join('&');
        window.open(url, '_blank');
    }
    
    function goToPage(page) {
        if (page < 1 || page > <?php echo $total_pages; ?>) return;
        
        let device = document.getElementById('deviceFilter').value;
        let dateFrom = document.getElementById('dateFrom').value;
        let dateTo = document.getElementById('dateTo').value;
        let reason = document.getElementById('reasonFilter').value;
        let perPage = document.getElementById('perPageSelect').value;
        let search = document.querySelector('input[name="search"]')?.value || '';
        
        let url = window.location.pathname + '?page=' + page + '&per_page=' + perPage;
        if (device) url += '&device_id=' + encodeURIComponent(device);
        if (dateFrom) url += '&date_from=' + dateFrom;
        if (dateTo) url += '&date_to=' + dateTo;
        if (reason) url += '&reason=' + encodeURIComponent(reason);
        if (search) url += '&search=' + encodeURIComponent(search);
        url += '&sort_by=<?= $sort_by ?>&sort_order=<?= $sort_order ?>';
        
        window.location.href = url;
    }
    
    document.getElementById('perPageSelect').addEventListener('change', function() {
        let device = document.getElementById('deviceFilter').value;
        let dateFrom = document.getElementById('dateFrom').value;
        let dateTo = document.getElementById('dateTo').value;
        let reason = document.getElementById('reasonFilter').value;
        let search = document.querySelector('input[name="search"]')?.value || '';
        
        let url = window.location.pathname + '?page=1&per_page=' + this.value;
        if (device) url += '&device_id=' + encodeURIComponent(device);
        if (dateFrom) url += '&date_from=' + dateFrom;
        if (dateTo) url += '&date_to=' + dateTo;
        if (reason) url += '&reason=' + encodeURIComponent(reason);
        if (search) url += '&search=' + encodeURIComponent(search);
        url += '&sort_by=<?= $sort_by ?>&sort_order=<?= $sort_order ?>';
        
        window.location.href = url;
    });
</script>
</body>
</html>