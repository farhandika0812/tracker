<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$auth->requireRole('admin');

// Deteksi apakah request via AJAX
$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

$message = '';
$error = '';

// ========== PROSES AJAX REQUEST (SEMUA CRUD) ==========
if ($is_ajax && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $action = $_POST['action'] ?? '';
    $response = ['success' => false, 'message' => ''];
    
    try {
        // ACTION: TAMBAH
        if ($action === 'add') {
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $center_latitude = trim($_POST['center_latitude'] ?? '');
            $center_longitude = trim($_POST['center_longitude'] ?? '');
            $radius = (int)($_POST['radius'] ?? 100);
            $type = $_POST['type'] ?? 'circle';
            $coordinates = $_POST['coordinates'] ?? null;
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            
            if (empty($name) || empty($center_latitude) || empty($center_longitude)) {
                $response['message'] = "Nama, latitude, dan longitude harus diisi!";
            } else {
                $stmt = $db->prepare("INSERT INTO geofences (name, description, center_latitude, center_longitude, radius, type, coordinates, is_active) 
                                       VALUES (:name, :description, :center_latitude, :center_longitude, :radius, :type, :coordinates, :is_active)");
                if ($stmt->execute([
                    ':name' => $name,
                    ':description' => $description,
                    ':center_latitude' => $center_latitude,
                    ':center_longitude' => $center_longitude,
                    ':radius' => $radius,
                    ':type' => $type,
                    ':coordinates' => $coordinates,
                    ':is_active' => $is_active
                ])) {
                    $response['success'] = true;
                    $response['message'] = "Geofence '$name' berhasil ditambahkan!";
                } else {
                    $response['message'] = "Gagal menambahkan geofence!";
                }
            }
        } 
        // ACTION: EDIT
        elseif ($action === 'edit') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $center_latitude = trim($_POST['center_latitude'] ?? '');
            $center_longitude = trim($_POST['center_longitude'] ?? '');
            $radius = (int)($_POST['radius'] ?? 100);
            $type = $_POST['type'] ?? 'circle';
            $coordinates = $_POST['coordinates'] ?? null;
            $is_active = isset($_POST['is_active']) ? 1 : 0;
            
            if (empty($name) || empty($center_latitude) || empty($center_longitude)) {
                $response['message'] = "Nama, latitude, dan longitude harus diisi!";
            } else {
                $stmt = $db->prepare("UPDATE geofences SET 
                                       name = :name, 
                                       description = :description, 
                                       center_latitude = :center_latitude, 
                                       center_longitude = :center_longitude, 
                                       radius = :radius, 
                                       type = :type, 
                                       coordinates = :coordinates, 
                                       is_active = :is_active 
                                       WHERE id = :id");
                if ($stmt->execute([
                    ':id' => $id,
                    ':name' => $name,
                    ':description' => $description,
                    ':center_latitude' => $center_latitude,
                    ':center_longitude' => $center_longitude,
                    ':radius' => $radius,
                    ':type' => $type,
                    ':coordinates' => $coordinates,
                    ':is_active' => $is_active
                ])) {
                    $response['success'] = true;
                    $response['message'] = "Geofence '$name' berhasil diupdate!";
                } else {
                    $response['message'] = "Gagal mengupdate geofence!";
                }
            }
        }
        // ACTION: GET DATA (untuk edit)
        elseif ($action === 'get') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $db->prepare("SELECT * FROM geofences WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $data = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($data) {
                $response['success'] = true;
                $response['data'] = $data;
            } else {
                $response['message'] = "Geofence tidak ditemukan!";
            }
        }
        // ACTION: TOGGLE STATUS
        elseif ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $db->prepare("UPDATE geofences SET is_active = NOT is_active WHERE id = :id");
            if ($stmt->execute([':id' => $id])) {
                $response['success'] = true;
                $response['message'] = "Status geofence berhasil diubah!";
            } else {
                $response['message'] = "Gagal mengubah status!";
            }
        }
        // ACTION: DELETE
        elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $db->prepare("DELETE FROM geofences WHERE id = :id");
            if ($stmt->execute([':id' => $id])) {
                $response['success'] = true;
                $response['message'] = "Geofence berhasil dihapus!";
            } else {
                $response['message'] = "Gagal menghapus geofence!";
            }
        }
        else {
            $response['message'] = "Action tidak dikenal!";
        }
    } catch (Exception $e) {
        $response['message'] = "Error: " . $e->getMessage();
    }
    
    echo json_encode($response);
    exit;
}

// ========== AMBIL DATA UNTUK TAMPILAN ==========
$geofences = $db->query("SELECT * FROM geofences ORDER BY is_active DESC, created_at DESC")->fetchAll();

