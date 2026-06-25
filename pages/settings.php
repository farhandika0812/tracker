<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Hanya admin yang bisa akses
$auth->requireRole('admin');

// Proses update setting
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $offline_timeout = (int)$_POST['offline_timeout'] ?? 120;
    $map_default_lat = $_POST['map_default_lat'] ?? '-7.6878878';
    $map_default_lng = $_POST['map_default_lng'] ?? '109.0504579';
    $map_default_zoom = (int)$_POST['map_default_zoom'] ?? 15;
    
    // Validasi input
    if ($offline_timeout < 30) {
        $error = "Batas offline minimal 30 detik!";
    } elseif ($offline_timeout > 600) {
        $error = "Batas offline maksimal 600 detik (10 menit)!";
    } elseif ($map_default_zoom < 3 || $map_default_zoom > 19) {
        $error = "Zoom level harus antara 3 dan 19!";
    } elseif (!is_numeric($map_default_lat) || $map_default_lat < -90 || $map_default_lat > 90) {
        $error = "Latitude tidak valid!";
    } elseif (!is_numeric($map_default_lng) || $map_default_lng < -180 || $map_default_lng > 180) {
        $error = "Longitude tidak valid!";
    } else {
        try {
            // Update offline_timeout
            $stmt = $db->prepare("UPDATE system_settings SET setting_value = :value WHERE setting_key = 'offline_timeout_seconds'");
            $stmt->execute([':value' => $offline_timeout]);
            
            // Update map_default_lat
            $stmt = $db->prepare("UPDATE system_settings SET setting_value = :value WHERE setting_key = 'map_default_lat'");
            $stmt->execute([':value' => $map_default_lat]);
            
            // Update map_default_lng
            $stmt = $db->prepare("UPDATE system_settings SET setting_value = :value WHERE setting_key = 'map_default_lng'");
            $stmt->execute([':value' => $map_default_lng]);
            
            // Update map_default_zoom
            $stmt = $db->prepare("UPDATE system_settings SET setting_value = :value WHERE setting_key = 'map_default_zoom'");
            $stmt->execute([':value' => $map_default_zoom]);
            
            $message = "Pengaturan berhasil disimpan! Perubahan akan langsung berlaku.";
        } catch (Exception $e) {
            $error = "Gagal menyimpan: " . $e->getMessage();
        }
    }
}

