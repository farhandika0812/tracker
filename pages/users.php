<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Hanya admin yang bisa akses halaman ini
$auth->requireRole('admin');

$message = '';
$error = '';

// Proses tambah user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add' || $_POST['action'] === 'edit') {
        $username = trim($_POST['username'] ?? '');
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? 'viewer';
        $password = $_POST['password'] ?? '';
        $device_ids = $_POST['device_ids'] ?? '';
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        // Validasi
        if (empty($username) || empty($full_name) || empty($email)) {
            $error = "Username, Nama Lengkap, dan Email harus diisi!";
        } else {
            try {
                if ($_POST['action'] === 'add') {
                    // Tambah user baru
                    if (empty($password)) {
                        $error = "Password harus diisi untuk user baru!";
                    } else {
                        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $db->prepare("INSERT INTO users (username, password, full_name, email, role, device_ids, is_active) 
                                               VALUES (:username, :password, :full_name, :email, :role, :device_ids, :is_active)");
                        $stmt->execute([
                            ':username' => $username,
                            ':password' => $hashed_password,
                            ':full_name' => $full_name,
                            ':email' => $email,
                            ':role' => $role,
                            ':device_ids' => $device_ids,
                            ':is_active' => $is_active
                        ]);
                        $message = "User $username berhasil ditambahkan!";
                    }
                } else {
                    // Edit user
                    $user_id = $_POST['user_id'];
                    if (!empty($password)) {
                        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $db->prepare("UPDATE users SET 
                                               username = :username, 
                                               password = :password, 
                                               full_name = :full_name, 
                                               email = :email, 
                                               role = :role, 
                                               device_ids = :device_ids, 
                                               is_active = :is_active 
                                               WHERE id = :id");
                        $stmt->execute([
                            ':username' => $username,
                            ':password' => $hashed_password,
                            ':full_name' => $full_name,
                            ':email' => $email,
                            ':role' => $role,
                            ':device_ids' => $device_ids,
                            ':is_active' => $is_active,
                            ':id' => $user_id
                        ]);
                    } else {
                        $stmt = $db->prepare("UPDATE users SET 
                                               username = :username, 
                                               full_name = :full_name, 
                                               email = :email, 
                                               role = :role, 
                                               device_ids = :device_ids, 
                                               is_active = :is_active 
                                               WHERE id = :id");
                        $stmt->execute([
                            ':username' => $username,
                            ':full_name' => $full_name,
                            ':email' => $email,
                            ':role' => $role,
                            ':device_ids' => $device_ids,
                            ':is_active' => $is_active,
                            ':id' => $user_id
                        ]);
                    }
                    $message = "User $username berhasil diupdate!";
                }
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $error = "Username '$username' sudah digunakan!";
                } else {
                    $error = "Gagal menyimpan: " . $e->getMessage();
                }
            }
        }
    }
    
    // Proses hapus user
    if ($_POST['action'] === 'delete' && isset($_POST['user_id'])) {
        $user_id = $_POST['user_id'];
        // Cek jangan hapus admin sendiri
        if ($user_id == $_SESSION['user_id']) {
            $error = "Tidak dapat menghapus akun sendiri!";
        } else {
            $stmt = $db->prepare("DELETE FROM users WHERE id = :id");
            $stmt->execute([':id' => $user_id]);
            $message = "User berhasil dihapus!";
        }
    }
}

// Ambil semua user (kecuali admin yang sedang login untuk delete)
$users = $db->query("SELECT * FROM users ORDER BY role, username")->fetchAll();

// Ambil semua device untuk dropdown
$devices = $db->query("SELECT device_id, employee_name FROM device_api_keys ORDER BY device_id")->fetchAll();

