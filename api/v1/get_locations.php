<?php
/**
 * API GET LOKASI TERBARU UNTUK LIVE MAP
 */

date_default_timezone_set('Asia/Jakarta');

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Cache-Control: no-cache, must-revalidate");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/session.php';

$database = new Database();
$db = $database->getConnection();

$offline_timeout = 120;
$stmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'offline_timeout_seconds'");
$row = $stmt->fetch();
if ($row) {
    $offline_timeout = (int)$row['setting_value'];
}

$today = date('N') - 1;
$now_time = date('H:i:s');

$stmt_oh = $db->prepare("SELECT start_time, end_time, is_active 
                         FROM operational_hours 
                         WHERE day_of_week = :day AND is_active = 1");
$stmt_oh->execute([':day' => $today]);
$operational = $stmt_oh->fetch();

$is_operational_hour = true;
$operational_end = null;
$operational_start = null;

if ($operational) {
    $operational_start = $operational['start_time'];
    $operational_end = $operational['end_time'];
    
    if ($now_time > $operational_end || $now_time < $operational_start) {
        $is_operational_hour = false;
    }
}

$isAuthenticated = false;
$current_user = null;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (isset($_SESSION['user_id']) && isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    $isAuthenticated = true;
    $stmt = $db->prepare("SELECT * FROM users WHERE id = :id");
    $stmt->execute([':id' => $_SESSION['user_id']]);
    $current_user = $stmt->fetch();
}

$device_filter = $_GET['device_id'] ?? null;
$limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 200;
if ($limit > 500) { $limit = 500; }

$params = [];

// ====== LOGIKA QUERY PERJALANAN RUTE ======
if ($device_filter) {
    // Jika sedang menekan tombol Track pada 1 device, ambil riwayat perjalanan (banyak titik)
    $sql = "SELECT l1.*, 
                COALESCE(dk.employee_name, l1.device_id) as employee_name,
                dk.department, dk.phone_number
            FROM gps_locations l1 
            LEFT JOIN device_api_keys dk ON l1.device_id = dk.device_id
            WHERE l1.device_id = :device_id ";
    
    $params[':device_id'] = $device_filter;
    
    if ($isAuthenticated && $current_user && $current_user['role'] !== 'admin') {
        $device_ids = json_decode($current_user['device_ids'] ?? '[]', true);
        if (!in_array($device_filter, $device_ids)) {
            $sql .= " AND 1=0 "; 
        }
    }
    
    $sql .= " ORDER BY l1.device_timestamp DESC LIMIT :limit";
    
} else {
    // Jika melihat semua device di dashboard, cukup ambil 1 titik terakhir saja per device
    $sql = "SELECT 
                l1.*,
                COALESCE(dk.employee_name, l1.device_id) as employee_name,
                dk.department,
                dk.phone_number
            FROM gps_locations l1 
            LEFT JOIN device_api_keys dk ON l1.device_id = dk.device_id
            INNER JOIN (
                SELECT device_id, MAX(device_timestamp) as max_timestamp 
                FROM gps_locations 
                WHERE 1=1 ";
    
    if ($isAuthenticated && $current_user && $current_user['role'] !== 'admin') {
        $device_ids = json_decode($current_user['device_ids'] ?? '[]', true);
        if (!empty($device_ids)) {
            $placeholders = implode(',', array_fill(0, count($device_ids), '?'));
            $sql .= " AND device_id IN ($placeholders) ";
            foreach ($device_ids as $i => $did) {
                $params[":device_id_$i"] = $did;
            }
        } else {
            $sql .= " AND 1=0 ";
        }
    }
    
    $sql .= " GROUP BY device_id
            ) l2 ON l1.device_id = l2.device_id AND l1.device_timestamp = l2.max_timestamp
            ORDER BY l1.device_timestamp DESC
            LIMIT :limit";
}
// ==========================================

$stmt = $db->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->execute();
$results = $stmt->fetchAll();

$now = time();
foreach ($results as &$row) {
    $timestamp = strtotime($row['device_timestamp']);
    $is_recent = ($now - $timestamp) <= $offline_timeout;
    
    if (!$is_operational_hour) {
        $row['is_online'] = false;
    } else {
        $row['is_online'] = $is_recent;
    }
    
    $row['seconds_ago'] = $now - $timestamp;
    
    if (empty($row['employee_name'])) {
        $row['employee_name'] = $row['device_id'];
    }
}

echo json_encode([
    'success' => true,
    'count' => count($results),
    'data' => $results,
    'timestamp' => date('Y-m-d H:i:s'),
    'authenticated' => $isAuthenticated,
    'offline_timeout' => $offline_timeout,
    'operational_hour' => $is_operational_hour,
    'operational_start' => $operational_start,
    'operational_end' => $operational_end,
    'current_time' => date('H:i:s')
]);
?>