// Ambil semua settings
$settings = [];
$stmt = $db->query("SELECT * FROM system_settings");
while ($row = $stmt->fetch()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$offline_timeout = $settings['offline_timeout_seconds'] ?? 120;
$map_default_lat = $settings['map_default_lat'] ?? '-7.6878878';
$map_default_lng = $settings['map_default_lng'] ?? '109.0504579';
$map_default_zoom = $settings['map_default_zoom'] ?? 15;

// Hitung rekomendasi berdasarkan interval kirim HP (biasanya 30 detik)
$recommended_timeout = 90; // 3x interval kirim
$interval_warning = ($offline_timeout < 60) ? 'warning' : (($offline_timeout > 180) ? 'warning' : 'good');
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan - GPS Tracking System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; padding: 20px; }
        .dashboard-container { max-width: 1400px; margin: 0 auto; }
        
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
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 6px 20px rgba(0,0,0,0.12); }
        .stat-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .stat-icon i { font-size: 28px; color: white; }
        .stat-info h3 { font-size: 13px; color: #888; margin-bottom: 6px; letter-spacing: 0.5px; }
        .stat-info .value { font-size: 32px; font-weight: bold; color: #1a1a2e; }
        .stat-info .trend { font-size: 11px; margin-top: 5px; }
        .trend-up { color: #4CAF50; }
        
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
        .form-card h2 i { color: #667eea; }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
            margin-bottom: 25px;
        }
        .form-group { margin-bottom: 0; }
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }
        .form-group label i { color: #667eea; width: 22px; margin-right: 8px; }
        .form-group input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s;
        }
        .form-group input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        .form-group .hint {
            font-size: 12px;
            color: #888;
            margin-top: 8px;
            line-height: 1.4;
        }
        .form-group .hint.warning { color: #f44336; }
        .form-group .hint.success { color: #4CAF50; }
        
        .current-value {
            background: #f8f9fa;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 12px;
            color: #555;
            margin-top: 10px;
            border-left: 3px solid #667eea;
            font-family: monospace;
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
        .alert-error {
            background: #fed7d7;
            color: #742a2a;
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* ========== DUA KOLOM SEJAJAR ========== */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-top: 25px;
        }
        
        .info-box {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 18px 20px;
            border-left: 4px solid #667eea;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        
        .info-box i {
            font-size: 22px;
            color: #667eea;
            margin-bottom: 12px;
        }
        
        .info-box strong {
            font-size: 15px;
            color: #1a1a2e;
            display: block;
            margin-bottom: 12px;
        }
        
        .info-box p {
            font-size: 12px;
            color: #555;
            margin-bottom: 8px;
            line-height: 1.5;
        }
        
        .info-box ul {
            margin-left: 20px;
            margin-top: 8px;
        }
        
        .info-box li {
            font-size: 12px;
            color: #555;
            margin-bottom: 6px;
            line-height: 1.4;
        }
        
        .recommendation-box {
            background: #fff8e1;
            border-radius: 12px;
            padding: 18px 20px;
            border-left: 4px solid #ff9800;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        
        .recommendation-box i {
            font-size: 22px;
            color: #ff9800;
            margin-bottom: 12px;
        }
        
        .recommendation-box strong {
            font-size: 15px;
            color: #e65100;
            display: block;
            margin-bottom: 12px;
        }
        
        .recommendation-box p {
            font-size: 12px;
            color: #e65100;
            margin-bottom: 8px;
            line-height: 1.5;
        }
        
        @media (max-width: 1024px) { 
            .form-grid { grid-template-columns: 1fr; gap: 20px; }
            .info-grid { grid-template-columns: 1fr; gap: 15px; }
        }
        
        @media (max-width: 768px) {
            body { padding: 12px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 12px; }
            .stat-card { padding: 15px; }
            .stat-icon { width: 45px; height: 45px; }
            .stat-icon i { font-size: 20px; }
            .stat-info .value { font-size: 24px; }
            .form-card { padding: 15px; }
            .info-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50, #45a049);">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="stat-info">
                    <h3>BATAS OFFLINE</h3>
                    <div class="value"><?= $offline_timeout ?> dtk</div>
                    <div class="trend trend-up"><i class="fas fa-hourglass-half"></i> <?= round($offline_timeout / 60, 1) ?> menit</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #2196F3, #1976D2);">
                    <i class="fas fa-search-plus"></i>
                </div>
                <div class="stat-info">
                    <h3>ZOOM PETA</h3>
                    <div class="value"><?= $map_default_zoom ?></div>
                    <div class="trend">Level zoom default</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #FF9800, #F57C00);">
                    <i class="fas fa-map-marker-alt"></i>
                </div>
                <div class="stat-info">
                    <h3>LATITUDE</h3>
                    <div class="value"><?= number_format((float)$map_default_lat, 8) ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #9C27B0, #7B1FA2);">
                    <i class="fas fa-map-pin"></i>
                </div>
                <div class="stat-info">
                    <h3>LONGITUDE</h3>
                    <div class="value"><?= number_format((float)$map_default_lng, 8) ?></div>
                </div>
            </div>
        </div>
        
        <!-- Form Card -->
        <div class="form-card">
            <h2><i class="fas fa-sliders-h"></i> Ubah Pengaturan</h2>
            
            <?php if ($message): ?>
            <div class="alert-success">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?>
            </div>
            <?php endif; ?>
            
            <?php if ($error): ?>
            <div class="alert-error">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
            </div>
            <?php endif; ?>
            
            <form method="POST" id="settingsForm">
                <div class="form-grid">
                    <div class="form-group">
                        <label><i class="fas fa-clock"></i> Batas Offline (detik)</label>
                        <input type="number" name="offline_timeout" id="offlineTimeout" 
                               value="<?= $offline_timeout ?>" min="30" max="600" step="10" required>
                        <div class="hint" id="offlineHint">
                            <i class="fas fa-info-circle"></i> Device dianggap offline jika tidak mengirim data dalam waktu X detik.
                            <br>Minimal 30 dtk, maksimal 600 dtk (10 menit).
                        </div>
                        <div class="current-value">
                            <i class="fas fa-chart-line"></i> Saat ini: <strong><?= $offline_timeout ?> detik</strong> 
                            (≈ <?= round($offline_timeout / 60, 1) ?> menit)
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-search-plus"></i> Default Zoom Peta</label>
                        <input type="number" name="map_default_zoom" value="<?= $map_default_zoom ?>" min="3" max="19" step="1">
                        <div class="hint">
                            <i class="fas fa-info-circle"></i> 3 = paling jauh (dunia), 19 = paling dekat (jalan).
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-map-marker-alt"></i> Default Latitude</label>
                        <input type="text" name="map_default_lat" value="<?= htmlspecialchars($map_default_lat) ?>" 
                               placeholder="-7.6878878" pattern="^-?[0-9]{1,2}\.?[0-9]*$">
                        <div class="hint">Koordinat awal saat peta pertama kali dibuka.</div>
                        <div class="current-value">
                            <i class="fas fa-crosshairs"></i> Saat ini: <?= htmlspecialchars($map_default_lat) ?>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-map-marker-alt"></i> Default Longitude</label>
                        <input type="text" name="map_default_lng" value="<?= htmlspecialchars($map_default_lng) ?>" 
                               placeholder="109.0504579" pattern="^-?[0-9]{1,3}\.?[0-9]*$">
                        <div class="hint">Koordinat awal saat peta pertama kali dibuka.</div>
                        <div class="current-value">
                            <i class="fas fa-crosshairs"></i> Saat ini: <?= htmlspecialchars($map_default_lng) ?>
                        </div>
                    </div>
                </div>
                
                <button type="submit" class="btn-save">
                    <i class="fas fa-save"></i> Simpan Pengaturan
                </button>
            </form>
            
            <!-- DUA KOLOM SEJAJAR -->
            <div class="info-grid">
                <!-- Kotak Rekomendasi -->
                <div class="recommendation-box">
                    <i class="fas fa-lightbulb"></i>
                    <strong>💡 Rekomendasi</strong>
                    <p>• Interval kirim data HP Colota biasanya <strong>30 detik</strong>.</p>
                    <p>• Batas offline yang direkomendasikan: <strong>90-120 detik</strong> (3-4 kali interval kirim).</p>
                    <p>• Batas offline <strong>terlalu kecil</strong> ( < 60 detik) → Device sering dianggap offline.</p>
                    <p>• Batas offline <strong>terlalu besar</strong> ( > 180 detik) → Device offline lambat terdeteksi.</p>
                </div>
                
                <!-- Kotak Efek Perubahan -->
                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <strong>📌 Efek Perubahan</strong>
                    <p>• Perubahan batas offline akan <strong>langsung berlaku</strong> tanpa perlu restart aplikasi.</p>
                    <p>• Device yang offline akan berubah warna menjadi <strong>merah</strong> setelah melewati batas waktu.</p>
                    <p>• Marker di peta akan mengecil/membesar secara otomatis sesuai level zoom.</p>
                    <p>• Perubahan koordinat pusat peta hanya berlaku untuk <strong>sesi baru</strong> atau refresh halaman.</p>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Validasi offline timeout
        var offlineInput = document.getElementById('offlineTimeout');
        var offlineHint = document.getElementById('offlineHint');
        
        function validateOfflineTimeout() {
            var value = parseInt(offlineInput.value);
            if (value < 60) {
                offlineHint.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ⚠️ Peringatan: Batas offline ' + value + ' detik terlalu kecil! Device sering dianggap offline. Rekomendasi: 90-120 detik.';
                offlineHint.style.color = '#f44336';
            } else if (value > 180) {
                offlineHint.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ⚠️ Peringatan: Batas offline ' + value + ' detik terlalu besar! Device offline lambat terdeteksi. Rekomendasi: 90-120 detik.';
                offlineHint.style.color = '#ff9800';
            } else {
                offlineHint.innerHTML = '<i class="fas fa-check-circle"></i> ✅ Optimal: Batas offline ' + value + ' detik sesuai rekomendasi.';
                offlineHint.style.color = '#4CAF50';
            }
        }
        
        if (offlineInput) {
            offlineInput.addEventListener('input', validateOfflineTimeout);
            validateOfflineTimeout();
        }
        
        <?php if ($message): ?>
        Swal.fire({
            icon: 'success',
            title: 'Berhasil',
            text: '<?= htmlspecialchars($message) ?>',
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            background: '#1a1a2e',
            color: '#fff'
        });
        <?php endif; ?>
        
        <?php if ($error): ?>
        Swal.fire({
            icon: 'error',
            title: 'Gagal',
            text: '<?= htmlspecialchars($error) ?>',
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 4000,
            background: '#1a1a2e',
            color: '#fff'
        });
        <?php endif; ?>
    </script>
</body>
</html>