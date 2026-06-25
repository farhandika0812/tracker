<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$auth->requireRole('admin');

// Ambil setting server_url dari database
$server_url = 'http://192.168.204.195';
$stmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'server_url'");
$row = $stmt->fetch();
if ($row) {
    $server_url = $row['setting_value'];
}

// ========== PENCARIAN ==========
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// ========== SORTING ==========
$allowed_sort_columns = ['device_id', 'device_name', 'employee_name', 'department', 'phone_number', 'is_active', 'created_at', 'last_used'];
$sort_by = isset($_GET['sort_by']) && in_array($_GET['sort_by'], $allowed_sort_columns) ? $_GET['sort_by'] : 'created_at';
$sort_order = isset($_GET['sort_order']) && strtoupper($_GET['sort_order']) == 'ASC' ? 'ASC' : 'DESC';
$opposite_order = ($sort_order == 'ASC') ? 'DESC' : 'ASC';

function sortUrl($column, $current_sort, $current_order, $opposite_order) {
    $params = $_GET;
    $params['sort_by'] = $column;
    if ($current_sort == $column) {
        $params['sort_order'] = $opposite_order;
    } else {
        $params['sort_order'] = 'ASC';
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

// ========== PAGINATION ==========
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 20;
$offset = ($page - 1) * $per_page;

$allowed_per_page = [10, 20, 50, 100, 200];
if (!in_array($per_page, $allowed_per_page)) {
    $per_page = 20;
}

// Query dengan pencarian dan sorting
$where_clause = "";
$params = [];

if (!empty($search)) {
    $where_clause = " WHERE device_id LIKE :search OR employee_name LIKE :search OR department LIKE :search";
    $params[':search'] = "%$search%";
}

// Hitung total dengan pencarian
$count_sql = "SELECT COUNT(*) as total FROM device_api_keys" . $where_clause;
$stmt = $db->prepare($count_sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$total_devices = $stmt->fetch()['total'];
$total_pages = ceil($total_devices / $per_page);

// Query data dengan pencarian, sorting, pagination
$sql = "SELECT * FROM device_api_keys" . $where_clause . " ORDER BY $sort_by $sort_order LIMIT $offset, $per_page";
$stmt = $db->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$devices = $stmt->fetchAll();
// ========== END PAGINATION ==========

function generateApiKey($device_id) {
    return hash('sha256', $device_id . uniqid() . bin2hex(random_bytes(16)));
}

// Handle delete
if (isset($_GET['delete']) && !empty($_GET['delete'])) {
    $device_id = $_GET['delete'];
    $stmt = $db->prepare("DELETE FROM device_api_keys WHERE device_id = :device_id");
    if ($stmt->execute([':device_id' => $device_id])) {
        $message = "Device $device_id berhasil dihapus!";
    } else {
        $error = "Gagal menghapus device!";
    }
}

// Handle save server URL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_server_url'])) {
    $new_server_url = trim($_POST['server_url'] ?? '');
    if (!empty($new_server_url)) {
        if (!preg_match('/^https?:\/\//', $new_server_url)) {
            $new_server_url = 'http://' . $new_server_url;
        }
        
        $check = $db->prepare("SELECT * FROM system_settings WHERE setting_key = 'server_url'");
        $check->execute();
        
        if ($check->fetch()) {
            $stmt = $db->prepare("UPDATE system_settings SET setting_value = :value WHERE setting_key = 'server_url'");
            $stmt->execute([':value' => $new_server_url]);
        } else {
            $stmt = $db->prepare("INSERT INTO system_settings (setting_key, setting_value, setting_type) VALUES ('server_url', :value, 'text')");
            $stmt->execute([':value' => $new_server_url]);
        }
        
        $server_url = $new_server_url;
        $message = "Server URL berhasil diupdate!";
    }
}

// Handle AJAX untuk tambah/edit device
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json');
    
    $action = $_POST['ajax_action'];
    $device_id = trim($_POST['device_id'] ?? '');
    $device_name = trim($_POST['device_name'] ?? '');
    $employee_name = trim($_POST['employee_name'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $phone_number = trim($_POST['phone_number'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    $response = ['success' => false, 'message' => ''];
    
    if ($action == 'add') {
        if (empty($device_id)) {
            $response['message'] = "Device ID harus diisi!";
        } else {
            $check = $db->prepare("SELECT * FROM device_api_keys WHERE device_id = :device_id");
            $check->execute([':device_id' => $device_id]);
            
            if ($check->fetch()) {
                $response['message'] = "Device ID sudah ada!";
            } else {
                $api_key = generateApiKey($device_id);
                $stmt = $db->prepare("INSERT INTO device_api_keys 
                                       (device_id, device_name, employee_name, department, phone_number, api_key, is_active) 
                                       VALUES 
                                       (:device_id, :device_name, :employee_name, :department, :phone_number, :api_key, :is_active)");
                if ($stmt->execute([
                    ':device_id' => $device_id,
                    ':device_name' => $device_name,
                    ':employee_name' => $employee_name,
                    ':department' => $department,
                    ':phone_number' => $phone_number,
                    ':api_key' => $api_key,
                    ':is_active' => $is_active
                ])) {
                    $response['success'] = true;
                    $response['message'] = "Device berhasil ditambahkan!";
                } else {
                    $response['message'] = "Gagal menambahkan device!";
                }
            }
        }
    } elseif ($action == 'edit') {
        $old_device_id = $_POST['old_device_id'];
        if (empty($device_id)) {
            $response['message'] = "Device ID harus diisi!";
        } else {
            $stmt = $db->prepare("UPDATE device_api_keys 
                                   SET device_id = :device_id,
                                       device_name = :device_name, 
                                       employee_name = :employee_name, 
                                       department = :department, 
                                       phone_number = :phone_number, 
                                       is_active = :is_active 
                                   WHERE device_id = :old_device_id");
            if ($stmt->execute([
                ':device_id' => $device_id,
                ':device_name' => $device_name,
                ':employee_name' => $employee_name,
                ':department' => $department,
                ':phone_number' => $phone_number,
                ':is_active' => $is_active,
                ':old_device_id' => $old_device_id
            ])) {
                $response['success'] = true;
                $response['message'] = "Device berhasil diupdate!";
            } else {
                $response['message'] = "Gagal mengupdate device!";
            }
        }
    } elseif ($action == 'get') {
        $device_id = $_POST['device_id'];
        $stmt = $db->prepare("SELECT * FROM device_api_keys WHERE device_id = :device_id");
        $stmt->execute([':device_id' => $device_id]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($device) {
            $response['success'] = true;
            $response['data'] = $device;
        } else {
            $response['message'] = "Device tidak ditemukan!";
        }
    }
    
    echo json_encode($response);
    exit;
}

// Regenerate API Key via GET (fallback)
if (isset($_GET['regenerate']) && !empty($_GET['regenerate'])) {
    $device_id = $_GET['regenerate'];
    $new_api_key = generateApiKey($device_id);
    $stmt = $db->prepare("UPDATE device_api_keys SET api_key = :api_key WHERE device_id = :device_id");
    if ($stmt->execute([':api_key' => $new_api_key, ':device_id' => $device_id])) {
        $message = "API Key untuk $device_id berhasil digenerate!";
    } else {
        $error = "Gagal mengganti API Key!";
    }
}

// Statistik (tanpa filter pencarian)
$total_active = $db->query("SELECT COUNT(*) as count FROM device_api_keys WHERE is_active = 1")->fetch()['count'];
$total_inactive = $db->query("SELECT COUNT(*) as count FROM device_api_keys WHERE is_active = 0")->fetch()['count'];
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Device Management - GPS Tracking System</title>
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
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .card {
            background: white;
            border-radius: 16px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .card h2 {
            font-size: 18px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f0f2f5;
        }
        
        .card h2 i {
            color: #667eea;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .stat-icon {
            width: 55px;
            height: 55px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .stat-icon i {
            font-size: 24px;
            color: white;
        }
        
        .stat-info h3 {
            font-size: 12px;
            color: #888;
            margin-bottom: 5px;
        }
        
        .stat-info .value {
            font-size: 28px;
            font-weight: bold;
            color: #1a1a2e;
        }
        
        .server-setting {
            background: #e3f2fd;
            padding: 15px;
            border-radius: 12px;
            margin-bottom: 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .server-setting input {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            width: 350px;
            font-family: monospace;
            flex: 1;
        }
        
        .server-setting button {
            background: #1565c0;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 6px;
            cursor: pointer;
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
        
        .btn-add {
            background: linear-gradient(135deg, #4CAF50, #45a049);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }
        
        .btn-add:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(76,175,80,0.4);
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
        
        .sort-info {
            font-size: 11px;
            color: #888;
            margin-bottom: 15px;
            padding: 8px 12px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .table-wrapper {
            overflow-x: auto;
            border-radius: 12px;
            border: 1px solid #eee;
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
        
        /* ========== STYLE HEADER SAMA DENGAN DASHBOARD ========== */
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
            vertical-align: middle;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        /* ========== END STYLE HEADER ========== */
        
        .status-active {
            display: inline-block;
            padding: 3px 10px;
            background: #4CAF50;
            color: white;
            border-radius: 20px;
            font-size: 11px;
        }
        
        .status-inactive {
            display: inline-block;
            padding: 3px 10px;
            background: #f44336;
            color: white;
            border-radius: 20px;
            font-size: 11px;
        }
        
        .btn-action {
            padding: 5px 10px;
            border-radius: 6px;
            font-size: 12px;
            text-decoration: none;
            margin: 0 2px;
            display: inline-block;
            cursor: pointer;
            border: none;
        }
        
        .btn-edit {
            background: #2196F3;
            color: white;
        }
        
        .btn-key {
            background: #FF9800;
            color: white;
        }
        
        .btn-delete {
            background: #f44336;
            color: white;
        }
        
        .btn-copy-url {
            background: #4CAF50;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 11px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-right: 5px;
        }
        
        .btn-copy-url:hover {
            background: #45a049;
        }
        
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
        
        /* MODAL STYLES */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: white;
            border-radius: 20px;
            width: 700px;
            max-width: 90%;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
            animation: modalFadeIn 0.2s ease;
        }
        
        @keyframes modalFadeIn {
            from {
                opacity: 0;
                transform: scale(0.95);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }
        
        .modal-header {
            padding: 20px 25px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 20px 20px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 {
            font-size: 18px;
            margin: 0;
        }
        
        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            opacity: 0.7;
            transition: opacity 0.2s;
        }
        
        .modal-close:hover {
            opacity: 1;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .modal-form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        
        .modal-form-group {
            margin-bottom: 0;
        }
        
        .modal-form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
            font-size: 13px;
        }
        
        .modal-form-group input {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.2s;
        }
        
        .modal-form-group input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .modal-full-width {
            grid-column: span 2;
        }
        
        .modal-checkbox {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 5px;
        }
        
        .modal-checkbox input {
            width: auto;
        }
        
        .modal-checkbox label {
            margin-bottom: 0;
            cursor: pointer;
        }
        
        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid #eee;
            display: flex;
            justify-content: flex-end;
            gap: 15px;
        }
        
        .btn-modal-save {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.2s;
        }
        
        .btn-modal-save:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .btn-modal-cancel {
            background: #718096;
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.2s;
        }
        
        .btn-modal-cancel:hover {
            background: #5a6778;
        }
        
        .phone-number {
            font-family: monospace;
            font-size: 12px;
        }
        
        .device-id-cell {
            font-weight: 600;
            color: #1a1a2e;
        }
        
        @media (max-width: 768px) {
            body { padding: 12px; }
            .card { padding: 15px; }
            th, td { padding: 8px; font-size: 11px; }
            .btn-action { padding: 3px 6px; font-size: 10px; }
            .server-setting input { width: 100%; }
            .btn-copy-url { padding: 3px 6px; font-size: 9px; }
            .pagination-container { flex-direction: column; align-items: center; }
            .search-section { flex-direction: column; align-items: stretch; }
            .search-form { flex-direction: column; align-items: stretch; }
            .search-input { width: 100%; }
            .btn-search, .btn-clear, .btn-add { justify-content: center; }
            .table-header { flex-direction: column; align-items: stretch; }
            .per-page-select { justify-content: flex-end; }
            .modal-form-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            .modal-full-width {
                grid-column: span 1;
            }
            .modal-content {
                width: 95%;
            }
            .modal-body {
                padding: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        
        <!-- STATISTIK CARD -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                    <i class="fas fa-microchip"></i>
                </div>
                <div class="stat-info">
                    <h3>TOTAL DEVICE</h3>
                    <div class="value"><?= $total_devices ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50, #45a049);">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div class="stat-info">
                    <h3>AKTIF</h3>
                    <div class="value"><?= $total_active ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f44336, #d32f2f);">
                    <i class="fas fa-ban"></i>
                </div>
                <div class="stat-info">
                    <h3>NONAKTIF</h3>
                    <div class="value"><?= $total_inactive ?></div>
                </div>
            </div>
        </div>
        
        <!-- DAFTAR DEVICE -->
        <div class="card">
            <h2><i class="fas fa-list"></i> Daftar Device</h2>
            
            <!-- SEARCH SECTION -->
            <div class="search-section">
                <form method="GET" class="search-form" id="searchForm">
                    <input type="text" name="search" class="search-input" placeholder="🔍 Cari Device ID, Nama Karyawan, atau Departemen..." value="<?= htmlspecialchars($search) ?>">
                    <button type="submit" class="btn-search"><i class="fas fa-search"></i> Cari</button>
                    <?php if (!empty($search)): ?>
                    <a href="?" class="btn-clear"><i class="fas fa-times"></i> Hapus</a>
                    <?php endif; ?>
                </form>
                <button class="btn-add" id="btnAddDevice">
                    <i class="fas fa-plus"></i> Tambah Device
                </button>
            </div>
            
            <?php if (!empty($search)): ?>
            <div class="search-info">
                <i class="fas fa-search"></i> Menampilkan hasil pencarian: "<strong><?= htmlspecialchars($search) ?></strong>" (ditemukan <?= $total_devices ?> device)
            </div>
            <?php endif; ?>
            
            <!-- Informasi Sorting -->
           
            
            <div class="table-header">
                <div class="entries-info">
                    Menampilkan <strong><?= $offset + 1 ?></strong> - <strong><?= min($offset + $per_page, $total_devices) ?></strong> dari <strong><?= number_format($total_devices) ?></strong> device
                </div>
                <div class="per-page-select">
                    <label>Tampilkan</label>
                    <select id="perPageSelect">
                        <option value="10" <?= $per_page == 10 ? 'selected' : '' ?>>10</option>
                        <option value="20" <?= $per_page == 20 ? 'selected' : '' ?>>20</option>
                        <option value="50" <?= $per_page == 50 ? 'selected' : '' ?>>50</option>
                        <option value="100" <?= $per_page == 100 ? 'selected' : '' ?>>100</option>
                        <option value="200" <?= $per_page == 200 ? 'selected' : '' ?>>200</option>
                    </select>
                    <label>device</label>
                </div>
            </div>
            
            <?php if (count($devices) > 0): ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th onclick="window.location.href='<?= sortUrl('device_id', $sort_by, $sort_order, $opposite_order) ?>'">
                                Device ID <?= sortIcon('device_id', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('device_name', $sort_by, $sort_order, $opposite_order) ?>'">
                                Device Name <?= sortIcon('device_name', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('employee_name', $sort_by, $sort_order, $opposite_order) ?>'">
                                Nama Karyawan <?= sortIcon('employee_name', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('department', $sort_by, $sort_order, $opposite_order) ?>'">
                                Departemen <?= sortIcon('department', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('phone_number', $sort_by, $sort_order, $opposite_order) ?>'">
                                No. Telepon <?= sortIcon('phone_number', $sort_by, $sort_order) ?>
                            </th>
                            <th onclick="window.location.href='<?= sortUrl('is_active', $sort_by, $sort_order, $opposite_order) ?>'">
                                Status <?= sortIcon('is_active', $sort_by, $sort_order) ?>
                            </th>
                            <th style="min-width: 220px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($devices as $device): ?>
                        <?php 
                        $full_url = $server_url . "/api/v1/location.php?device_id=" . urlencode($device['device_id']) . "&api_key=" . urlencode($device['api_key']);
                        ?>
                        <tr>
                            <td class="device-id-cell"><?= htmlspecialchars($device['device_id']) ?></td>
                            <td><?= htmlspecialchars($device['device_name'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($device['employee_name'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($device['department'] ?? '-') ?></td>
                            <td class="phone-number"><?= htmlspecialchars($device['phone_number'] ?? '-') ?></td>
                            <td>
                                <?php if ($device['is_active']): ?>
                                <span class="status-active">Aktif</span>
                                <?php else: ?>
                                <span class="status-inactive">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn-copy-url" onclick="copyToClipboard('<?= addslashes($full_url) ?>', '<?= htmlspecialchars($device['employee_name'] ?? $device['device_id']) ?>')">
                                    <i class="fas fa-copy"></i> Copy URL
                                </button>
                                <button class="btn-action btn-edit" onclick="editDevice('<?= htmlspecialchars($device['device_id']) ?>')" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <button class="btn-action btn-key" onclick="regenerateApiKey('<?= htmlspecialchars($device['device_id']) ?>')" title="Regenerate API Key">
                                    <i class="fas fa-key"></i>
                                </button>
                                <button class="btn-action btn-delete" onclick="deleteDevice('<?= htmlspecialchars($device['device_id']) ?>')" title="Hapus">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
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
            
            <?php else: ?>
            <div class="text-center" style="padding: 40px;">
                <i class="fas fa-microchip" style="font-size: 48px; color: #ccc;"></i>
                <p style="margin-top: 10px;">Belum ada device. Silakan tambah device.</p>
            </div>
            <?php endif; ?>
        </div>

        <!-- KONFIGURASI SERVER -->
        <div class="card">
            <h2><i class="fas fa-globe"></i> Konfigurasi Server</h2>
            <form method="POST">
                <div class="server-setting">
                    <label><i class="fas fa-link"></i> Server URL:</label>
                    <input type="text" name="server_url" value="<?= htmlspecialchars($server_url) ?>" placeholder="http://ip-atau-domain-anda">
                    <button type="submit" name="save_server_url" value="1"><i class="fas fa-save"></i> Simpan</button>
                </div>
                <p style="font-size: 12px; color: #666; margin-top: 15px;">
                    <i class="fas fa-info-circle"></i> Gunakan IP publik atau domain. Contoh: http://123.456.789.100 atau https://tracker.perusahaan.com
                </p>
            </form>
        </div>
        
        <!-- PANDUAN -->
        <div class="card">
            <h2 style="font-size: 16px;"><i class="fas fa-info-circle"></i> Panduan Setting HP Colota</h2>
            <div style="background: #f8f9fa; padding: 12px 15px; border-radius: 8px;">
                <p style="margin-bottom: 6px; font-size: 11px; font-weight: 600;">📱 Cara Setting:</p>
                <ol style="margin-left: 18px; margin-bottom: 8px; font-size: 10px; color: #666; line-height: 1.5;">
                    <li>Buka aplikasi <strong>Colota</strong> di HP karyawan</li>
                    <li>Masuk ke menu <strong>Setting</strong> atau <strong>Konfigurasi</strong></li>
                    <li>Cari opsi <strong>Server Endpoint</strong> atau <strong>URL Server</strong></li>
                    <li>Klik tombol <strong>"Copy URL"</strong> di tabel di atas untuk device yang bersangkutan</li>
                    <li>Paste URL tersebut ke aplikasi Colota, lalu <strong>Simpan</strong></li>
                    <li>Pastikan <strong>Test Connection</strong> berhasil</li>
                    <li>Start tracking</li>
                </ol>
                <p style="font-size: 9px; color: #888; margin: 0;"><i class="fas fa-exclamation-triangle"></i> Pastikan HP karyawan terhubung ke internet dan bisa mengakses server.</p>
            </div>
        </div>
    </div>
    
    <!-- MODAL POPUP UNTUK TAMBAH/EDIT DEVICE -->
    <div id="deviceModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Tambah Device Baru</h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="modalAction" value="add">
                <input type="hidden" id="oldDeviceId" value="">
                
                <div class="modal-form-grid">
                    <div class="modal-form-group">
                        <label>Device ID *</label>
                        <input type="text" id="deviceId" placeholder="Contoh: KARYAWAN_001">
                    </div>
                    <div class="modal-form-group">
                        <label>Device Name</label>
                        <input type="text" id="deviceName" placeholder="Contoh: HP Colota - 001">
                    </div>
                    <div class="modal-form-group">
                        <label>Nama Karyawan</label>
                        <input type="text" id="employeeName" placeholder="Contoh: Budi Santoso">
                    </div>
                    <div class="modal-form-group">
                        <label>Departemen</label>
                        <input type="text" id="department" placeholder="Contoh: Marketing, IT, HR">
                    </div>
                    <div class="modal-form-group">
                        <label>No. Telepon</label>
                        <input type="text" id="phoneNumber" placeholder="Contoh: 08123456789">
                    </div>
                    <div class="modal-form-group modal-checkbox">
                        <input type="checkbox" id="isActive" checked>
                        <label>Aktifkan Device</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn-modal-cancel" onclick="closeModal()">Batal</button>
                <button class="btn-modal-save" onclick="saveDevice()">Simpan</button>
            </div>
        </div>
    </div>
    
    <script>
        // Pagination (mempertahankan sorting dan pencarian)
        function goToPage(page) {
            if (page < 1 || page > <?= $total_pages ?>) return;
            var url = new URL(window.location.href);
            url.searchParams.set('page', page);
            url.searchParams.set('per_page', document.getElementById('perPageSelect').value);
            url.searchParams.set('sort_by', '<?= $sort_by ?>');
            url.searchParams.set('sort_order', '<?= $sort_order ?>');
            <?php if (!empty($search)): ?>
            url.searchParams.set('search', '<?= addslashes($search) ?>');
            <?php endif; ?>
            window.location.href = url.toString();
        }
        
        document.getElementById('perPageSelect').addEventListener('change', function() {
            var url = new URL(window.location.href);
            url.searchParams.set('page', 1);
            url.searchParams.set('per_page', this.value);
            url.searchParams.set('sort_by', '<?= $sort_by ?>');
            url.searchParams.set('sort_order', '<?= $sort_order ?>');
            <?php if (!empty($search)): ?>
            url.searchParams.set('search', '<?= addslashes($search) ?>');
            <?php endif; ?>
            window.location.href = url.toString();
        });
        
        // Copy URL
        function copyToClipboard(text, deviceName) {
            if (!text) {
                Swal.fire({ icon: 'error', title: 'Gagal', text: 'URL tidak valid!', toast: true, position: 'top-end', showConfirmButton: false, timer: 2000, background: '#1a1a2e', color: '#fff' });
                return;
            }
            
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function() {
                    Swal.fire({ icon: 'success', title: 'URL Disalin!', text: 'URL untuk ' + deviceName + ' telah disalin.', toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, background: '#1a1a2e', color: '#fff' });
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
                    Swal.fire({ icon: 'success', title: 'URL Disalin!', text: 'URL untuk ' + deviceName + ' telah disalin.', toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, background: '#1a1a2e', color: '#fff' });
                } else {
                    Swal.fire({ icon: 'error', title: 'Gagal Menyalin', text: 'Silakan copy manual', background: '#1a1a2e', color: '#fff' });
                }
            } catch (err) {
                document.body.removeChild(textarea);
                Swal.fire({ icon: 'error', title: 'Gagal Menyalin', text: 'Silakan copy manual', background: '#1a1a2e', color: '#fff' });
            }
        }
        
        // MODAL FUNCTIONS
        var modal = document.getElementById('deviceModal');
        
        function openModal(action, deviceData = null) {
            document.getElementById('modalAction').value = action;
            
            if (action === 'add') {
                document.getElementById('modalTitle').innerText = 'Tambah Device Baru';
                document.getElementById('deviceId').value = '';
                document.getElementById('deviceName').value = '';
                document.getElementById('employeeName').value = '';
                document.getElementById('department').value = '';
                document.getElementById('phoneNumber').value = '';
                document.getElementById('isActive').checked = true;
                document.getElementById('oldDeviceId').value = '';
                document.getElementById('deviceId').readOnly = false;
            } else {
                document.getElementById('modalTitle').innerText = 'Edit Device';
                document.getElementById('deviceId').value = deviceData.device_id;
                document.getElementById('deviceName').value = deviceData.device_name || '';
                document.getElementById('employeeName').value = deviceData.employee_name || '';
                document.getElementById('department').value = deviceData.department || '';
                document.getElementById('phoneNumber').value = deviceData.phone_number || '';
                document.getElementById('isActive').checked = deviceData.is_active == 1;
                document.getElementById('oldDeviceId').value = deviceData.device_id;
                document.getElementById('deviceId').readOnly = true;
            }
            
            modal.classList.add('active');
        }
        
        function closeModal() {
            modal.classList.remove('active');
        }
        
        function saveDevice() {
            var action = document.getElementById('modalAction').value;
            var deviceId = document.getElementById('deviceId').value.trim();
            var deviceName = document.getElementById('deviceName').value.trim();
            var employeeName = document.getElementById('employeeName').value.trim();
            var department = document.getElementById('department').value.trim();
            var phoneNumber = document.getElementById('phoneNumber').value.trim();
            var isActive = document.getElementById('isActive').checked ? 1 : 0;
            
            if (!deviceId) {
                Swal.fire({ icon: 'error', title: 'Error', text: 'Device ID harus diisi!', background: '#1a1a2e', color: '#fff' });
                return;
            }
            
            var formData = new FormData();
            formData.append('ajax_action', action);
            formData.append('device_id', deviceId);
            formData.append('device_name', deviceName);
            formData.append('employee_name', employeeName);
            formData.append('department', department);
            formData.append('phone_number', phoneNumber);
            formData.append('is_active', isActive);
            
            if (action === 'edit') {
                formData.append('old_device_id', document.getElementById('oldDeviceId').value);
            }
            
            fetch('devices.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message, toast: true, position: 'top-end', showConfirmButton: false, timer: 2000, background: '#1a1a2e', color: '#fff' });
                    closeModal();
                    setTimeout(function() { window.location.reload(); }, 1500);
                } else {
                    Swal.fire({ icon: 'error', title: 'Gagal', text: data.message, background: '#1a1a2e', color: '#fff' });
                }
            })
            .catch(err => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'Terjadi kesalahan!', background: '#1a1a2e', color: '#fff' });
            });
        }
        
        function editDevice(deviceId) {
            var formData = new FormData();
            formData.append('ajax_action', 'get');
            formData.append('device_id', deviceId);
            
            fetch('devices.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    openModal('edit', data.data);
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: data.message, background: '#1a1a2e', color: '#fff' });
                }
            });
        }
        
        function deleteDevice(deviceId) {
            Swal.fire({
                title: 'Hapus Device?',
                text: "Device '" + deviceId + "' akan dihapus permanen!",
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
                    window.location.href = '?delete=' + encodeURIComponent(deviceId);
                }
            });
        }
        
        function regenerateApiKey(deviceId) {
            Swal.fire({
                title: 'Regenerate API Key?',
                text: "API Key untuk '" + deviceId + "' akan diganti. Key lama tidak akan berlaku!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#FF9800',
                cancelButtonColor: '#718096',
                confirmButtonText: 'Ya, Regenerate!',
                cancelButtonText: 'Batal',
                background: '#1a1a2e',
                color: '#fff'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.location.href = '?regenerate=' + encodeURIComponent(deviceId);
                }
            });
        }
        
        document.getElementById('btnAddDevice').addEventListener('click', function() {
            openModal('add');
        });
        
        // Tutup modal klik di luar
        window.onclick = function(event) {
            if (event.target === modal) {
                closeModal();
            }
        }
        
        <?php if (isset($message) && $message): ?>
        Swal.fire({ icon: 'success', title: 'Berhasil', text: '<?= htmlspecialchars($message) ?>', toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, background: '#1a1a2e', color: '#fff' });
        <?php endif; ?>
        
        <?php if (isset($error) && $error): ?>
        Swal.fire({ icon: 'error', title: 'Gagal', text: '<?= htmlspecialchars($error) ?>', toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, background: '#1a1a2e', color: '#fff' });
        <?php endif; ?>
    </script>
</body>
</html>