<?php
/**
 * ENDPOINT PENERIMA DATA DARI HP COLOTA
 */

// ========== PERBAIKAN UTAMA ==========
date_default_timezone_set('Asia/Jakarta');
// ======================================

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../../config/database.php';

function writeLog($message, $data = null) {
    date_default_timezone_set('Asia/Jakarta');
    $log_dir = __DIR__ . '/../../logs';
    if (!file_exists($log_dir)) {
        mkdir($log_dir, 0777, true);
    }
    $log_file = $log_dir . '/colota.log';
    $timestamp = date('Y-m-d H:i:s');
    $log = "[$timestamp] $message";
    if ($data) {
        $log .= " | " . (is_string($data) ? $data : json_encode($data));
    }
    $log .= PHP_EOL;
    file_put_contents($log_file, $log, FILE_APPEND);
}

function validateApiKey($db, $device_id, $api_key) {
    $stmt = $db->prepare("SELECT * FROM device_api_keys 
                          WHERE device_id = :device_id 
                          AND api_key = :api_key 
                          AND is_active = 1");
    $stmt->execute([
        ':device_id' => $device_id,
        ':api_key' => $api_key
    ]);
    $result = $stmt->fetch();
    
    if ($result) {
        $update = $db->prepare("UPDATE device_api_keys SET last_used = NOW() WHERE device_id = :device_id");
        $update->execute([':device_id' => $device_id]);
        return $result;
    }
    return false;
}

function isOperationalHour($db) {
    date_default_timezone_set('Asia/Jakarta');
    $today = date('N') - 1;
    $now_time = date('H:i:s');
    
    $stmt = $db->prepare("SELECT start_time, end_time, is_active 
                          FROM operational_hours 
                          WHERE day_of_week = :day AND is_active = 1");
    $stmt->execute([':day' => $today]);
    $operational = $stmt->fetch();
    
    if (!$operational) {
        return true;
    }
    
    if ($now_time >= $operational['start_time'] && $now_time <= $operational['end_time']) {
        return true;
    }
    
    return false;
}

$device_id = $_GET['device_id'] ?? $_POST['device_id'] ?? null;
$api_key = $_GET['api_key'] ?? $_POST['api_key'] ?? null;

if (!$device_id) {
    writeLog("Missing device_id");
    echo json_encode(['success' => false, 'message' => 'Missing device_id']);
    exit;
}

if (!$api_key) {
    writeLog("Missing API Key for device: $device_id");
    echo json_encode(['success' => false, 'message' => 'Missing API Key']);
    exit;
}

$database = new Database();
$db = $database->getConnection();

$device_info = validateApiKey($db, $device_id, $api_key);
if (!$device_info) {
    writeLog("Invalid API Key for device: $device_id");
    echo json_encode(['success' => false, 'message' => 'Invalid API Key']);
    exit;
}

if (!isOperationalHour($db)) {
    $raw_input = file_get_contents('php://input');
    $data = json_decode($raw_input, true);
    
    writeLog("REJECTED: Data from $device_id at non-operational hour");
    
    $latitude = $data['lat'] ?? null;
    $longitude = $data['lon'] ?? null;
    $timestamp_unix = $data['tst'] ?? null;
    $speed = $data['vel'] ?? 0;
    
    if ($timestamp_unix && is_numeric($timestamp_unix)) {
        $device_timestamp = date('Y-m-d H:i:s', $timestamp_unix);
    } else {
        $device_timestamp = date('Y-m-d H:i:s');
    }
    
    $stmt = $db->prepare("INSERT INTO gps_locations_rejected 
                          (device_id, latitude, longitude, speed, device_timestamp, raw_data, reject_reason) 
                          VALUES 
                          (:device_id, :latitude, :longitude, :speed, :device_timestamp, :raw_data, :reason)");
    $stmt->execute([
        ':device_id' => $device_id,
        ':latitude' => $latitude,
        ':longitude' => $longitude,
        ':speed' => $speed,
        ':device_timestamp' => $device_timestamp,
        ':raw_data' => $raw_input,
        ':reason' => "Di luar jam operasional"
    ]);
    
    echo json_encode([
        'success' => false, 
        'message' => 'Data rejected: Outside operational hours',
        'rejected' => true
    ]);
    exit;
}

$raw_input = file_get_contents('php://input');
$data = json_decode($raw_input, true);

if (!$data) {
    writeLog("Invalid JSON from device: $device_id");
    echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
    exit;
}

$latitude = $data['lat'] ?? null;
$longitude = $data['lon'] ?? null;
$timestamp_unix = $data['tst'] ?? null;
$altitude = $data['alt'] ?? 0;
$speed = $data['vel'] ?? 0;
$accuracy = $data['acc'] ?? 0;
$battery_status = $data['bs'] ?? 0;
$battery_level = $data['batt'] ?? 0;
$bearing = $data['bear'] ?? 0;

if (!$latitude || !$longitude) {
    writeLog("Missing lat/lon in data: " . json_encode($data));
    echo json_encode(['success' => false, 'message' => 'Missing lat/lon']);
    exit;
}

if ($timestamp_unix && is_numeric($timestamp_unix)) {
    $device_timestamp = date('Y-m-d H:i:s', $timestamp_unix);
} else {
    $device_timestamp = date('Y-m-d H:i:s');
}

$device_name = $device_info['device_name'] ?? null;

writeLog("Saving: device=$device_id, lat=$latitude, lon=$longitude, time=$device_timestamp");

try {
    $sql = "INSERT INTO gps_locations (
                device_id, device_name, latitude, longitude, speed, bearing, 
                altitude, accuracy, battery_level, battery_status,
                is_charging, provider, device_timestamp, raw_data
            ) VALUES (
                :device_id, :device_name, :latitude, :longitude, :speed, :bearing,
                :altitude, :accuracy, :battery_level, :battery_status,
                :is_charging, 'gps', :device_timestamp, :raw_data
            )";
    
    $stmt = $db->prepare($sql);
    
    $is_charging = ($battery_status == 1) ? 1 : 0;
    
    $result = $stmt->execute([
        ':device_id' => $device_id,
        ':device_name' => $device_name,
        ':latitude' => $latitude,
        ':longitude' => $longitude,
        ':speed' => $speed,
        ':bearing' => $bearing,
        ':altitude' => $altitude,
        ':accuracy' => $accuracy,
        ':battery_level' => $battery_level,
        ':battery_status' => $battery_status == 1 ? 'Charging' : 'Discharging',
        ':is_charging' => $is_charging,
        ':device_timestamp' => $device_timestamp,
        ':raw_data' => $raw_input
    ]);
    
    if ($result) {
        writeLog("SUCCESS: Data saved for $device_id");
        echo json_encode([
            'success' => true,
            'message' => 'Location saved',
            'device_id' => $device_id,
            'server_time' => date('Y-m-d H:i:s'),
            'device_time' => $device_timestamp
        ]);
    } else {
        throw new Exception("Failed to save");
    }
    
} catch (PDOException $e) {
    writeLog("DB Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error']);
} catch (Exception $e) {
    writeLog("Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>