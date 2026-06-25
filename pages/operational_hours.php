<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$auth->requireRole('admin');

// Proses update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Hapus semua dulu
    $db->exec("DELETE FROM operational_hours");
    
    // Insert ulang
    $days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    for ($i = 0; $i < 7; $i++) {
        $start = $_POST["start_$i"] ?? '00:00';
        $end = $_POST["end_$i"] ?? '00:00';
        $active = isset($_POST["active_$i"]) ? 1 : 0;
        
        $stmt = $db->prepare("INSERT INTO operational_hours (day_of_week, start_time, end_time, is_active) 
                               VALUES (:day, :start, :end, :active)");
        $stmt->execute([
            ':day' => $i,
            ':start' => $start,
            ':end' => $end,
            ':active' => $active
        ]);
    }
    
    $success = "Pengaturan jam operasional berhasil disimpan!";
}

// Ambil data saat ini
$settings = [];
for ($i = 0; $i < 7; $i++) {
    $stmt = $db->prepare("SELECT * FROM operational_hours WHERE day_of_week = :day");
    $stmt->execute([':day' => $i]);
    $settings[$i] = $stmt->fetch();
}

$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

// Hitung statistik rejected
$totalRejected = $db->query("SELECT COUNT(*) as total FROM gps_locations_rejected")->fetch()['total'];
$last24Rejected = $db->query("SELECT COUNT(*) as count FROM gps_locations_rejected WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetch()['count'];

// Hitung statistik tambahan
$totalWorkingDays = 0;
$activeWorkingDays = 0;
foreach ($settings as $setting) {
    if ($setting && $setting['is_active']) {
        $totalWorkingDays++;
        if ($setting['start_time'] != '00:00:00' && $setting['end_time'] != '00:00:00') {
            $activeWorkingDays++;
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jam Operasional - GPS Tracking System</title>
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
        
        /* Stats Grid - SAMA PERSIS DENGAN DASHBOARD */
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
        
        /* Form Card */
        .form-card {
            background: white;
            border-radius: 16px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .form-card h2 {
            font-size: 18px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f0f2f5;
        }
        
        .form-card h2 i {
            color: #667eea;
        }
        
        .table-container {
            overflow-x: auto;
            margin-bottom: 20px;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
            color: #555;
            font-size: 13px;
        }
        
        td {
            font-size: 14px;
            color: #333;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        input[type="time"] {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            background: white;
        }
        
        input[type="time"]:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }
        
        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: 0.3s;
            border-radius: 24px;
        }
        
        .slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: 0.3s;
            border-radius: 50%;
        }
        
        input:checked + .slider {
            background-color: #4CAF50;
        }
        
        input:checked + .slider:before {
            transform: translateX(26px);
        }
        
        .btn-save {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 14px 30px;
            border-radius: 10px;
            font-size: 16px;
            cursor: pointer;
            width: 100%;
            transition: all 0.3s;
            font-weight: 600;
        }
        
        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .btn-view {
            background: #ff9800;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.3s;
        }
        
        .btn-view:hover {
            background: #f57c00;
            transform: translateY(-1px);
        }
        
        .alert-success {
            background: #c6f6d5;
            color: #22543d;
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-note {
            background: #e3f2fd;
            color: #1565c0;
            padding: 15px 20px;
            border-radius: 12px;
            font-size: 13px;
            margin-top: 20px;
            display: flex;
            gap: 12px;
            align-items: flex-start;
        }
        
        .info-note i {
            font-size: 20px;
            margin-top: 2px;
        }
        
        .info-note code {
            background: rgba(0,0,0,0.05);
            padding: 2px 6px;
            border-radius: 4px;
            font-family: monospace;
        }
        
        @media (max-width: 768px) {
            body { padding: 12px; }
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
            .form-card {
                padding: 15px;
            }
            th, td { padding: 10px 8px; font-size: 12px; }
            input[type="time"] { padding: 5px 8px; font-size: 12px; }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Statistics Cards - SAMA PERSIS DENGAN DASHBOARD -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50, #45a049);">
                    <i class="fas fa-calendar-week"></i>
                </div>
                <div class="stat-info">
                    <h3>HARI KERJA</h3>
                    <div class="value"><?= $activeWorkingDays ?></div>
                    <div class="trend trend-up"><i class="fas fa-briefcase"></i> Hari aktif</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #2196F3, #1976D2);">
                    <i class="fas fa-trash-alt"></i>
                </div>
                <div class="stat-info">
                    <h3>TOTAL DITOLAK</h3>
                    <div class="value"><?= number_format($totalRejected) ?></div>
                    <div class="trend"><i class="fas fa-database"></i> Semua waktu</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #FF9800, #F57C00);">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3>DITOLAK (24 JAM)</h3>
                    <div class="value"><?= number_format($last24Rejected) ?></div>
                    <div class="trend trend-up"><i class="fas fa-chart-line"></i> Real-time</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #9C27B0, #7B1FA2);">
                    <i class="fas fa-chart-pie"></i>
                </div>
                <div class="stat-info">
                    <h3>AKTIF</h3>
                    <div class="value"><?= round(($activeWorkingDays / 7) * 100) ?>%</div>
                    <div class="trend">Dari 7 hari</div>
                </div>
            </div>
        </div>
        
        <!-- Form Card -->
        <div class="form-card">
            <h2><i class="fas fa-clock"></i> Jam Operasional Tracking</h2>
            
            <?php if (isset($success)): ?>
            <div class="alert-success">
                <i class="fas fa-check-circle"></i> <?= $success ?>
            </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th style="width: 20%">Hari</th>
                                <th style="width: 30%">Jam Mulai</th>
                                <th style="width: 30%">Jam Selesai</th>
                                <th style="width: 20%">Aktif</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($days as $i => $day): ?>
                            <tr>
                                <td>
                                    <strong><?= $day ?></strong>
                                    <?php if ($day == 'Sabtu' || $day == 'Minggu'): ?>
                                    <span style="font-size: 11px; color: #f44336; margin-left: 8px;">(Libur)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <input type="time" name="start_<?= $i ?>" 
                                           value="<?= isset($settings[$i]) ? substr($settings[$i]['start_time'], 0, 5) : '08:00' ?>">
                                </td>
                                <td>
                                    <input type="time" name="end_<?= $i ?>" 
                                           value="<?= isset($settings[$i]) ? substr($settings[$i]['end_time'], 0, 5) : '17:00' ?>">
                                </td>
                                <td>
                                    <label class="switch">
                                        <input type="checkbox" name="active_<?= $i ?>" 
                                               <?= (isset($settings[$i]) && $settings[$i]['is_active']) ? 'checked' : '' ?>>
                                        <span class="slider"></span>
                                    </label>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <button type="submit" class="btn-save">
                    <i class="fas fa-save"></i> Simpan Pengaturan
                </button>
            </form>
            
            <div class="info-note">
                <i class="fas fa-info-circle"></i>
                <div>
                    <strong>Catatan:</strong> Data GPS yang dikirim di luar jam operasional akan <strong>DITOLAK</strong> dan disimpan ke tabel <code>gps_locations_rejected</code>. 
                    Data yang ditolak tidak akan muncul di dashboard maupun peta.
                </div>
            </div>
        </div>
        
        <!-- Card Data Rejected -->
        <div class="form-card">
            <h2><i class="fas fa-trash-alt"></i> Data Rejected (Ditolak)</h2>
            <button class="btn-view" onclick="window.location.href='rejected_data.php'">
                <i class="fas fa-eye"></i> Lihat Data Rejected
            </button>
        </div>
    </div>
    
    <script>
        <?php if (isset($success)): ?>
        Swal.fire({
            icon: 'success',
            title: 'Berhasil',
            text: '<?= $success ?>',
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            background: '#1a1a2e',
            color: '#fff'
        });
        <?php endif; ?>
    </script>
</body>
</html>