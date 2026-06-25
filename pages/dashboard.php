<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$current_user = $auth->getCurrentUser();

// ========== SORTING ==========
$allowed_sort_columns = ['id', 'device_id', 'latitude', 'longitude', 'speed', 'altitude', 'battery_level', 'is_charging', 'device_timestamp'];
$sort_by = isset($_GET['sort_by']) && in_array($_GET['sort_by'], $allowed_sort_columns) ? $_GET['sort_by'] : 'device_timestamp';
$sort_order = isset($_GET['sort_order']) && strtoupper($_GET['sort_order']) == 'ASC' ? 'ASC' : 'DESC';
$opposite_order = ($sort_order == 'ASC') ? 'DESC' : 'ASC';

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
// ========== END SORTING ==========

// Pagination variables
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 10;
$offset = ($page - 1) * $per_page;

$allowed_per_page = [5, 10, 25, 50, 100];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 10;
}

// Statistik utama
$total_devices = $db->query("SELECT COUNT(DISTINCT device_id) as total FROM gps_locations")->fetch()['total'];
$total_data = $db->query("SELECT COUNT(*) as total FROM gps_locations")->fetch()['total'];
$last24 = $db->query("SELECT COUNT(*) as count FROM gps_locations WHERE device_timestamp >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetch()['count'];
$avg_battery = $db->query("SELECT AVG(battery_level) as avg FROM gps_locations WHERE battery_level > 0")->fetch()['avg'];

// Data untuk grafik
$chartData = [];
$chartLabels = [];
for ($i = 23; $i >= 0; $i--) {
    $label = date('H:00', strtotime("-$i hours"));
    $chartLabels[] = $label;
    
    $sql = "SELECT COUNT(*) as count FROM gps_locations 
            WHERE device_timestamp >= DATE_SUB(NOW(), INTERVAL $i HOUR) 
            AND device_timestamp < DATE_SUB(NOW(), INTERVAL " . ($i - 1) . " HOUR)";
    $result = $db->query($sql)->fetch();
    $chartData[] = $result['count'];
}

// Data battery per device
$batteryData = [];
$deviceNames = [];
$sqlBattery = "SELECT device_id, AVG(battery_level) as avg_battery 
                FROM gps_locations 
                WHERE battery_level > 0 
                GROUP BY device_id 
                ORDER BY device_id 
                LIMIT 10";
$batteryResult = $db->query($sqlBattery);
while ($row = $batteryResult->fetch()) {
    $deviceNames[] = $row['device_id'];
    $batteryData[] = round($row['avg_battery']);
}

// Data aktivitas per hari
$dailyData = [];
$dailyLabels = [];
for ($i = 6; $i >= 0; $i--) {
    $label = date('D, d M', strtotime("-$i days"));
    $dailyLabels[] = $label;
    
    $sql = "SELECT COUNT(*) as count FROM gps_locations 
            WHERE DATE(device_timestamp) = DATE(DATE_SUB(NOW(), INTERVAL $i DAY))";
    $result = $db->query($sql)->fetch();
    $dailyData[] = $result['count'];
}

// Kecepatan rata-rata per jam
$speedData = [];
for ($i = 23; $i >= 0; $i--) {
    $sql = "SELECT AVG(speed) as avg_speed FROM gps_locations 
            WHERE device_timestamp >= DATE_SUB(NOW(), INTERVAL $i HOUR) 
            AND device_timestamp < DATE_SUB(NOW(), INTERVAL " . ($i - 1) . " HOUR)
            AND speed > 0";
    $result = $db->query($sql)->fetch();
    $speedData[] = round($result['avg_speed'] ?? 0, 1);
}

// Pagination untuk tabel (dengan sorting)
$sql_count = "SELECT COUNT(*) as total FROM gps_locations";
$total_records = $db->query($sql_count)->fetch()['total'];
$total_pages = ceil($total_records / $per_page);

$sql_recent = "SELECT * FROM gps_locations ORDER BY $sort_by $sort_order LIMIT :limit OFFSET :offset";
$stmt = $db->prepare($sql_recent);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$recent = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f0f2f5;
        }
        
        .dashboard-container {
            padding: 20px;
        }
        
        /* Welcome Card */
        .welcome {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px;
            border-radius: 16px;
            margin-bottom: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .welcome h2 {
            font-size: 24px;
            margin-bottom: 8px;
        }
        
        .welcome p {
            opacity: 0.9;
            font-size: 14px;
        }
        
        /* Stats Grid */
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
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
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
        
        .stat-info .trend {
            font-size: 11px;
            margin-top: 5px;
        }
        
        .trend-up { color: #4CAF50; }
        .trend-down { color: #f44336; }
        
        /* Charts Grid */
        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(450px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .chart-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .chart-card h3 {
            font-size: 16px;
            color: #1a1a2e;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f0f2f5;
        }
        
        .chart-card h3 i {
            color: #667eea;
            font-size: 18px;
        }
        
        .chart-container {
            position: relative;
            height: 280px;
        }
        
        canvas {
            max-height: 280px;
            width: 100%;
        }
        
        /* Recent Data Table with Pagination */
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
        
        .per-page-select label {
            font-size: 13px;
            color: #666;
        }
        
        .per-page-select select {
            padding: 6px 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 13px;
            background: white;
            cursor: pointer;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
            color: #555;
            font-size: 13px;
            cursor: pointer;
            white-space: nowrap;
        }
        
        th:hover {
            background: #e9ecef;
        }
        
        td {
            font-size: 13px;
            color: #333;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .badge-charging {
            background: #c6f6d5;
            color: #22543d;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            display: inline-block;
        }
        
        .battery-indicator {
            display: inline-block;
            width: 40px;
            height: 6px;
            background: #e0e0e0;
            border-radius: 3px;
            overflow: hidden;
            margin-right: 5px;
        }
        
        .battery-fill {
            height: 100%;
            border-radius: 3px;
        }
        
        /* Pagination Styles */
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
        
        .page-btn.disabled:hover {
            background: white;
            border-color: #ddd;
            color: #555;
        }
        
        .page-info {
            font-size: 13px;
            color: #666;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .dashboard-container {
                padding: 12px;
            }
            
            .charts-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 12px;
            }
            
            .stat-card {
                padding: 15px;
            }
            
            .stat-icon {
                width: 45px;
                height: 45px;
            }
            
            .stat-icon i {
                font-size: 20px;
            }
            
            .stat-info .value {
                font-size: 24px;
            }
            
            table {
                font-size: 11px;
            }
            
            th, td {
                padding: 8px;
            }
            
            .table-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .pagination-container {
                flex-direction: column;
                align-items: center;
            }
        }
        
        .chart-loading {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 280px;
            color: #888;
        }
        
        .no-data {
            text-align: center;
            padding: 40px;
            color: #999;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Welcome Card -->
        <div class="welcome">
            <h2>Selamat datang, <?= htmlspecialchars($current_user['full_name']) ?>! 👋</h2>
            <p>Selamat datang di sistem GPS Tracking. Pantau lokasi karyawan secara real-time.</p>
        </div>
        
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50, #45a049);">
                    <i class="fas fa-microchip"></i>
                </div>
                <div class="stat-info">
                    <h3>TOTAL DEVICE</h3>
                    <div class="value"><?= $total_devices ?></div>
                    <div class="trend trend-up"><i class="fas fa-arrow-up"></i> Device aktif</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #2196F3, #1976D2);">
                    <i class="fas fa-database"></i>
                </div>
                <div class="stat-info">
                    <h3>TOTAL DATA GPS</h3>
                    <div class="value"><?= number_format($total_data) ?></div>
                    <div class="trend">Semua waktu</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #FF9800, #F57C00);">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3>DATA 24 JAM</h3>
                    <div class="value"><?= number_format($last24) ?></div>
                    <div class="trend trend-up"><i class="fas fa-chart-line"></i> Real-time</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #9C27B0, #7B1FA2);">
                    <i class="fas fa-battery-full"></i>
                </div>
                <div class="stat-info">
                    <h3>RATA-RATA BATERAI</h3>
                    <div class="value"><?= round($avg_battery) ?>%</div>
                    <div class="trend">Seluruh device</div>
                </div>
            </div>
        </div>
        
        <!-- Charts -->
        <div class="charts-grid">
            <div class="chart-card">
                <h3><i class="fas fa-chart-line"></i> Aktivitas Tracking (24 Jam Terakhir)</h3>
                <div class="chart-container">
                    <canvas id="hourlyChart"></canvas>
                </div>
            </div>
            
            <div class="chart-card">
                <h3><i class="fas fa-calendar-week"></i> Aktivitas 7 Hari Terakhir</h3>
                <div class="chart-container">
                    <canvas id="dailyChart"></canvas>
                </div>
            </div>
            
            <div class="chart-card">
                <h3><i class="fas fa-tachometer-alt"></i> Rata-rata Kecepatan (km/h)</h3>
                <div class="chart-container">
                    <canvas id="speedChart"></canvas>
                </div>
            </div>
            
            <div class="chart-card">
                <h3><i class="fas fa-chart-bar"></i> Rata-rata Baterai per Device</h3>
                <div class="chart-container">
                    <canvas id="batteryChart"></canvas>
                </div>
            </div>
        </div>
        
        <!-- Recent Data Table with Pagination -->
        <div class="recent-section">
            <h3><i class="fas fa-history"></i> Lokasi Terbaru</h3>
            
            <div class="table-header">
                <div class="entries-info">
                    Menampilkan <strong><?= $offset + 1 ?></strong> - <strong><?= min($offset + $per_page, $total_records) ?></strong> dari <strong><?= number_format($total_records) ?></strong> data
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
                    <label>data per halaman</label>
                </div>
            </div>
            
            <div style="overflow-x: auto;">
                <?php if (count($recent) > 0): ?>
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
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent as $row): ?>
                        <tr>
                            <td><?= $row['id'] ?></td>
                            <td><strong><?= htmlspecialchars($row['device_id']) ?></strong></td>
                            <td><?= $row['latitude'] ?></td>
                            <td><?= $row['longitude'] ?></td>
                            <td><?= $row['speed'] ?> km/h</td>
                            <td><?= $row['altitude'] ?> m</td>
                            <td>
                                <div style="display: flex; align-items: center; gap: 5px;">
                                    <div class="battery-indicator">
                                        <div class="battery-fill" style="width: <?= $row['battery_level'] ?>%; background: <?= $row['battery_level'] > 50 ? '#4CAF50' : ($row['battery_level'] > 20 ? '#FF9800' : '#f44336') ?>;"></div>
                                    </div>
                                    <?= $row['battery_level'] ?>%
                                </div>
                             </td>
                            <td>
                                <?php if ($row['is_charging']): ?>
                                <span class="badge-charging"><i class="fas fa-plug"></i> Charging</span>
                                <?php else: ?>
                                <span style="color: #888;"><i class="fas fa-battery-quarter"></i> Discharging</span>
                                <?php endif; ?>
                             </td>
                            <td><?= date('d/m/Y H:i:s', strtotime($row['device_timestamp'])) ?></td>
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
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination-container">
                <div class="page-info">
                    Halaman <?= $page ?> dari <?= $total_pages ?>
                </div>
                <div class="pagination">
                    <button class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>" 
                            onclick="goToPage(<?= $page - 1 ?>)" 
                            <?= $page <= 1 ? 'disabled' : '' ?>>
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
                    
                    <button class="page-btn <?= $page >= $total_pages ? 'disabled' : '' ?>" 
                            onclick="goToPage(<?= $page + 1 ?>)" 
                            <?= $page >= $total_pages ? 'disabled' : '' ?>>
                        Next <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // Chart data dari PHP
        const hourlyLabels = <?php echo json_encode($chartLabels); ?>;
        const hourlyData = <?php echo json_encode($chartData); ?>;
        const dailyLabels = <?php echo json_encode($dailyLabels); ?>;
        const dailyData = <?php echo json_encode($dailyData); ?>;
        const speedData = <?php echo json_encode($speedData); ?>;
        const deviceNames = <?php echo json_encode($deviceNames); ?>;
        const batteryData = <?php echo json_encode($batteryData); ?>;
        
        const gradientBlue = 'rgba(33, 150, 243, 0.1)';
        const borderBlue = '#2196F3';
        const gradientOrange = 'rgba(255, 152, 0, 0.1)';
        const borderOrange = '#FF9800';
        
        // Chart 1
        new Chart(document.getElementById('hourlyChart'), {
            type: 'line',
            data: {
                labels: hourlyLabels,
                datasets: [{
                    label: 'Jumlah Data GPS',
                    data: hourlyData,
                    borderColor: borderBlue,
                    backgroundColor: gradientBlue,
                    borderWidth: 2,
                    pointBackgroundColor: borderBlue,
                    pointBorderColor: '#fff',
                    pointRadius: 3,
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: { position: 'top', labels: { font: { size: 11 } } },
                    tooltip: { callbacks: { label: (ctx) => `${ctx.raw} data` } }
                },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: 'Jumlah Data', font: { size: 11 } } },
                    x: { ticks: { maxRotation: 45, font: { size: 9 } } }
                }
            }
        });
        
        // Chart 2
        new Chart(document.getElementById('dailyChart'), {
            type: 'bar',
            data: {
                labels: dailyLabels,
                datasets: [{
                    label: 'Jumlah Data GPS',
                    data: dailyData,
                    backgroundColor: 'rgba(76, 175, 80, 0.7)',
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: { position: 'top', labels: { font: { size: 11 } } },
                    tooltip: { callbacks: { label: (ctx) => `${ctx.raw} data` } }
                },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: 'Jumlah Data', font: { size: 11 } } },
                    x: { ticks: { maxRotation: 45, font: { size: 9 } } }
                }
            }
        });
        
        // Chart 3
        new Chart(document.getElementById('speedChart'), {
            type: 'line',
            data: {
                labels: hourlyLabels,
                datasets: [{
                    label: 'Rata-rata Kecepatan (km/h)',
                    data: speedData,
                    borderColor: borderOrange,
                    backgroundColor: gradientOrange,
                    borderWidth: 2,
                    pointBackgroundColor: borderOrange,
                    pointBorderColor: '#fff',
                    pointRadius: 3,
                    fill: true,
                    tension: 0.3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: { position: 'top', labels: { font: { size: 11 } } },
                    tooltip: { callbacks: { label: (ctx) => `${ctx.raw} km/h` } }
                },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: 'Kecepatan (km/h)', font: { size: 11 } } },
                    x: { ticks: { maxRotation: 45, font: { size: 9 } } }
                }
            }
        });
        
        // Chart 4
        if (deviceNames.length > 0) {
            new Chart(document.getElementById('batteryChart'), {
                type: 'bar',
                data: {
                    labels: deviceNames,
                    datasets: [{
                        label: 'Rata-rata Baterai (%)',
                        data: batteryData,
                        backgroundColor: (ctx) => {
                            const value = ctx.raw;
                            if (value > 70) return 'rgba(76, 175, 80, 0.7)';
                            if (value > 30) return 'rgba(255, 152, 0, 0.7)';
                            return 'rgba(244, 67, 54, 0.7)';
                        },
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: { position: 'top', labels: { font: { size: 11 } } },
                        tooltip: { callbacks: { label: (ctx) => `${ctx.raw}% baterai` } }
                    },
                    scales: {
                        y: { beginAtZero: true, max: 100, title: { display: true, text: 'Baterai (%)', font: { size: 11 } } },
                        x: { ticks: { maxRotation: 45, font: { size: 9 } } }
                    }
                }
            });
        } else {
            document.getElementById('batteryChart').parentElement.innerHTML = '<div class="chart-loading"><i class="fas fa-chart-simple"></i> Belum ada data baterai</div>';
        }
        
        // Pagination functions
        function goToPage(page) {
            if (page < 1 || page > <?= $total_pages ?>) return;
            const url = new URL(window.location.href);
            url.searchParams.set('page', page);
            url.searchParams.set('per_page', document.getElementById('perPageSelect').value);
            url.searchParams.set('sort_by', '<?= $sort_by ?>');
            url.searchParams.set('sort_order', '<?= $sort_order ?>');
            window.location.href = url.toString();
        }
        
        document.getElementById('perPageSelect').addEventListener('change', function() {
            const url = new URL(window.location.href);
            url.searchParams.set('page', 1);
            url.searchParams.set('per_page', this.value);
            url.searchParams.set('sort_by', '<?= $sort_by ?>');
            url.searchParams.set('sort_order', '<?= $sort_order ?>');
            window.location.href = url.toString();
        });
    </script>
</body>
</html>