// Data untuk edit
$edit_user = null;
if (isset($_GET['edit']) && !empty($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
    $stmt->execute([':id' => $_GET['edit']]);
    $edit_user = $stmt->fetch();
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - GPS Tracking System</title>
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
            gap: 18px;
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
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        
        .form-group label {
            font-size: 13px;
            font-weight: 600;
            color: #555;
        }
        
        .form-group label i {
            width: 20px;
            color: #667eea;
        }
        
        .form-group input, .form-group select, .form-group textarea {
            padding: 10px 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 13px;
        }
        
        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .checkbox-group {
            flex-direction: row;
            align-items: center;
            gap: 10px;
        }
        
        .btn-save {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-save:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .btn-cancel {
            background: #718096;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 8px;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        
        .alert-success {
            background: #c6f6d5;
            color: #22543d;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .alert-error {
            background: #fed7d7;
            color: #742a2a;
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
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
            font-size: 13px;
            color: #555;
        }
        
        td {
            font-size: 13px;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .badge-admin {
            background: #e53e3e;
            color: white;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 11px;
        }
        
        .badge-manager {
            background: #ed8936;
            color: white;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 11px;
        }
        
        .badge-viewer {
            background: #4CAF50;
            color: white;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 11px;
        }
        
        .badge-active {
            background: #c6f6d5;
            color: #22543d;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 11px;
        }
        
        .badge-inactive {
            background: #fed7d7;
            color: #742a2a;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 11px;
        }
        
        .btn-action {
            padding: 5px 10px;
            border-radius: 6px;
            font-size: 12px;
            text-decoration: none;
            margin: 0 2px;
            display: inline-block;
        }
        
        .btn-edit {
            background: #2196F3;
            color: white;
        }
        
        .btn-delete {
            background: #f44336;
            color: white;
        }
        
        .device-list {
            background: #f8f9fa;
            padding: 8px;
            border-radius: 6px;
            font-size: 11px;
            max-width: 200px;
            white-space: normal;
            word-break: break-all;
        }
        
        @media (max-width: 1024px) {
            .form-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 768px) {
            body { padding: 12px; }
            .card { padding: 15px; }
            .form-grid { grid-template-columns: 1fr; }
            th, td { padding: 8px; font-size: 11px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Statistik Cards -->
        <div class="stats-grid">
            <?php
            $total_users = count($users);
            $admin_count = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'admin'")->fetch()['count'];
            $manager_count = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'manager'")->fetch()['count'];
            $viewer_count = $db->query("SELECT COUNT(*) as count FROM users WHERE role = 'viewer'")->fetch()['count'];
            ?>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                    <i class="fas fa-users"></i>
                </div>
                <div class="stat-info">
                    <h3>TOTAL USER</h3>
                    <div class="value"><?= $total_users ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #e53e3e, #c53030);">
                    <i class="fas fa-user-shield"></i>
                </div>
                <div class="stat-info">
                    <h3>ADMIN</h3>
                    <div class="value"><?= $admin_count ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #ed8936, #dd6b20);">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div class="stat-info">
                    <h3>MANAGER</h3>
                    <div class="value"><?= $manager_count ?></div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4CAF50, #388E3C);">
                    <i class="fas fa-user"></i>
                </div>
                <div class="stat-info">
                    <h3>VIEWER</h3>
                    <div class="value"><?= $viewer_count ?></div>
                </div>
            </div>
        </div>
        
        <!-- Form Tambah/Edit User -->
        <div class="card">
            <h2><i class="fas <?= $edit_user ? 'fa-edit' : 'fa-user-plus' ?>"></i> <?= $edit_user ? 'Edit User' : 'Tambah User Baru' ?></h2>
            
            <?php if ($message): ?>
            <div class="alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
            <div class="alert-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <form method="POST" id="userForm">
                <input type="hidden" name="action" value="<?= $edit_user ? 'edit' : 'add' ?>">
                <?php if ($edit_user): ?>
                <input type="hidden" name="user_id" value="<?= $edit_user['id'] ?>">
                <?php endif; ?>
                
                <div class="form-grid">
                    <div class="form-group">
                        <label><i class="fas fa-user"></i> Username *</label>
                        <input type="text" name="username" value="<?= $edit_user['username'] ?? '' ?>" required>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-user-circle"></i> Nama Lengkap *</label>
                        <input type="text" name="full_name" value="<?= $edit_user['full_name'] ?? '' ?>" required>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-envelope"></i> Email *</label>
                        <input type="email" name="email" value="<?= $edit_user['email'] ?? '' ?>" required>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-lock"></i> Password <?= $edit_user ? '(kosongkan jika tidak diubah)' : '*' ?></label>
                        <input type="password" name="password" <?= $edit_user ? '' : 'required' ?>>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-tag"></i> Role</label>
                        <select name="role">
                            <option value="admin" <?= ($edit_user && $edit_user['role'] == 'admin') ? 'selected' : '' ?>>Admin (Akses penuh)</option>
                            <option value="manager" <?= ($edit_user && $edit_user['role'] == 'manager') ? 'selected' : '' ?>>Manager (Lihat & export)</option>
                            <option value="viewer" <?= ($edit_user && $edit_user['role'] == 'viewer') ? 'selected' : '' ?>>Viewer (Lihat saja)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-microchip"></i> Device IDs (pisah dengan koma)</label>
                        <textarea name="device_ids" rows="2" placeholder="Contoh: KARYAWAN_001, KARYAWAN_002, KARYAWAN_003&#10;Kosongkan jika akses semua device (khusus admin)"><?= $edit_user['device_ids'] ?? '' ?></textarea>
                        <small style="color:#888; font-size:11px;">Device ID yang boleh dilihat user ini. Kosongkan jika akses semua device.</small>
                    </div>
                    <div class="form-group checkbox-group">
                        <label>
                            <input type="checkbox" name="is_active" value="1" <?= (!$edit_user || $edit_user['is_active']) ? 'checked' : '' ?>>
                            Aktifkan User
                        </label>
                    </div>
                </div>
                
                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn-save">
                        <i class="fas fa-save"></i> <?= $edit_user ? 'Update User' : 'Simpan User' ?>
                    </button>
                    <?php if ($edit_user): ?>
                    <a href="users.php" class="btn-cancel">
                        <i class="fas fa-times"></i> Batal
                    </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        
        <!-- Daftar User -->
        <div class="card">
            <h2><i class="fas fa-list"></i> Daftar User</h2>
            
            <div style="overflow-x: auto;">
                <?php if (count($users) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Username</th>
                            <th>Nama Lengkap</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Akses Device</th>
                            <th>Status</th>
                            <th>Terakhir Login</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?= $user['id'] ?></td>
                            <td><strong><?= htmlspecialchars($user['username']) ?></strong></td>
                            <td><?= htmlspecialchars($user['full_name']) ?></td>
                            <td><?= htmlspecialchars($user['email']) ?></td>
                            <td>
                                <?php if ($user['role'] == 'admin'): ?>
                                <span class="badge-admin">Admin</span>
                                <?php elseif ($user['role'] == 'manager'): ?>
                                <span class="badge-manager">Manager</span>
                                <?php else: ?>
                                <span class="badge-viewer">Viewer</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                $device_ids = $user['device_ids'];
                                if (empty($device_ids)) {
                                    echo '<span class="badge-active">Semua Device</span>';
                                } else {
                                    $devices_list = explode(',', $device_ids);
                                    $display = [];
                                    foreach ($devices_list as $did) {
                                        $did = trim($did);
                                        $display[] = "<span style='background:#e2e8f0; padding:2px 6px; border-radius:4px; font-size:10px;'>" . htmlspecialchars($did) . "</span>";
                                    }
                                    echo implode(' ', $display);
                                }
                                ?>
                            </td>
                            <td>
                                <?php if ($user['is_active']): ?>
                                <span class="badge-active">Aktif</span>
                                <?php else: ?>
                                <span class="badge-inactive">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $user['last_login'] ? date('d/m/Y H:i', strtotime($user['last_login'])) : '-' ?>
                            </td>
                            <td>
                                <a href="?edit=<?= $user['id'] ?>" class="btn-action btn-edit" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                <form method="POST" style="display: inline-block;" onsubmit="return confirmDelete('<?= htmlspecialchars($user['username']) ?>')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?= $user['id'] ?>">
                                    <button type="submit" class="btn-action btn-delete" style="border: none; cursor: pointer;" title="Hapus">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div style="text-align: center; padding: 40px; color: #999;">
                    <i class="fas fa-users" style="font-size: 48px; opacity: 0.3;"></i>
                    <p style="margin-top: 10px;">Belum ada user. Silakan tambah user di form di atas.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Informasi Role -->
        <div class="card">
            <h2><i class="fas fa-info-circle"></i> Hak Akses User</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 15px;">
                <div style="background: #f8f9fa; padding: 15px; border-radius: 10px; border-left: 4px solid #e53e3e;">
                    <strong><i class="fas fa-user-shield"></i> Admin</strong>
                    <p style="font-size: 12px; margin-top: 5px; color: #666;">Akses penuh ke semua menu: Dashboard, Live Map, Data GPS, Devices, Geofence, Reports, Jam Operasional, Pengaturan, User Management.</p>
                </div>
                <div style="background: #f8f9fa; padding: 15px; border-radius: 10px; border-left: 4px solid #ed8936;">
                    <strong><i class="fas fa-user-tie"></i> Manager</strong>
                    <p style="font-size: 12px; margin-top: 5px; color: #666;">Dapat melihat semua data, export laporan, tetapi tidak bisa mengelola user dan setting sistem.</p>
                </div>
                <div style="background: #f8f9fa; padding: 15px; border-radius: 10px; border-left: 4px solid #4CAF50;">
                    <strong><i class="fas fa-user"></i> Viewer</strong>
                    <p style="font-size: 12px; margin-top: 5px; color: #666;">Hanya bisa melihat dashboard dan live map. Tidak bisa edit data atau export.</p>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function confirmDelete(username) {
            Swal.fire({
                title: 'Hapus User?',
                text: "User '" + username + "' akan dihapus permanen!",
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
                    return true;
                }
                return false;
            });
            return false;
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
    </script>
</body>
</html>