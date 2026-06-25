<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Hanya admin dan manager yang bisa akses
$auth->requireLogin();
$current_user = $auth->getCurrentUser();
if ($current_user['role'] !== 'admin' && $current_user['role'] !== 'manager') {
    header('Location: ../menu.php?page=dashboard');
    exit();
}

// Filter dari request
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$device_id = $_GET['device_id'] ?? '';
$report_type = $_GET['report_type'] ?? 'daily';
$export_pdf = isset($_GET['export_pdf']) ? true : false;

// ========== PAGINATION UNTUK TRIP REPORT ==========
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 15;
$offset = ($page - 1) * $per_page;

$allowed_per_page = [10, 15, 25, 50, 100];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 15;
}

// Ambil semua device untuk filter
$devices = $db->query("SELECT device_id, employee_name FROM device_api_keys ORDER BY employee_name")->fetchAll();

// ========== PROSES DATA UNTUK LAPORAN ==========

// 1. Data untuk grafik aktivitas per hari (tetap 30 hari terakhir)
$dailyData = [];
$dailyLabels = [];
for ($i = 30; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $label = date('d M', strtotime($date));
    $dailyLabels[] = $label;
    
    $sql = "SELECT COUNT(*) as count FROM gps_locations 
            WHERE DATE(device_timestamp) = :date";
    $params = [':date' => $date];
    if (!empty($device_id)) {
        $sql .= " AND device_id = :device_id";
        $params[':device_id'] = $device_id;
    }
    $stmt = $db->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->execute();
    $dailyData[] = $stmt->fetch()['count'];
}

// 2. Data untuk grafik kecepatan rata-rata per hari
$speedDailyData = [];
for ($i = 30; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $sql = "SELECT AVG(speed) as avg_speed FROM gps_locations 
            WHERE DATE(device_timestamp) = :date AND speed > 0";
    $params = [':date' => $date];
    if (!empty($device_id)) {
        $sql .= " AND device_id = :device_id";
        $params[':device_id'] = $device_id;
    }
    $stmt = $db->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->execute();
    $speedDailyData[] = round($stmt->fetch()['avg_speed'] ?? 0, 1);
}

// 3. Data ringkasan harian (DENGAN PAGINATION)
// Hitung total data ringkasan harian
$countSummarySql = "SELECT COUNT(DISTINCT DATE(device_timestamp)) as total
                    FROM gps_locations
                    WHERE device_timestamp BETWEEN :start_date AND :end_date";
$countSummaryParams = [':start_date' => $start_date . ' 00:00:00', ':end_date' => $end_date . ' 23:59:59'];

if (!empty($device_id)) {
    $countSummarySql .= " AND device_id = :device_id";
    $countSummaryParams[':device_id'] = $device_id;
}

