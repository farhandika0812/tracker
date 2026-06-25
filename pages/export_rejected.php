<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);
$auth->requireRole('admin');

// Get filters
$device_filter = $_GET['device_id'] ?? '';
$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-30 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$reason_filter = $_GET['reason'] ?? '';

$where = [];
$params = [];

if (!empty($device_filter)) {
    $where[] = "device_id = :device_id";
    $params[':device_id'] = $device_filter;
}
if (!empty($date_from)) {
    $where[] = "DATE(created_at) >= :date_from";
    $params[':date_from'] = $date_from;
}
if (!empty($date_to)) {
    $where[] = "DATE(created_at) <= :date_to";
    $params[':date_to'] = $date_to;
}
if (!empty($reason_filter)) {
    $where[] = "reject_reason LIKE :reason";
    $params[':reason'] = "%$reason_filter%";
}

$where_sql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";
$sql = "SELECT * FROM gps_locations_rejected $where_sql ORDER BY created_at DESC";
$stmt = $db->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}
$stmt->execute();
$data = $stmt->fetchAll();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="rejected_data_' . date('Y-m-d') . '.csv"');

$output = fopen('php://output', 'w');
fputcsv($output, ['ID', 'Device ID', 'Latitude', 'Longitude', 'Speed (km/h)', 'Waktu Device', 'Waktu Ditolak', 'Alasan']);

foreach ($data as $row) {
    fputcsv($output, [
        $row['id'],
        $row['device_id'],
        $row['latitude'],
        $row['longitude'],
        $row['speed'],
        date('Y-m-d H:i:s', strtotime($row['device_timestamp'])),
        date('Y-m-d H:i:s', strtotime($row['created_at'])),
        $row['reject_reason']
    ]);
}

fclose($output);
exit;
?>