<?php
/**
 * CRON JOB - Cleanup data lama
 * Jalankan setiap hari jam 02:00
 * 
 * Cara setup cron:
 * crontab -e
 * 0 2 * * * /usr/bin/php /path/to/tracker/cron/cleanup.php
 */

require_once __DIR__ . '/../config/database.php';

$db = (new Database())->getConnection();

echo "[" . date('Y-m-d H:i:s') . "] Starting cleanup...\n";

// Hapus data lebih dari 3 bulan (batch 5000 per loop)
$total_deleted = 0;
$batch_size = 5000;

do {
    $stmt = $db->prepare("DELETE FROM gps_locations 
                          WHERE device_timestamp < DATE_SUB(NOW(), INTERVAL 3 MONTH) 
                          LIMIT " . $batch_size);
    $stmt->execute();
    $deleted = $stmt->rowCount();
    $total_deleted += $deleted;
    
    if ($deleted > 0) {
        echo "[" . date('Y-m-d H:i:s') . "] Deleted $deleted records...\n";
        sleep(1); // Jeda agar tidak overload
    }
} while ($deleted >= $batch_size);

// Juga bersihkan tabel rejected yang lebih dari 6 bulan
$stmt = $db->prepare("DELETE FROM gps_locations_rejected 
                      WHERE created_at < DATE_SUB(NOW(), INTERVAL 6 MONTH)");
$stmt->execute();
$rejected_deleted = $stmt->rowCount();

echo "[" . date('Y-m-d H:i:s') . "] Cleanup completed. Total deleted: $total_deleted, Rejected deleted: $rejected_deleted\n";