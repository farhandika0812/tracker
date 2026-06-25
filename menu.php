<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

// Proteksi: harus login dulu
$auth->requireLogin();

$current_user = $auth->getCurrentUser();

// Page aktif dari URL
$page = $_GET['page'] ?? 'dashboard';

// Validasi akses berdasarkan role (untuk keamanan tambahan)
$allowed_pages_by_role = [
    'admin' => ['dashboard', 'live_map', 'data_gps', 'reports', 'devices', 'geofence', 'operational_hours', 'settings', 'users'],
    'manager' => ['dashboard', 'live_map', 'data_gps', 'reports'],
    'viewer' => ['dashboard', 'live_map', 'data_gps']
];

$user_role = $current_user['role'];
if (!in_array($page, $allowed_pages_by_role[$user_role])) {
    $page = 'dashboard';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>GPS Tracking System - <?= ucfirst(str_replace('_', ' ', $page)) ?></title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f5f5;
            overflow: hidden;
        }
        
        /* OVERLAY untuk menutup menu saat klik di luar */
        .overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 998;
            display: none;
            transition: all 0.3s;
        }
        
        .overlay.active {
            display: block;
        }
        
        /* HEADER FIXED */
        .header {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 60px;
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 20px;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .menu-icon {
            background: transparent;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
            padding: 10px;
            border-radius: 8px;
            transition: background 0.3s;
        }
        
        .menu-icon:hover {
            background: rgba(255,255,255,0.1);
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            position: absolute;
            left: 50%;
            transform: translateX(-50%);
        }
        
        .logo i {
            font-size: 24px;
        }
        
        .logo h1 {
            font-size: 18px;
            margin: 0;
        }
        
        .logo p {
            font-size: 10px;
            opacity: 0.7;
            margin: 0;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-name {
            font-size: 14px;
            background: rgba(255,255,255,0.1);
            padding: 6px 12px;
            border-radius: 20px;
        }
        
        .user-name i {
            margin-right: 5px;
        }
        
        .role-badge {
            font-size: 10px;
            background: #4CAF50;
            padding: 2px 8px;
            border-radius: 10px;
            margin-left: 8px;
        }
        
        .logout-btn {
            color: white;
            text-decoration: none;
            background: rgba(255,255,255,0.2);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            transition: all 0.3s;
        }
        
        .logout-btn:hover {
            background: #e53e3e;
        }
        
        /* SIDEBAR SLIDER - muncul dari kiri */
        .sidebar {
            position: fixed;
            top: 0;
            left: -300px;
            bottom: 0;
            width: 280px;
            background: #2d3748;
            color: white;
            overflow-y: auto;
            z-index: 999;
            transition: left 0.3s ease;
            box-shadow: 2px 0 10px rgba(0,0,0,0.2);
        }
        
        .sidebar.open {
            left: 0;
        }
        
        .sidebar-header {
            padding: 20px;
            background: #1a202c;
            text-align: center;
            border-bottom: 1px solid #4a5568;
        }
        
        .sidebar-header h3 {
            font-size: 18px;
            margin-bottom: 5px;
        }
        
        .sidebar-header p {
            font-size: 11px;
            opacity: 0.7;
        }
        
        .sidebar::-webkit-scrollbar {
            width: 5px;
        }
        
        .sidebar::-webkit-scrollbar-track {
            background: #1a202c;
        }
        
        .sidebar::-webkit-scrollbar-thumb {
            background: #4a5568;
        }
        
        .nav-menu {
            list-style: none;
            padding: 20px 0;
        }
        
        .nav-item {
            margin-bottom: 5px;
        }
        
        .nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            color: #e2e8f0;
            text-decoration: none;
            transition: all 0.3s;
            font-size: 14px;
            cursor: pointer;
        }
        
        .nav-link i {
            width: 22px;
            font-size: 16px;
        }
        
        .nav-link:hover {
            background: #4a5568;
            color: white;
        }
        
        .nav-link.active {
            background: #4CAF50;
            color: white;
        }
        
        .nav-divider {
            height: 1px;
            background: #4a5568;
            margin: 15px 20px;
        }
        
        .nav-title {
            padding: 10px 20px;
            font-size: 11px;
            text-transform: uppercase;
            color: #a0aec0;
            letter-spacing: 1px;
        }
        
        /* CONTENT AREA */
        .content {
            position: fixed;
            top: 60px;
            left: 0;
            right: 0;
            bottom: 0;
            overflow-y: auto;
            padding: 20px;
            background: #f5f5f5;
            transition: all 0.3s;
        }
        
        /* Loading indicator */
        .loading {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 200px;
        }
        
        .loading i {
            font-size: 40px;
            color: #4CAF50;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Iframe style */
        .content-frame {
            width: 100%;
            height: 100%;
            border: none;
            background: white;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .logo h1 {
                font-size: 14px;
            }
            
            .logo p {
                display: none;
            }
            
            .user-name span {
                display: none;
            }
            
            .logout-btn span {
                display: none;
            }
            
            .content {
                padding: 10px;
            }
        }
    </style>
</head>
<body>
    <!-- OVERLAY -->
    <div class="overlay" id="overlay"></div>
    
    <!-- HEADER FIXED -->
    <div class="header">
        <button class="menu-icon" id="menuToggle">
            <i class="fas fa-bars"></i>
        </button>
        
        <div class="logo">
            <i class="fas fa-map-marker-alt"></i>
            <div>
                <h1>GPS Tracking System</h1>
                <p>Real-time location tracking</p>
            </div>
        </div>
        
        <div class="user-info">
            <span class="user-name">
                <i class="fas fa-user"></i> <span><?= htmlspecialchars($current_user['full_name']) ?></span>
                <span class="role-badge"><?= $current_user['role'] ?></span>
            </span>
            <a href="logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> <span>Logout</span>
            </a>
        </div>
    </div>
    
    <!-- SIDEBAR SLIDER -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h3><i class="fas fa-map-marker-alt"></i> Menu</h3>
            <p>GPS Tracking System</p>
        </div>
        
        <div class="nav-title">MAIN MENU</div>
        <ul class="nav-menu">
            <li class="nav-item">
                <a class="nav-link <?= $page == 'dashboard' ? 'active' : '' ?>" data-page="dashboard">
                    <i class="fas fa-tachometer-alt"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $page == 'live_map' ? 'active' : '' ?>" data-page="live_map">
                    <i class="fas fa-map-marked-alt"></i>
                    <span>Live Map</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $page == 'data_gps' ? 'active' : '' ?>" data-page="data_gps">
                    <i class="fas fa-database"></i>
                    <span>Data GPS</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $page == 'reports' ? 'active' : '' ?>" data-page="reports">
                    <i class="fas fa-chart-line"></i>
                    <span>Reports</span>
                </a>
            </li>
        </ul>
        
        <!-- MANAGEMENT MENU - HANYA UNTUK ADMIN -->
        <?php if ($current_user['role'] === 'admin'): ?>
        <div class="nav-divider"></div>
        <div class="nav-title">MANAGEMENT</div>
        <ul class="nav-menu">
            <li class="nav-item">
                <a class="nav-link <?= $page == 'devices' ? 'active' : '' ?>" data-page="devices">
                    <i class="fas fa-microchip"></i>
                    <span>Devices</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $page == 'geofence' ? 'active' : '' ?>" data-page="geofence">
                    <i class="fas fa-draw-polygon"></i>
                    <span>Geofence</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $page == 'operational_hours' ? 'active' : '' ?>" data-page="operational_hours">
                    <i class="fas fa-clock"></i>
                    <span>Jam Operasional</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $page == 'settings' ? 'active' : '' ?>" data-page="settings">
                    <i class="fas fa-sliders-h"></i>
                    <span>Pengaturan</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?= $page == 'users' ? 'active' : '' ?>" data-page="users">
                    <i class="fas fa-users"></i>
                    <span>Users</span>
                </a>
            </li>
        </ul>
        <?php endif; ?>
    </div>
    
    <!-- CONTENT AREA -->
    <div class="content" id="content">
        <div class="loading" id="loading">
            <i class="fas fa-spinner"></i>
        </div>
        <iframe id="contentFrame" class="content-frame" style="display: none;"></iframe>
    </div>
    
    <script>
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('overlay');
        const menuToggle = document.getElementById('menuToggle');
        const contentFrame = document.getElementById('contentFrame');
        const loading = document.getElementById('loading');
        
        // Data role dari PHP
        const userRole = '<?= $current_user['role'] ?>';
        
        // Daftar halaman yang diizinkan berdasarkan role
        const allowedPages = {
            admin: ['dashboard', 'live_map', 'data_gps', 'reports', 'devices', 'geofence', 'operational_hours', 'settings', 'users'],
            manager: ['dashboard', 'live_map', 'data_gps', 'reports'],
            viewer: ['dashboard', 'live_map', 'data_gps']
        };
        
        // Buka menu
        function openMenu() {
            sidebar.classList.add('open');
            overlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        // Tutup menu
        function closeMenu() {
            sidebar.classList.remove('open');
            overlay.classList.remove('active');
            document.body.style.overflow = '';
        }
        
        // Toggle menu
        function toggleMenu() {
            if (sidebar.classList.contains('open')) {
                closeMenu();
            } else {
                openMenu();
            }
        }
        
        // Event listener untuk tombol menu
        if (menuToggle) {
            menuToggle.addEventListener('click', toggleMenu);
        }
        
        // Tutup menu saat klik overlay
        if (overlay) {
            overlay.addEventListener('click', closeMenu);
        }
        
        // Fungsi load halaman dengan pengecekan role
        function loadPage(page) {
            // Validasi akses berdasarkan role
            if (!allowedPages[userRole].includes(page)) {
                console.warn('Akses ditolak untuk halaman:', page);
                page = 'dashboard';
                const url = new URL(window.location.href);
                url.searchParams.set('page', 'dashboard');
                window.history.pushState({}, '', url);
            }
            
            // Tampilkan loading
            loading.style.display = 'flex';
            contentFrame.style.display = 'none';
            
            // Tentukan URL berdasarkan page
            let url = '';
            switch(page) {
                case 'dashboard':
                    url = 'pages/dashboard.php';
                    break;
                case 'live_map':
                    url = 'pages/live_map.php';
                    break;
                case 'data_gps':
                    url = 'pages/data_gps.php';
                    break;
                case 'reports':
                    url = 'pages/reports.php';
                    break;
                case 'devices':
                    url = 'pages/devices.php';
                    break;
                case 'geofence':
                    url = 'pages/geofence.php';
                    break;
                case 'users':
                    url = 'pages/users.php';
                    break;
                case 'operational_hours':
                    url = 'pages/operational_hours.php';
                    break;
                case 'settings':
                    url = 'pages/settings.php';
                    break;
                default:
                    url = 'pages/dashboard.php';
            }
            
            // Load ke iframe
            contentFrame.src = url;
            
            // Sembunyikan loading setelah iframe load
            contentFrame.onload = function() {
                loading.style.display = 'none';
                contentFrame.style.display = 'block';
                // Scroll ke atas
                try {
                    contentFrame.contentWindow.scrollTo(0, 0);
                } catch(e) {}
            };
            
            // Update active menu
            document.querySelectorAll('.nav-link').forEach(link => {
                link.classList.remove('active');
                if (link.dataset.page === page) {
                    link.classList.add('active');
                }
            });
            
            // Update title
            let title = page.replace('_', ' ').toUpperCase();
            document.title = 'GPS Tracking System - ' + title;
        }
        
        // Ambil page dari URL
        const urlParams = new URLSearchParams(window.location.search);
        let currentPage = urlParams.get('page') || 'dashboard';
        
        // Validasi awal
        if (!allowedPages[userRole].includes(currentPage)) {
            currentPage = 'dashboard';
            const url = new URL(window.location.href);
            url.searchParams.set('page', 'dashboard');
            window.history.pushState({}, '', url);
        }
        
        // Load halaman awal
        loadPage(currentPage);
        
        // Handle klik menu - TUTUP MENU SETELAH KLIK
        document.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', function(e) {
                e.preventDefault();
                const page = this.dataset.page;
                if (!page) return;
                
                // Validasi akses
                if (!allowedPages[userRole].includes(page)) {
                    console.warn('Akses ditolak untuk:', page);
                    return;
                }
                
                const url = new URL(window.location.href);
                url.searchParams.set('page', page);
                window.history.pushState({}, '', url);
                loadPage(page);
                
                // TUTUP MENU SETELAH KLIK
                closeMenu();
            });
        });
        
        // Handle back/forward navigation
        window.addEventListener('popstate', function() {
            const params = new URLSearchParams(window.location.search);
            let page = params.get('page') || 'dashboard';
            
            if (!allowedPages[userRole].includes(page)) {
                page = 'dashboard';
            }
            loadPage(page);
        });
        
        // Tutup menu saat resize ke desktop (opsional)
        window.addEventListener('resize', function() {
            if (window.innerWidth > 768 && sidebar.classList.contains('open')) {
                closeMenu();
            }
        });
        
        // Tutup menu dengan tombol ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && sidebar.classList.contains('open')) {
                closeMenu();
            }
        });
    </script>
</body>
</html>