$stmt = $db->prepare($countSummarySql);
foreach ($countSummaryParams as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$total_summary_records = $stmt->fetch()['total'];
$total_summary_pages = ceil($total_summary_records / $per_page);

// Query ringkasan harian dengan pagination
$summarySql = "SELECT 
                DATE(device_timestamp) as tanggal,
                COUNT(DISTINCT device_id) as total_devices,
                COUNT(*) as total_points,
                ROUND(AVG(speed), 1) as avg_speed,
                MAX(speed) as max_speed,
                ROUND(AVG(battery_level), 0) as avg_battery
               FROM gps_locations
               WHERE device_timestamp BETWEEN :start_date AND :end_date";

$summaryParams = [':start_date' => $start_date . ' 00:00:00', ':end_date' => $end_date . ' 23:59:59'];

if (!empty($device_id)) {
    $summarySql .= " AND device_id = :device_id";
    $summaryParams[':device_id'] = $device_id;
}

$summarySql .= " GROUP BY DATE(device_timestamp)
                 ORDER BY tanggal DESC
                 LIMIT :limit OFFSET :offset";

$stmt = $db->prepare($summarySql);
foreach ($summaryParams as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$summaryData = $stmt->fetchAll();

// 4. Data laporan perjalanan per karyawan (dengan pagination)
$countTripSql = "SELECT COUNT(DISTINCT dk.device_id) as total
                 FROM device_api_keys dk
                 WHERE dk.is_active = 1";
$countTripParams = [];

if (!empty($device_id)) {
    $countTripSql .= " AND dk.device_id = :device_id";
    $countTripParams[':device_id'] = $device_id;
}

$stmt = $db->prepare($countTripSql);
foreach ($countTripParams as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$total_trip_records = $stmt->fetch()['total'];
$total_trip_pages = ceil($total_trip_records / $per_page);

$tripSql = "SELECT 
            dk.device_id,
            dk.employee_name,
            dk.department,
            COUNT(l.id) as total_points,
            MIN(l.device_timestamp) as first_time,
            MAX(l.device_timestamp) as last_time,
            ROUND(AVG(CASE WHEN l.speed > 0 THEN l.speed END), 1) as avg_speed,
            MAX(l.speed) as max_speed,
            ROUND(AVG(l.battery_level), 0) as avg_battery,
            (SELECT COUNT(*) FROM gps_locations l2 WHERE l2.device_id = dk.device_id AND l2.device_timestamp BETWEEN :start_date2 AND :end_date2) as total_data
            FROM device_api_keys dk
            LEFT JOIN gps_locations l ON dk.device_id = l.device_id 
                AND l.device_timestamp BETWEEN :start_date1 AND :end_date1
            WHERE dk.is_active = 1";

$params = [
    ':start_date1' => $start_date . ' 00:00:00', 
    ':end_date1' => $end_date . ' 23:59:59',
    ':start_date2' => $start_date . ' 00:00:00', 
    ':end_date2' => $end_date . ' 23:59:59'
];

if (!empty($device_id)) {
    $tripSql .= " AND dk.device_id = :device_id";
    $params[':device_id'] = $device_id;
}

$tripSql .= " GROUP BY dk.device_id, dk.employee_name, dk.department
              ORDER BY dk.employee_name
              LIMIT :limit OFFSET :offset";

$stmt = $db->prepare($tripSql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$tripData = $stmt->fetchAll();

// 5. Statistik keseluruhan
$statsSql = "SELECT 
              COUNT(DISTINCT device_id) as active_devices,
              COUNT(*) as total_points,
              ROUND(AVG(speed), 1) as overall_avg_speed,
              MAX(speed) as overall_max_speed,
              ROUND(AVG(battery_level), 0) as overall_avg_battery
             FROM gps_locations
             WHERE device_timestamp BETWEEN :start_date AND :end_date";
$statsParams = [':start_date' => $start_date . ' 00:00:00', ':end_date' => $end_date . ' 23:59:59'];
if (!empty($device_id)) {
    $statsSql .= " AND device_id = :device_id";
    $statsParams[':device_id'] = $device_id;
}
$stmt = $db->prepare($statsSql);
foreach ($statsParams as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$stats = $stmt->fetch();

// Export PDF
if ($export_pdf) {
    require_once __DIR__ . '/../fpdf/fpdf.php';
    
    class PDF extends FPDF {
        function Header() {
            $this->SetFont('Arial', 'B', 12);
            $this->Cell(0, 10, 'GPS Tracking System - Laporan Tracking', 0, 1, 'C');
            $this->SetFont('Arial', '', 10);
            $this->Cell(0, 6, 'Periode: ' . date('d/m/Y', strtotime($GLOBALS['start_date'])) . ' - ' . date('d/m/Y', strtotime($GLOBALS['end_date'])), 0, 1, 'C');
            $this->Ln(5);
        }
        
        function Footer() {
            $this->SetY(-15);
            $this->SetFont('Arial', 'I', 8);
            $this->Cell(0, 10, 'Halaman ' . $this->PageNo(), 0, 0, 'C');
        }
    }
    
    $pdf = new PDF('L', 'mm', 'A4');
    $pdf->AddPage();
    $pdf->SetFont('Arial', 'B', 10);
    
    $pdf->Cell(30, 8, 'Device ID', 1);
    $pdf->Cell(40, 8, 'Nama Karyawan', 1);
    $pdf->Cell(30, 8, 'Total Data', 1);
    $pdf->Cell(30, 8, 'Rata2 Speed', 1);
    $pdf->Cell(30, 8, 'Max Speed', 1);
    $pdf->Cell(30, 8, 'Rata2 Baterai', 1);
    $pdf->Cell(40, 8, 'Aktivitas', 1);
    $pdf->Ln();
    
    $pdf->SetFont('Arial', '', 9);
    foreach ($tripData as $row) {
        $pdf->Cell(30, 7, $row['device_id'], 1);
        $pdf->Cell(40, 7, $row['employee_name'] ?? $row['device_id'], 1);
        $pdf->Cell(30, 7, number_format($row['total_data']), 1);
        $pdf->Cell(30, 7, $row['avg_speed'] . ' km/h', 1);
        $pdf->Cell(30, 7, $row['max_speed'] . ' km/h', 1);
        $pdf->Cell(30, 7, $row['avg_battery'] . '%', 1);
        $pdf->Cell(40, 7, date('H:i', strtotime($row['first_time'])) . ' - ' . date('H:i', strtotime($row['last_time'])), 1);
        $pdf->Ln();
    }
    
    $pdf->Output('D', 'laporan_tracking_' . date('Y-m-d') . '.pdf');
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - GPS Tracking System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; padding: 20px; }
        .container { max-width: 1400px; margin: 0 auto; }
        .card { background: white; border-radius: 16px; padding: 25px; margin-bottom: 25px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .card h2 { font-size: 18px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; padding-bottom: 12px; border-bottom: 2px solid #f0f2f5; }
        .card h2 i { color: #667eea; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .stat-card { background: white; border-radius: 16px; padding: 20px; display: flex; align-items: center; gap: 15px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .stat-icon { width: 55px; height: 55px; border-radius: 14px; display: flex; align-items: center; justify-content: center; }
        .stat-icon i { font-size: 24px; color: white; }
        .stat-info h3 { font-size: 12px; color: #888; margin-bottom: 5px; }
        .stat-info .value { font-size: 28px; font-weight: bold; color: #1a1a2e; }
        .filter-bar { background: #f8f9fa; padding: 20px; border-radius: 12px; margin-bottom: 20px; display: flex; flex-wrap: wrap; gap: 15px; align-items: flex-end; }
        .filter-group { display: flex; flex-direction: column; gap: 6px; }
        .filter-group label { font-size: 12px; font-weight: 600; color: #555; }
        .filter-group input, .filter-group select { padding: 8px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 13px; min-width: 150px; }
        .btn-filter { background: linear-gradient(135deg, #667eea, #764ba2); color: white; border: none; padding: 8px 20px; border-radius: 8px; cursor: pointer; font-size: 13px; }
        .btn-export { background: #f44336; color: white; border: none; padding: 8px 20px; border-radius: 8px; cursor: pointer; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; }
        .charts-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .chart-card { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .chart-card h3 { font-size: 14px; margin-bottom: 15px; color: #333; }
        .chart-container { height: 250px; position: relative; }
        .table-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .entries-info { font-size: 13px; color: #666; }
        .per-page-select { display: flex; align-items: center; gap: 8px; }
        .per-page-select select { padding: 6px 10px; border: 1px solid #ddd; border-radius: 6px; font-size: 13px; background: white; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; }
        th { background: #f8f9fa; font-weight: 600; color: #555; }
        tr:hover { background: #f8f9fa; }
        .table-container { overflow-x: auto; }
        .pagination-container { display: flex; justify-content: space-between; align-items: center; margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee; flex-wrap: wrap; gap: 15px; }
        .pagination { display: flex; gap: 5px; flex-wrap: wrap; }
        .page-btn { min-width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; padding: 0 10px; border: 1px solid #ddd; background: white; color: #555; border-radius: 8px; cursor: pointer; font-size: 13px; transition: all 0.2s; }
        .page-btn:hover { background: #667eea; border-color: #667eea; color: white; }
        .page-btn.active { background: #667eea; border-color: #667eea; color: white; }
        .page-btn.disabled { opacity: 0.5; cursor: not-allowed; }
        .no-data { text-align: center; padding: 40px; color: #999; }
        @media (max-width: 768px) { body { padding: 12px; } .card { padding: 15px; } .filter-bar { flex-direction: column; align-items: stretch; } .charts-grid { grid-template-columns: 1fr; } .table-header { flex-direction: column; align-items: stretch; } .pagination-container { flex-direction: column; align-items: center; } }
    </style>
</head>
<body>
    <div class="container">
        <!-- STATISTIK CARD -->
        <div class="stats-grid">
            <div class="stat-card"><div class="stat-icon" style="background: linear-gradient(135deg, #667eea, #764ba2);"><i class="fas fa-microchip"></i></div><div class="stat-info"><h3>DEVICE AKTIF</h3><div class="value"><?= number_format($stats['active_devices'] ?? 0) ?></div></div></div>
            <div class="stat-card"><div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50, #45a049);"><i class="fas fa-database"></i></div><div class="stat-info"><h3>TOTAL DATA</h3><div class="value"><?= number_format($stats['total_points'] ?? 0) ?></div></div></div>
            <div class="stat-card"><div class="stat-icon" style="background: linear-gradient(135deg, #FF9800, #F57C00);"><i class="fas fa-tachometer-alt"></i></div><div class="stat-info"><h3>RATA-RATA SPEED</h3><div class="value"><?= ($stats['overall_avg_speed'] ?? 0) ?> km/h</div></div></div>
            <div class="stat-card"><div class="stat-icon" style="background: linear-gradient(135deg, #9C27B0, #7B1FA2);"><i class="fas fa-battery-full"></i></div><div class="stat-info"><h3>RATA-RATA BATERAI</h3><div class="value"><?= ($stats['overall_avg_battery'] ?? 0) ?>%</div></div></div>
        </div>
        
        <!-- FILTER -->
        <div class="card">
            <h2><i class="fas fa-filter"></i> Filter Laporan</h2>
            <form method="GET" id="filterForm">
                <div class="filter-bar">
                    <div class="filter-group"><label>Tanggal Mulai</label><input type="date" name="start_date" value="<?= $start_date ?>"></div>
                    <div class="filter-group"><label>Tanggal Selesai</label><input type="date" name="end_date" value="<?= $end_date ?>"></div>
                    <div class="filter-group"><label>Device</label><select name="device_id"><option value="">Semua Device</option><?php foreach ($devices as $d): ?><option value="<?= htmlspecialchars($d['device_id']) ?>" <?= $device_id == $d['device_id'] ? 'selected' : '' ?>><?= htmlspecialchars($d['employee_name'] ?? $d['device_id']) ?></option><?php endforeach; ?></select></div>
                    <div class="filter-group"><label>Tipe Laporan</label><select name="report_type" id="reportTypeSelect"><option value="daily" <?= $report_type == 'daily' ? 'selected' : '' ?>>Ringkasan Harian</option><option value="trip" <?= $report_type == 'trip' ? 'selected' : '' ?>>Perjalanan per Karyawan</option></select></div>
                    <div class="filter-group"><button type="submit" class="btn-filter"><i class="fas fa-search"></i> Tampilkan</button></div>
                    <div class="filter-group"><button type="button" class="btn-export" onclick="exportPDF()"><i class="fas fa-file-pdf"></i> Export PDF</button></div>
                </div>
            </form>
        </div>
        
        <!-- GRAFIK -->
        <div class="charts-grid">
            <div class="chart-card"><h3><i class="fas fa-chart-line"></i> Aktivitas Tracking (30 Hari Terakhir)</h3><div class="chart-container"><canvas id="activityChart"></canvas></div></div>
            <div class="chart-card"><h3><i class="fas fa-tachometer-alt"></i> Rata-rata Kecepatan (km/h)</h3><div class="chart-container"><canvas id="speedChart"></canvas></div></div>
        </div>
        
        <!-- TABEL LAPORAN -->
        <div class="card">
            <h2><i class="fas fa-table"></i> <?= $report_type == 'daily' ? 'Ringkasan Harian' : 'Laporan Perjalanan Karyawan' ?></h2>
            
            <?php if ($report_type == 'daily'): ?>
            <!-- TABEL RINGKASAN HARIAN DENGAN PAGINATION -->
            <div class="table-header">
                <div class="entries-info">
                    Menampilkan <strong><?= $offset + 1 ?></strong> - <strong><?= min($offset + $per_page, $total_summary_records) ?></strong> dari <strong><?= number_format($total_summary_records) ?></strong> hari
                </div>
                <div class="per-page-select">
                    <label>Tampilkan</label>
                    <select id="perPageSelectDaily">
                        <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10</option>
                        <option value="15" <?= $per_page == 15 ? 'selected' : '' ?>>15</option>
                        <option value="25" <?= $per_page == 25 ? 'selected' : '' ?>>25</option>
                        <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50</option>
                        <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100</option>
                    </select>
                    <label>hari</label>
                </div>
            </div>
            
            <div class="table-container">
                <?php if (count($summaryData) > 0): ?>
                <table>
                    <thead><tr><th>Tanggal</th><th>Device Aktif</th><th>Total Data</th><th>Rata-rata Speed</th><th>Max Speed</th><th>Rata-rata Baterai</th></tr></thead>
                    <tbody>
                        <?php foreach ($summaryData as $row): ?>
                        <tr>
                            <td><?= date('d/m/Y', strtotime($row['tanggal'])) ?></td>
                            <td><?= number_format($row['total_devices']) ?> device</td>
                            <td><?= number_format($row['total_points']) ?> point</td>
                            <td><?= $row['avg_speed'] ?> km/h</td>
                            <td><?= $row['max_speed'] ?> km/h</td>
                            <td><?= $row['avg_battery'] ?>%</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="no-data">Tidak ada data untuk periode ini</div>
                <?php endif; ?>
            </div>
            
            <!-- PAGINATION UNTUK RINGKASAN HARIAN -->
            <?php if ($total_summary_pages > 1): ?>
            <div class="pagination-container">
                <div class="page-info">Halaman <?= $page ?> dari <?= $total_summary_pages ?></div>
                <div class="pagination">
                    <button class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>" onclick="goToPageDaily(<?= $page - 1 ?>)" <?= $page <= 1 ? 'disabled' : '' ?>><i class="fas fa-chevron-left"></i> Prev</button>
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_summary_pages, $page + 2);
                    if ($start_page > 1) {
                        echo '<button class="page-btn" onclick="goToPageDaily(1)">1</button>';
                        if ($start_page > 2) echo '<span style="padding: 0 5px;">...</span>';
                    }
                    for ($i = $start_page; $i <= $end_page; $i++) {
                        $active = $i == $page ? 'active' : '';
                        echo '<button class="page-btn ' . $active . '" onclick="goToPageDaily(' . $i . ')">' . $i . '</button>';
                    }
                    if ($end_page < $total_summary_pages) {
                        if ($end_page < $total_summary_pages - 1) echo '<span style="padding: 0 5px;">...</span>';
                        echo '<button class="page-btn" onclick="goToPageDaily(' . $total_summary_pages . ')">' . $total_summary_pages . '</button>';
                    }
                    ?>
                    <button class="page-btn <?= $page >= $total_summary_pages ? 'disabled' : '' ?>" onclick="goToPageDaily(<?= $page + 1 ?>)" <?= $page >= $total_summary_pages ? 'disabled' : '' ?>>Next <i class="fas fa-chevron-right"></i></button>
                </div>
            </div>
            <?php endif; ?>
            
            <?php else: ?>
            <!-- TABEL PERJALANAN KARYAWAN DENGAN PAGINATION -->
            <div class="table-header">
                <div class="entries-info">
                    Menampilkan <strong><?= $offset + 1 ?></strong> - <strong><?= min($offset + $per_page, $total_trip_records) ?></strong> dari <strong><?= number_format($total_trip_records) ?></strong> karyawan
                </div>
                <div class="per-page-select">
                    <label>Tampilkan</label>
                    <select id="perPageSelectTrip">
                        <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10</option>
                        <option value="15" <?= $per_page == 15 ? 'selected' : '' ?>>15</option>
                        <option value="25" <?= $per_page == 25 ? 'selected' : '' ?>>25</option>
                        <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50</option>
                        <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100</option>
                    </select>
                    <label>karyawan</label>
                </div>
            </div>
            
            <div class="table-container">
                <?php if (count($tripData) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Device ID</th>
                            <th>Nama Karyawan</th>
                            <th>Departemen</th>
                            <th>Total Data</th>
                            <th>Rata-rata Speed</th>
                            <th>Max Speed</th>
                            <th>Rata-rata Baterai</th>
                            <th>Aktivitas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tripData as $row): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['device_id']) ?></strong></td>
                            <td><?= htmlspecialchars($row['employee_name'] ?? $row['device_id']) ?></td>
                            <td><?= htmlspecialchars($row['department'] ?? '-') ?></td>
                            <td><?= number_format($row['total_data']) ?> titik</td>
                            <td><?= $row['avg_speed'] ?> km/h</td>
                            <td><?= $row['max_speed'] ?> km/h</td>
                            <td><?= $row['avg_battery'] ?>%</td>
                            <td><?= $row['total_points'] > 0 ? date('H:i', strtotime($row['first_time'])) . ' - ' . date('H:i', strtotime($row['last_time'])) : '-' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="no-data">Tidak ada data untuk periode ini</div>
                <?php endif; ?>
            </div>
            
            <!-- PAGINATION UNTUK PERJALANAN KARYAWAN -->
            <?php if ($total_trip_pages > 1): ?>
            <div class="pagination-container">
                <div class="page-info">Halaman <?= $page ?> dari <?= $total_trip_pages ?></div>
                <div class="pagination">
                    <button class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>" onclick="goToPageTrip(<?= $page - 1 ?>)" <?= $page <= 1 ? 'disabled' : '' ?>><i class="fas fa-chevron-left"></i> Prev</button>
                    <?php
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_trip_pages, $page + 2);
                    if ($start_page > 1) {
                        echo '<button class="page-btn" onclick="goToPageTrip(1)">1</button>';
                        if ($start_page > 2) echo '<span style="padding: 0 5px;">...</span>';
                    }
                    for ($i = $start_page; $i <= $end_page; $i++) {
                        $active = $i == $page ? 'active' : '';
                        echo '<button class="page-btn ' . $active . '" onclick="goToPageTrip(' . $i . ')">' . $i . '</button>';
                    }
                    if ($end_page < $total_trip_pages) {
                        if ($end_page < $total_trip_pages - 1) echo '<span style="padding: 0 5px;">...</span>';
                        echo '<button class="page-btn" onclick="goToPageTrip(' . $total_trip_pages . ')">' . $total_trip_pages . '</button>';
                    }
                    ?>
                    <button class="page-btn <?= $page >= $total_trip_pages ? 'disabled' : '' ?>" onclick="goToPageTrip(<?= $page + 1 ?>)" <?= $page >= $total_trip_pages ? 'disabled' : '' ?>>Next <i class="fas fa-chevron-right"></i></button>
                </div>
            </div>
            <?php endif; ?>
            
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        const dailyLabels = <?php echo json_encode($dailyLabels); ?>;
        const dailyData = <?php echo json_encode($dailyData); ?>;
        const speedDailyData = <?php echo json_encode($speedDailyData); ?>;
        
        new Chart(document.getElementById('activityChart'), {
            type: 'line',
            data: { labels: dailyLabels, datasets: [{ label: 'Jumlah Data GPS', data: dailyData, borderColor: '#667eea', backgroundColor: 'rgba(102,126,234,0.1)', borderWidth: 2, fill: true, tension: 0.3 }] },
            options: { responsive: true, maintainAspectRatio: false }
        });
        
        new Chart(document.getElementById('speedChart'), {
            type: 'line',
            data: { labels: dailyLabels, datasets: [{ label: 'Rata-rata Kecepatan (km/h)', data: speedDailyData, borderColor: '#FF9800', backgroundColor: 'rgba(255,152,0,0.1)', borderWidth: 2, fill: true, tension: 0.3 }] },
            options: { responsive: true, maintainAspectRatio: false }
        });
        
        function exportPDF() { 
            let url = window.location.href; 
            url += (url.includes('?') ? '&' : '?') + 'export_pdf=1'; 
            window.open(url, '_blank'); 
        }
        
        // Pagination untuk Ringkasan Harian
        function goToPageDaily(page) {
            if (page < 1 || page > <?= $total_summary_pages ?>) return;
            let url = new URL(window.location.href);
            url.searchParams.set('page', page);
            url.searchParams.set('per_page', document.getElementById('perPageSelectDaily').value);
            window.location.href = url.toString();
        }
        
        document.getElementById('perPageSelectDaily')?.addEventListener('change', function() {
            let url = new URL(window.location.href);
            url.searchParams.set('page', 1);
            url.searchParams.set('per_page', this.value);
            window.location.href = url.toString();
        });
        
        // Pagination untuk Perjalanan Karyawan
        function goToPageTrip(page) {
            if (page < 1 || page > <?= $total_trip_pages ?>) return;
            let url = new URL(window.location.href);
            url.searchParams.set('page', page);
            url.searchParams.set('per_page', document.getElementById('perPageSelectTrip').value);
            window.location.href = url.toString();
        }
        
        document.getElementById('perPageSelectTrip')?.addEventListener('change', function() {
            let url = new URL(window.location.href);
            url.searchParams.set('page', 1);
            url.searchParams.set('per_page', this.value);
            window.location.href = url.toString();
        });
        
        document.getElementById('filterForm').addEventListener('submit', function() {
            let url = new URL(window.location.href);
            url.searchParams.delete('page');
        });
    </script>
</body>
</html>