// Statistik
$total_geofences = count($geofences);
$active_geofences = $db->query("SELECT COUNT(*) as count FROM geofences WHERE is_active = 1")->fetch()['count'];
$inactive_geofences = $db->query("SELECT COUNT(*) as count FROM geofences WHERE is_active = 0")->fetch()['count'];
$circle_count = $db->query("SELECT COUNT(*) as count FROM geofences WHERE type = 'circle'")->fetch()['count'];
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Geofence Management - GPS Tracking System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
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
        .table-toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px; }
        .btn-add { background: linear-gradient(135deg, #4CAF50, #45a049); color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 14px; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn-add:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(76,175,80,0.4); }
        .table-container { overflow-x: auto; border-radius: 12px; border: 1px solid #eee; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { background: #1a1a2e; color: white; padding: 14px 12px; text-align: left; font-weight: 600; }
        td { padding: 12px; border-bottom: 1px solid #eee; color: #333; vertical-align: middle; }
        tr:hover { background: #f8f9fa; }
        .status-active { display: inline-block; padding: 4px 12px; background: #4CAF50; color: white; border-radius: 20px; font-size: 11px; }
        .status-inactive { display: inline-block; padding: 4px 12px; background: #f44336; color: white; border-radius: 20px; font-size: 11px; }
        .badge-circle { display: inline-block; padding: 4px 12px; background: #2196F3; color: white; border-radius: 20px; font-size: 11px; }
        .btn-action { padding: 5px 10px; border-radius: 6px; font-size: 12px; text-decoration: none; margin: 0 2px; display: inline-block; cursor: pointer; border: none; }
        .btn-edit { background: #2196F3; color: white; }
        .btn-toggle { background: #FF9800; color: white; }
        .btn-delete { background: #f44336; color: white; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; justify-content: center; align-items: center; }
        .modal.active { display: flex; }
        .modal-content { background: white; border-radius: 20px; width: 650px; max-width: 90%; box-shadow: 0 20px 40px rgba(0,0,0,0.3); animation: modalFadeIn 0.2s ease; }
        @keyframes modalFadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .modal-header { padding: 18px 25px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; border-radius: 20px 20px 0 0; display: flex; justify-content: space-between; align-items: center; }
        .modal-header h3 { font-size: 18px; margin: 0; }
        .modal-close { background: none; border: none; color: white; font-size: 24px; cursor: pointer; opacity: 0.7; }
        .modal-close:hover { opacity: 1; }
        .modal-body { padding: 20px 25px; max-height: calc(90vh - 120px); overflow-y: auto; }
        .modal-form-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; }
        .modal-form-group { margin-bottom: 0; }
        .modal-form-group label { display: block; margin-bottom: 6px; font-weight: 600; color: #333; font-size: 12px; }
        .modal-form-group input, .modal-form-group select, .modal-form-group textarea { width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 8px; font-size: 13px; }
        .modal-form-group input:focus, .modal-form-group select:focus, .modal-form-group textarea:focus { outline: none; border-color: #667eea; }
        .modal-full-width { grid-column: span 2; }
        .modal-checkbox { display: flex; align-items: center; gap: 10px; margin-top: 8px; }
        .modal-checkbox input { width: auto; }
        .modal-footer { padding: 15px 25px; border-top: 1px solid #eee; display: flex; justify-content: flex-end; gap: 12px; }
        .btn-modal-save { background: linear-gradient(135deg, #667eea, #764ba2); color: white; border: none; padding: 8px 20px; border-radius: 8px; cursor: pointer; font-size: 13px; }
        .btn-modal-cancel { background: #718096; color: white; border: none; padding: 8px 20px; border-radius: 8px; cursor: pointer; font-size: 13px; }
        .map-preview { height: 180px; width: 100%; border-radius: 8px; margin-top: 12px; border: 1px solid #ddd; }
        .preview-note { font-size: 10px; color: #888; margin-top: 5px; text-align: center; }
        @media (max-width: 768px) {
            body { padding: 12px; }
            .card { padding: 15px; }
            .modal-form-grid { grid-template-columns: 1fr; }
            .modal-full-width { grid-column: span 1; }
            th, td { padding: 8px; font-size: 11px; }
            .btn-action { padding: 3px 6px; font-size: 10px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 12px; }
            .stat-card { padding: 12px; }
            .stat-icon { width: 40px; height: 40px; }
            .stat-icon i { font-size: 18px; }
            .stat-info .value { font-size: 20px; }
        }
    </style>
</head>
<body>
    <div class="container">
        
        <!-- STATISTIK CARD -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #667eea, #764ba2);"><i class="fas fa-draw-polygon"></i></div>
                <div class="stat-info"><h3>TOTAL GEOFENCE</h3><div class="value"><?= $total_geofences ?></div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50, #45a049);"><i class="fas fa-check-circle"></i></div>
                <div class="stat-info"><h3>AKTIF</h3><div class="value"><?= $active_geofences ?></div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f44336, #d32f2f);"><i class="fas fa-ban"></i></div>
                <div class="stat-info"><h3>NONAKTIF</h3><div class="value"><?= $inactive_geofences ?></div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #2196F3, #1976D2);"><i class="fas fa-circle"></i></div>
                <div class="stat-info"><h3>TIPE CIRCLE</h3><div class="value"><?= $circle_count ?></div></div>
            </div>
        </div>
        
        <!-- DAFTAR GEOFENCE -->
        <div class="card">
            <div class="table-toolbar">
                <h2><i class="fas fa-draw-polygon"></i> Daftar Geofence</h2>
                <button class="btn-add" id="btnAddGeofence"><i class="fas fa-plus"></i> Tambah Geofence</button>
            </div>
            
            <?php if (count($geofences) > 0): ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr><th>ID</th><th>Nama</th><th>Deskripsi</th><th>Koordinat</th><th>Radius</th><th>Tipe</th><th>Status</th><th>Dibuat</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($geofences as $geo): ?>
                        <tr>
                            <td><?= $geo['id'] ?></td>
                            <td><strong><?= htmlspecialchars($geo['name']) ?></strong></td>
                            <td><?= htmlspecialchars($geo['description'] ?? '-') ?></td>
                            <td><?= $geo['center_latitude'] ?>, <?= $geo['center_longitude'] ?></td>
                            <td><?= number_format($geo['radius']) ?> m</td>
                            <td><span class="badge-circle"><?= ucfirst($geo['type']) ?></span></td>
                            <td><?php if ($geo['is_active']): ?><span class="status-active">Aktif</span><?php else: ?><span class="status-inactive">Nonaktif</span><?php endif; ?></td>
                            <td><?= date('d/m/Y', strtotime($geo['created_at'])) ?></td>
                            <td>
                                <button class="btn-action btn-edit" onclick="editGeofence(<?= $geo['id'] ?>)"><i class="fas fa-edit"></i></button>
                                <button class="btn-action btn-toggle" onclick="toggleGeofence(<?= $geo['id'] ?>, '<?= htmlspecialchars($geo['name']) ?>', <?= $geo['is_active'] ?>)"><i class="fas fa-<?= $geo['is_active'] ? 'pause' : 'play' ?>"></i></button>
                                <button class="btn-action btn-delete" onclick="deleteGeofence(<?= $geo['id'] ?>, '<?= htmlspecialchars($geo['name']) ?>')"><i class="fas fa-trash"></i></button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div style="text-align: center; padding: 40px;"><i class="fas fa-draw-polygon" style="font-size: 48px; color: #ccc;"></i><p style="margin-top: 10px;">Belum ada geofence. Silakan tambah geofence.</p></div>
            <?php endif; ?>
        </div>
        
        <!-- INFORMASI GEOFENCE -->
        <div class="card">
            <h2><i class="fas fa-info-circle"></i> Tentang Geofence</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 15px;">
                <div style="background: #f8f9fa; padding: 15px; border-radius: 10px; border-left: 4px solid #4CAF50;">
                    <strong><i class="fas fa-circle"></i> Zona Lingkaran (Circle)</strong>
                    <p style="font-size: 12px; margin-top: 5px; color: #666;">Area berbentuk lingkaran dengan radius tertentu. Cocok untuk area seperti Rumah, Kantor, Sekolah.</p>
                </div>
                <div style="background: #f8f9fa; padding: 15px; border-radius: 10px; border-left: 4px solid #FF9800;">
                    <strong><i class="fas fa-bell"></i> Notifikasi</strong>
                    <p style="font-size: 12px; margin-top: 5px; color: #666;">Saat karyawan masuk/keluar geofence, akan tercatat di tabel geofence_events (dapat dikembangkan untuk notifikasi WA/Telegram).</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- MODAL POPUP -->
    <div id="geofenceModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Tambah Geofence</h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="modalAction" value="add">
                <input type="hidden" id="editId" value="0">
                
                <div class="modal-form-grid">
                    <div class="modal-form-group modal-full-width">
                        <label>Nama Geofence *</label>
                        <input type="text" id="geofenceName" placeholder="Contoh: Kantor Pusat, Rumah, Gudang">
                    </div>
                    <div class="modal-form-group modal-full-width">
                        <label>Deskripsi</label>
                        <input type="text" id="geofenceDesc" placeholder="Deskripsi zona...">
                    </div>
                    <div class="modal-form-group">
                        <label>Latitude *</label>
                        <input type="text" id="latitude" placeholder="-7.6878878">
                    </div>
                    <div class="modal-form-group">
                        <label>Longitude *</label>
                        <input type="text" id="longitude" placeholder="109.0504579">
                    </div>
                    <div class="modal-form-group">
                        <label>Radius (meter)</label>
                        <input type="number" id="radius" value="100" min="10" max="5000">
                    </div>
                    <div class="modal-form-group">
                        <label>Tipe Geofence</label>
                        <select id="geofenceType">
                            <option value="circle">Lingkaran (Circle)</option>
                            <option value="polygon" disabled>Poligon (Polygon) - Coming Soon</option>
                            <option value="rectangle" disabled>Persegi Panjang - Coming Soon</option>
                        </select>
                    </div>
                    <div class="modal-form-group modal-checkbox">
                        <input type="checkbox" id="isActive" checked>
                        <label>Aktifkan Geofence</label>
                    </div>
                </div>
                
                <div id="mapPreview" class="map-preview"></div>
                <div class="preview-note"><i class="fas fa-map-marker-alt"></i> Preview lokasi geofence</div>
            </div>
            <div class="modal-footer">
                <button class="btn-modal-cancel" onclick="closeModal()">Batal</button>
                <button class="btn-modal-save" onclick="saveGeofence()">Simpan</button>
            </div>
        </div>
    </div>
    
    <script>
        var previewMap = null;
        var previewMarker = null;
        var previewCircle = null;
        
        function initPreviewMap(lat, lng, radius) {
            if (previewMap === null) {
                previewMap = L.map('mapPreview').setView([lat, lng], 15);
                L.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png', {
                    attribution: '&copy; OSM',
                    subdomains: 'abcd',
                    maxZoom: 19
                }).addTo(previewMap);
            } else {
                previewMap.setView([lat, lng], 15);
            }
            if (previewMarker) previewMap.removeLayer(previewMarker);
            if (previewCircle) previewMap.removeLayer(previewCircle);
            previewMarker = L.marker([lat, lng]).addTo(previewMap);
            previewCircle = L.circle([lat, lng], { color: '#667eea', fillColor: '#667eea', fillOpacity: 0.2, radius: radius }).addTo(previewMap);
        }
        
        function updatePreview() {
            var lat = parseFloat(document.getElementById('latitude').value);
            var lng = parseFloat(document.getElementById('longitude').value);
            var radius = parseInt(document.getElementById('radius').value);
            if (!isNaN(lat) && !isNaN(lng) && lat !== 0 && lng !== 0) { initPreviewMap(lat, lng, radius); }
        }
        
        document.getElementById('latitude').addEventListener('input', updatePreview);
        document.getElementById('longitude').addEventListener('input', updatePreview);
        document.getElementById('radius').addEventListener('input', updatePreview);
        
        var modal = document.getElementById('geofenceModal');
        
        function openModal(action, data = null) {
            document.getElementById('modalAction').value = action;
            if (action === 'add') {
                document.getElementById('modalTitle').innerText = 'Tambah Geofence';
                document.getElementById('geofenceName').value = '';
                document.getElementById('geofenceDesc').value = '';
                document.getElementById('latitude').value = '-7.6878878';
                document.getElementById('longitude').value = '109.0504579';
                document.getElementById('radius').value = '100';
                document.getElementById('geofenceType').value = 'circle';
                document.getElementById('isActive').checked = true;
                document.getElementById('editId').value = '0';
                updatePreview();
                modal.classList.add('active');
            } else if (action === 'edit' && data) {
                document.getElementById('modalTitle').innerText = 'Edit Geofence';
                document.getElementById('geofenceName').value = data.name;
                document.getElementById('geofenceDesc').value = data.description || '';
                document.getElementById('latitude').value = data.center_latitude;
                document.getElementById('longitude').value = data.center_longitude;
                document.getElementById('radius').value = data.radius;
                document.getElementById('geofenceType').value = data.type;
                document.getElementById('isActive').checked = data.is_active == 1;
                document.getElementById('editId').value = data.id;
                updatePreview();
                modal.classList.add('active');
            }
        }
        
        function closeModal() { modal.classList.remove('active'); }
        
        // SAVE (TAMBAH / EDIT)
        function saveGeofence() {
            var action = document.getElementById('modalAction').value;
            var name = document.getElementById('geofenceName').value.trim();
            var description = document.getElementById('geofenceDesc').value.trim();
            var latitude = document.getElementById('latitude').value.trim();
            var longitude = document.getElementById('longitude').value.trim();
            var radius = document.getElementById('radius').value;
            var type = document.getElementById('geofenceType').value;
            var isActive = document.getElementById('isActive').checked ? 1 : 0;
            
            if (!name) { 
                Swal.fire({ icon: 'error', title: 'Error', text: 'Nama geofence harus diisi!', background: '#1a1a2e', color: '#fff' }); 
                return; 
            }
            if (!latitude || !longitude) { 
                Swal.fire({ icon: 'error', title: 'Error', text: 'Latitude dan Longitude harus diisi!', background: '#1a1a2e', color: '#fff' }); 
                return; 
            }
            
            var formData = new FormData();
            formData.append('action', action);
            formData.append('name', name);
            formData.append('description', description);
            formData.append('center_latitude', latitude);
            formData.append('center_longitude', longitude);
            formData.append('radius', radius);
            formData.append('type', type);
            formData.append('is_active', isActive);
            if (action === 'edit') { formData.append('id', document.getElementById('editId').value); }
            
            fetch(window.location.href, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message, toast: true, position: 'top-end', showConfirmButton: false, timer: 2000, background: '#1a1a2e', color: '#fff' });
                    closeModal();
                    setTimeout(() => window.location.reload(), 1500);
                } else {
                    Swal.fire({ icon: 'error', title: 'Gagal', text: data.message, background: '#1a1a2e', color: '#fff' });
                }
            })
            .catch(err => { 
                Swal.fire({ icon: 'error', title: 'Error', text: 'Terjadi kesalahan!', background: '#1a1a2e', color: '#fff' }); 
            });
        }
        
        // EDIT - Ambil data via AJAX
        function editGeofence(id) {
            var formData = new FormData();
            formData.append('action', 'get');
            formData.append('id', id);
            
            fetch(window.location.href, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    openModal('edit', data.data);
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: data.message, background: '#1a1a2e', color: '#fff' });
                }
            })
            .catch(err => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'Gagal mengambil data!', background: '#1a1a2e', color: '#fff' });
            });
        }
        
        // TOGGLE STATUS
        function toggleGeofence(id, name, isActive) {
            var text = isActive ? 'nonaktifkan' : 'aktifkan';
            Swal.fire({
                title: text + ' Geofence?',
                text: "Geofence '" + name + "' akan di" + text + "!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#FF9800',
                cancelButtonColor: '#718096',
                confirmButtonText: 'Ya, ' + text + '!',
                cancelButtonText: 'Batal',
                background: '#1a1a2e',
                color: '#fff'
            }).then((result) => {
                if (result.isConfirmed) {
                    var formData = new FormData();
                    formData.append('action', 'toggle');
                    formData.append('id', id);
                    
                    fetch(window.location.href, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message, toast: true, position: 'top-end', showConfirmButton: false, timer: 2000, background: '#1a1a2e', color: '#fff' });
                            setTimeout(() => window.location.reload(), 1500);
                        } else {
                            Swal.fire({ icon: 'error', title: 'Gagal', text: data.message, background: '#1a1a2e', color: '#fff' });
                        }
                    })
                    .catch(err => {
                        Swal.fire({ icon: 'error', title: 'Error', text: 'Terjadi kesalahan!', background: '#1a1a2e', color: '#fff' });
                    });
                }
            });
        }
        
        // DELETE
        function deleteGeofence(id, name) {
            Swal.fire({
                title: 'Hapus Geofence?',
                text: "Geofence '" + name + "' akan dihapus permanen!",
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
                    var formData = new FormData();
                    formData.append('action', 'delete');
                    formData.append('id', id);
                    
                    fetch(window.location.href, {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message, toast: true, position: 'top-end', showConfirmButton: false, timer: 2000, background: '#1a1a2e', color: '#fff' });
                            setTimeout(() => window.location.reload(), 1500);
                        } else {
                            Swal.fire({ icon: 'error', title: 'Gagal', text: data.message, background: '#1a1a2e', color: '#fff' });
                        }
                    })
                    .catch(err => {
                        Swal.fire({ icon: 'error', title: 'Error', text: 'Terjadi kesalahan!', background: '#1a1a2e', color: '#fff' });
                    });
                }
            });
        }
        
        document.getElementById('btnAddGeofence').addEventListener('click', function() { openModal('add'); });
        window.onclick = function(event) { if (event.target === modal) { closeModal(); } }
    </script>
</body>
</html>