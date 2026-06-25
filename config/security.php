<?php
class Security {
    
    // Validate API Key dari Colota device
    public static function validateApiKey($device_id, $api_key) {
        $db = (new Database())->getConnection();
        $stmt = $db->prepare("SELECT * FROM device_api_keys 
                              WHERE device_id = ? AND api_key = ? AND is_active = 1");
        $stmt->execute([$device_id, $api_key]);
        $result = $stmt->fetch();
        
        if ($result) {
            // Update last_used
            $update = $db->prepare("UPDATE device_api_keys SET last_used = NOW() 
                                    WHERE device_id = ?");
            $update->execute([$device_id]);
            return true;
        }
        return false;
    }
    
    // Rate limiting untuk API
    public static function checkRateLimit($device_id, $limit_per_minute = 60) {
        $key = "rate_limit_" . $device_id;
        $current_minute = date('Y-m-d H:i:00');
        
        if (!isset($_SESSION[$key]) || $_SESSION[$key]['minute'] !== $current_minute) {
            $_SESSION[$key] = ['minute' => $current_minute, 'count' => 1];
            return true;
        }
        
        if ($_SESSION[$key]['count'] >= $limit_per_minute) {
            header('HTTP/1.1 429 Too Many Requests');
            echo json_encode(['error' => 'Rate limit exceeded']);
            return false;
        }
        
        $_SESSION[$key]['count']++;
        return true;
    }
    
    // Sanitize input
    public static function sanitize($input) {
        if (is_array($input)) {
            return array_map([self::class, 'sanitize'], $input);
        }
        return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
    }
    
    // Generate API Key untuk device baru
    public static function generateApiKey($device_id) {
        $salt = getenv('API_KEY_SALT') ?: 'default_salt';
        return hash('sha256', $device_id . $salt . uniqid() . random_bytes(32));
    }
}
?>