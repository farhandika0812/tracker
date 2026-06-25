<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

if ($auth->isLoggedIn()) {
    header('Location: tracker.panglimanet.my.id/index.php');
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Username dan password harus diisi';
    } else {
        if ($auth->login($username, $password)) {
            header('Location: //tracker.panglimanet.my.id/index.php');
            exit();
        } else {
            $error = 'Username atau password salah';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - GPS Tracking System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        
        .login-container {
            width: 100%;
            max-width: 420px;
            padding: 20px;
        }
        
        .login-card {
            background: white;
            border-radius: 16px;
            padding: 40px 32px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
        }
        
        .logo {
            text-align: center;
            margin-bottom: 32px;
        }
        
        .logo h1 {
            font-size: 28px;
            color: #1a1a2e;
            margin-bottom: 8px;
        }
        
        .logo p {
            color: #666;
            font-size: 14px;
        }
        
        /* ========== ANIMASI ICON ========== */
        .animated-icon {
            font-size: 56px;
            margin-bottom: 16px;
            display: inline-block;
        }
        
        /* PILIHAN 1: PULSE (Berdenyut) */
        .animate-pulse {
            animation: pulse 1.5s ease-in-out infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.2); opacity: 0.8; }
            100% { transform: scale(1); opacity: 1; }
        }
        
        /* PILIHAN 2: SPIN (Berputar) */
        .animate-spin {
            animation: spin 3s linear infinite;
            display: inline-block;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* PILIHAN 3: BOUNCE (Memantul) */
        .animate-bounce {
            animation: bounce 1s ease-in-out infinite;
        }
        
        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-10px); }
        }
        
        /* PILIHAN 4: SHAKE (Goyang) */
        .animate-shake {
            animation: shake 0.5s ease-in-out infinite;
        }
        
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }
        
        /* PILIHAN 5: GLOW (Bercahaya) */
        .animate-glow {
            animation: glow 1.5s ease-in-out infinite;
        }
        
        @keyframes glow {
            0% { text-shadow: 0 0 0px rgba(102,126,234,0); }
            50% { text-shadow: 0 0 20px rgba(102,126,234,0.8); }
            100% { text-shadow: 0 0 0px rgba(102,126,234,0); }
        }
        
        /* PILIHAN 6: FLOAT (Mengapung) */
        .animate-float {
            animation: float 2s ease-in-out infinite;
        }
        
        @keyframes float {
            0% { transform: translateY(0px); }
            50% { transform: translateY(-8px); }
            100% { transform: translateY(0px); }
        }
        
        /* ================================= */
        
        .form-group {
            margin-bottom: 24px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            color: #333;
            font-weight: 500;
            font-size: 14px;
        }
        
        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        
        .input-wrapper input {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 15px;
            transition: all 0.3s;
        }
        
        .input-wrapper.password-wrapper input {
            padding: 12px 45px 12px 16px;
        }
        
        .input-wrapper input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .toggle-password {
            position: absolute;
            right: 14px;
            cursor: pointer;
            color: #999;
            font-size: 18px;
            transition: color 0.2s;
            background: transparent;
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            width: auto;
        }
        
        .toggle-password:hover {
            color: #667eea;
        }
        
        button[type="submit"] {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        button[type="submit"]:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .error-message {
            background: #fee2e2;
            color: #dc2626;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 24px;
            font-size: 14px;
            text-align: center;
        }
        
        .info {
            text-align: center;
            margin-top: 24px;
            font-size: 12px;
            color: #888;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="logo">
                <!-- 
                    ==========================================
                    PILIHAN ICON & ANIMASI:
                    ==========================================
                    
                    ICON (pilih salah satu):
                    📍 🚀 🛰️ 🌍 🗺️ 🎯 📡 🔍 ⚡ 🧭
                    
                    ANIMASI (pilih salah satu class):
                    - animate-pulse  (berdenyut)
                    - animate-spin   (berputar)
                    - animate-bounce (memantul)
                    - animate-shake  (bergoyang)
                    - animate-glow   (bercahaya)
                    - animate-float  (mengapung)
                    
                    Contoh: class="animated-icon animate-glow"
                    ==========================================
                -->
                <div class="animated-icon animate-glow">🛰️</div>
                <h1>GPS Tracking System</h1>
              
            </div>
            
            <?php if ($error): ?>
            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="loginForm">
                <div class="form-group">
                    <label>Username</label>
                    <div class="input-wrapper">
                        <input type="text" name="username" id="username" placeholder="Masukkan username" autocomplete="off" autofocus>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Password</label>
                    <div class="input-wrapper password-wrapper">
                        <input type="password" name="password" id="password" placeholder="Masukkan password" autocomplete="off">
                        <button type="button" class="toggle-password" id="togglePassword">
                            <i class="fas fa-eye-slash"></i>
                        </button>
                    </div>
                </div>
                
                <button type="submit">Login</button>
            </form>
            
            <!-- DEMO CREDENTIALS - Dikomentari sementara -->
            <!--
            <div class="demo-credentials">
                <p><strong>📝 Demo Credentials:</strong></p>
                <p>Username: <code>admin</code></p>
                <p>Password: <code>admin123</code></p>
            </div>
            -->
            
            <div class="info">
                © 2026 GPS Tracking System
            </div>
        </div>
    </div>
    
    <script>
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        
        if (togglePassword && passwordInput) {
            togglePassword.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                const icon = this.querySelector('i');
                if (icon) {
                    if (type === 'password') {
                        icon.classList.remove('fa-eye');
                        icon.classList.add('fa-eye-slash');
                    } else {
                        icon.classList.remove('fa-eye-slash');
                        icon.classList.add('fa-eye');
                    }
                }
            });
        }
    </script>
</body>
</html>