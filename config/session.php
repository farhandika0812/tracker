<?php
/**
 * KONFIGURASI SESSION DAN AUTHENTIKASI
 * (DENGAN PENINGKATAN KEAMANAN)
 */

// Set session security BEFORE session_start
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_samesite', 'Strict');

// Hanya set secure jika menggunakan HTTPS
if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

// Set session name yang unik
session_name('GPS_TRACKER_SID');

// Start session jika belum aktif
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

class Auth {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    // Cek apakah user sudah login
    public function isLoggedIn() {
        if (!isset($_SESSION['user_id']) || !isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
            return false;
        }
        
        // Validasi tambahan: cek session token di database
        if (isset($_SESSION['session_token']) && isset($_SESSION['user_id'])) {
            $stmt = $this->db->prepare("SELECT session_token FROM users WHERE id = :id");
            $stmt->execute([':id' => $_SESSION['user_id']]);
            $user = $stmt->fetch();
            
            if ($user && $user['session_token'] !== $_SESSION['session_token']) {
                // Session token tidak match, force logout
                $this->logout();
                return false;
            }
        }
        
        return true;
    }
    
    // Cek role user
    public function hasRole($role) {
        if (!$this->isLoggedIn()) {
            return false;
        }
        return $_SESSION['role'] === $role || $_SESSION['role'] === 'admin';
    }
    
    // Login user dengan security enhancement
    public function login($username, $password) {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE username = :username AND is_active = 1");
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            // Regenerate session ID untuk mencegah session fixation
            session_regenerate_id(true);
            
            // Generate session token baru
            $session_token = bin2hex(random_bytes(32));
            
            // Update last login, IP, dan session token
            $update = $this->db->prepare("UPDATE users SET 
                last_login = NOW(), 
                last_ip = :ip, 
                session_token = :token 
                WHERE id = :id");
            $update->execute([
                ':ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                ':token' => $session_token,
                ':id' => $user['id']
            ]);
            
            // Set session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['device_ids'] = $user['device_ids'];
            $_SESSION['logged_in'] = true;
            $_SESSION['session_token'] = $session_token;
            $_SESSION['login_time'] = time();
            $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
            
            return true;
        }
        
        return false;
    }
    
    // Logout dengan membersihkan semua data
    public function logout() {
        if (isset($_SESSION['user_id'])) {
            // Hapus session token dari database
            $stmt = $this->db->prepare("UPDATE users SET session_token = NULL WHERE id = :id");
            $stmt->execute([':id' => $_SESSION['user_id']]);
        }
        
        // Hapus semua session data
        $_SESSION = array();
        
        // Hapus session cookie
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 0, '/');
        }
        
        // Destroy session
        session_destroy();
    }
    
    // Get current user data
    public function getCurrentUser() {
        if (!$this->isLoggedIn()) {
            return null;
        }
        
        $stmt = $this->db->prepare("SELECT id, username, full_name, email, role, device_ids, is_active FROM users WHERE id = :id");
        $stmt->execute([':id' => $_SESSION['user_id']]);
        return $stmt->fetch();
    }
    
    // Cek akses ke device tertentu
    public function canAccessDevice($device_id) {
        if (!$this->isLoggedIn()) {
            return false;
        }
        
        // Admin bisa akses semua
        if ($_SESSION['role'] === 'admin') {
            return true;
        }
        
        // Cek device_ids
        $device_ids = $_SESSION['device_ids'];
        if (empty($device_ids)) {
            return false;
        }
        
        $allowed_devices = json_decode($device_ids, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            // Mungkin format comma separated
            $allowed_devices = array_map('trim', explode(',', $device_ids));
        }
        
        return in_array($device_id, $allowed_devices);
    }
    
    // Redirect jika tidak login
    public function requireLogin() {
        if (!$this->isLoggedIn()) {
            header('Location: /login.php');
            exit();
        }
        
        // Cek apakah session sudah expired (misal: 8 jam)
        if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time']) > 28800) {
            $this->logout();
            header('Location: /tracker/login.php?expired=1');
            exit();
        }
        
        // Cek IP address (opsional, untuk keamanan ekstra)
        if (isset($_SESSION['ip_address']) && $_SESSION['ip_address'] !== ($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
            $this->logout();
            header('Location: /tracker/login.php?ip_changed=1');
            exit();
        }
    }
    
    // Redirect jika role tidak sesuai
    public function requireRole($role) {
        $this->requireLogin();
        if (!$this->hasRole($role)) {
            header('Location: /index.php');
            exit();
        }
    }
    
    // Generate CSRF token
    public function generateCsrfToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    // Validate CSRF token
    public function validateCsrfToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
}
?>