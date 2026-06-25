-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 14 Jun 2026 pada 13.54
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `traccar_tracking`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `device_api_keys`
--

CREATE TABLE `device_api_keys` (
  `id` int(11) NOT NULL,
  `device_id` varchar(100) NOT NULL,
  `device_name` varchar(100) DEFAULT NULL,
  `employee_name` varchar(100) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `api_key` varchar(255) NOT NULL,
  `ip_whitelist` text DEFAULT NULL,
  `last_used` datetime DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `device_api_keys`
--

INSERT INTO `device_api_keys` (`id`, `device_id`, `device_name`, `employee_name`, `department`, `phone_number`, `api_key`, `ip_whitelist`, `last_used`, `is_active`, `created_at`) VALUES
(5, 'KARYAWAN_001', 'HP Samsung', 'Iwan', 'Manajemen', '089665500522', 'e74415c0d2c1d5180cd26ed7e5193400049ce718b705066f5f54865ace969520', NULL, '2026-06-14 18:51:57', 1, '2026-06-13 17:17:55'),
(6, 'KARYAWAN_002', 'Poco', 'Zaki WA', 'Costumer Service', '085113178120', 'de4498990c4b0898dfd709f74f60cf4b7a3c1a89c5f325518bee2a6fa6f3b9cc', NULL, '2026-06-14 18:51:58', 1, '2026-06-13 22:46:51');

-- --------------------------------------------------------

--
-- Struktur dari tabel `geofences`
--

CREATE TABLE `geofences` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL COMMENT 'Nama zona (Rumah, Kantor, dll)',
  `description` text DEFAULT NULL COMMENT 'Deskripsi zona',
  `center_latitude` decimal(10,8) NOT NULL,
  `center_longitude` decimal(11,8) NOT NULL,
  `radius` int(11) DEFAULT 100 COMMENT 'Radius dalam meter',
  `type` enum('circle','polygon','rectangle') DEFAULT 'circle' COMMENT 'Tipe geofence',
  `coordinates` text DEFAULT NULL COMMENT 'Koordinat polygon (JSON format)',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `geofences`
--

INSERT INTO `geofences` (`id`, `name`, `description`, `center_latitude`, `center_longitude`, `radius`, `type`, `coordinates`, `is_active`, `created_at`) VALUES
(1, 'Rumah', 'Lokasi rumah', -7.68789810, 109.05044510, 50, 'circle', NULL, 1, '2026-06-13 15:15:39'),
(2, 'Kantor', 'Lokasi kantor', -7.69000000, 109.05500000, 100, 'circle', NULL, 1, '2026-06-13 15:15:39'),
(3, 'Sekolah', 'Lokasi sekolah', -7.68500000, 109.04800000, 80, 'circle', NULL, 1, '2026-06-13 15:15:39');

-- --------------------------------------------------------

--
-- Struktur dari tabel `geofence_events`
--

CREATE TABLE `geofence_events` (
  `id` bigint(20) NOT NULL,
  `device_id` varchar(100) NOT NULL,
  `geofence_id` int(11) NOT NULL,
  `event_type` enum('enter','exit','inside','outside') NOT NULL COMMENT 'Jenis event',
  `latitude` decimal(10,8) NOT NULL,
  `longitude` decimal(11,8) NOT NULL,
  `event_time` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `gps_locations`
--

CREATE TABLE `gps_locations` (
  `id` bigint(20) NOT NULL,
  `device_id` varchar(100) DEFAULT 'COLOTA' COMMENT 'ID perangkat dari Colota',
  `device_name` varchar(100) DEFAULT NULL COMMENT 'Nama perangkat (opsional)',
  `latitude` decimal(10,8) NOT NULL COMMENT 'Latitude (-90 s/d 90)',
  `longitude` decimal(11,8) NOT NULL COMMENT 'Longitude (-180 s/d 180)',
  `speed` decimal(8,2) DEFAULT 0.00 COMMENT 'Kecepatan (km/h)',
  `bearing` decimal(6,2) DEFAULT 0.00 COMMENT 'Arah mata angin (derajat 0-360)',
  `altitude` decimal(8,2) DEFAULT 0.00 COMMENT 'Ketinggian (meter)',
  `accuracy` int(11) DEFAULT 0 COMMENT 'Akurasi GPS (meter)',
  `provider` varchar(20) DEFAULT 'gps' COMMENT 'Provider GPS (gps/network/fused)',
  `satellites` int(11) DEFAULT 0 COMMENT 'Jumlah satelit (jika ada)',
  `battery_level` int(11) DEFAULT 0 COMMENT 'Battery percentage (0-100)',
  `battery_status` varchar(20) DEFAULT 'Unknown' COMMENT 'Status baterai (Charging/Discharging/Full)',
  `is_charging` tinyint(1) DEFAULT 0 COMMENT 'Sedang dicharge?',
  `network_type` varchar(20) DEFAULT NULL COMMENT 'Tipe jaringan (WIFI/4G/5G)',
  `signal_strength` int(11) DEFAULT NULL COMMENT 'Kekuatan sinyal (0-100)',
  `device_timestamp` datetime NOT NULL COMMENT 'Timestamp dari perangkat (waktu kejadian)',
  `server_timestamp` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Timestamp server saat data diterima',
  `raw_data` text DEFAULT NULL COMMENT 'Data mentah JSON dari Colota'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Tabel penyimpanan data GPS dari Colota';

--
-- Dumping data untuk tabel `gps_locations`
--

INSERT INTO `gps_locations` (`id`, `device_id`, `device_name`, `latitude`, `longitude`, `speed`, `bearing`, `altitude`, `accuracy`, `provider`, `satellites`, `battery_level`, `battery_status`, `is_charging`, `network_type`, `signal_strength`, `device_timestamp`, `server_timestamp`, `raw_data`) VALUES
(3301, 'KARYAWAN_001', NULL, -7.68790380, 109.05047720, 0.00, 0.00, 0.00, 19, 'gps', 0, 0, 'Discharging', 0, NULL, NULL, '2026-06-14 13:50:58', '2026-06-14 11:50:59', '{\"lat\":-7.6879038,\"tst\":1781437858,\"lon\":109.0504772,\"alt\":0,\"vel\":0,\"acc\":19,\"bs\":0,\"batt\":0,\"bear\":0}'),
(3302, 'KARYAWAN_002', NULL, -7.68787530, 109.05053880, 0.00, 0.00, 0.00, 21, 'gps', 0, 0, 'Discharging', 0, NULL, NULL, '2026-06-14 13:51:05', '2026-06-14 11:51:06', '{\"lat\":-7.6878753,\"lon\":109.0505388,\"bs\":0,\"acc\":21,\"vel\":0,\"tst\":1781437865,\"alt\":0,\"batt\":0,\"bear\":0}'),
(3303, 'KARYAWAN_001', NULL, -7.68790620, 109.05047800, 0.00, 0.00, 0.00, 18, 'gps', 0, 0, 'Discharging', 0, NULL, NULL, '2026-06-14 13:51:06', '2026-06-14 11:51:07', '{\"lat\":-7.6879062,\"tst\":1781437866,\"lon\":109.050478,\"alt\":0,\"vel\":0,\"acc\":18,\"bs\":0,\"batt\":0,\"bear\":0}'),
(3304, 'KARYAWAN_001', NULL, -7.68790260, 109.05047860, 0.00, 0.00, 0.00, 19, 'gps', 0, 0, 'Discharging', 0, NULL, NULL, '2026-06-14 13:51:40', '2026-06-14 11:51:40', '{\"lat\":-7.6879026,\"tst\":1781437900,\"lon\":109.0504786,\"alt\":0,\"vel\":0,\"acc\":19,\"bs\":0,\"batt\":0,\"bear\":0}'),
(3305, 'KARYAWAN_002', NULL, -7.68794240, 109.05043360, 0.00, 0.00, 0.00, 3, 'gps', 0, 0, 'Discharging', 0, NULL, NULL, '2026-06-14 13:51:41', '2026-06-14 11:51:41', '{\"lat\":-7.6879424,\"lon\":109.0504336,\"bs\":0,\"acc\":3,\"vel\":0,\"tst\":1781437901,\"alt\":0,\"batt\":0,\"bear\":0}'),
(3306, 'KARYAWAN_001', NULL, -7.68790610, 109.05049100, 0.00, 0.00, 0.00, 19, 'gps', 0, 0, 'Discharging', 0, NULL, NULL, '2026-06-14 13:51:56', '2026-06-14 11:51:57', '{\"lat\":-7.6879061,\"tst\":1781437916,\"lon\":109.050491,\"alt\":0,\"vel\":0,\"acc\":19,\"bs\":0,\"batt\":0,\"bear\":0}'),
(3307, 'KARYAWAN_002', NULL, -7.68794240, 109.05043360, 0.00, 0.00, 0.00, 3, 'gps', 0, 0, 'Discharging', 0, NULL, NULL, '2026-06-14 13:51:57', '2026-06-14 11:51:58', '{\"lat\":-7.6879424,\"lon\":109.0504336,\"bs\":0,\"acc\":3,\"vel\":0,\"tst\":1781437917,\"alt\":0,\"batt\":0,\"bear\":0}');

-- --------------------------------------------------------

--
-- Struktur dari tabel `gps_locations_rejected`
--

CREATE TABLE `gps_locations_rejected` (
  `id` bigint(20) NOT NULL,
  `device_id` varchar(100) DEFAULT NULL,
  `latitude` decimal(10,8) NOT NULL,
  `longitude` decimal(11,8) NOT NULL,
  `speed` decimal(8,2) DEFAULT 0.00,
  `device_timestamp` datetime NOT NULL,
  `raw_data` text DEFAULT NULL,
  `reject_reason` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `operational_hours`
--

CREATE TABLE `operational_hours` (
  `id` int(11) NOT NULL,
  `day_of_week` int(11) NOT NULL COMMENT '0=Senin, 6=Minggu',
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `operational_hours`
--

INSERT INTO `operational_hours` (`id`, `day_of_week`, `start_time`, `end_time`, `is_active`) VALUES
(71, 0, '08:00:00', '17:00:00', 1),
(72, 1, '08:00:00', '17:00:00', 1),
(73, 2, '08:00:00', '17:00:00', 1),
(74, 3, '08:00:00', '17:00:00', 1),
(75, 4, '08:00:00', '17:00:00', 1),
(76, 5, '08:01:00', '19:00:00', 1),
(77, 6, '08:01:00', '19:00:00', 1);

-- --------------------------------------------------------

--
-- Struktur dari tabel `system_settings`
--

CREATE TABLE `system_settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL,
  `setting_type` enum('text','number','boolean','json') DEFAULT 'text',
  `description` text DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `system_settings`
--

INSERT INTO `system_settings` (`id`, `setting_key`, `setting_value`, `setting_type`, `description`, `updated_at`) VALUES
(1, 'offline_timeout_seconds', '300', 'number', 'Batas waktu (detik) device dianggap offline. Default 120 = 2 menit', '2026-06-14 01:14:10'),
(2, 'tracking_interval', '30', 'number', 'Interval kirim data dari HP (detik). Untuk informasi saja.', '2026-06-14 00:03:40'),
(3, 'map_default_lat', '-7.6878878', 'text', 'Default latitude peta', '2026-06-14 00:03:40'),
(4, 'map_default_lng', '109.0504579', 'text', 'Default longitude peta', '2026-06-14 00:03:40'),
(5, 'map_default_zoom', '12', 'number', 'Default zoom level peta', '2026-06-14 10:11:52'),
(6, 'server_url', 'http://192.168.204.195', 'text', 'Base URL server (ganti dengan IP publik atau domain)', '2026-06-14 01:47:52');

-- --------------------------------------------------------

--
-- Struktur dari tabel `trip_summary`
--

CREATE TABLE `trip_summary` (
  `id` bigint(20) NOT NULL,
  `device_id` varchar(100) NOT NULL,
  `trip_start` datetime NOT NULL COMMENT 'Waktu mulai perjalanan',
  `trip_end` datetime NOT NULL COMMENT 'Waktu selesai perjalanan',
  `total_distance` decimal(12,2) DEFAULT 0.00 COMMENT 'Total jarak (meter)',
  `total_duration` int(11) DEFAULT 0 COMMENT 'Total durasi (detik)',
  `max_speed` decimal(8,2) DEFAULT 0.00 COMMENT 'Kecepatan maksimum (km/h)',
  `avg_speed` decimal(8,2) DEFAULT 0.00 COMMENT 'Kecepatan rata-rata (km/h)',
  `start_latitude` decimal(10,8) NOT NULL,
  `start_longitude` decimal(11,8) NOT NULL,
  `end_latitude` decimal(10,8) NOT NULL,
  `end_longitude` decimal(11,8) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `role` enum('admin','manager','viewer') DEFAULT 'viewer',
  `device_ids` text DEFAULT NULL COMMENT 'JSON array of device IDs they can see',
  `last_login` datetime DEFAULT NULL,
  `last_ip` varchar(45) DEFAULT NULL,
  `session_token` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `full_name`, `email`, `role`, `device_ids`, `last_login`, `last_ip`, `session_token`, `is_active`, `created_at`) VALUES
(2, 'admin', '$2y$10$jE1YsNQSkxMIm/nIrwgdBeursXuVqNqpw28oOqQLFytv.H1AQzT/O', 'Administrator', 'admin@tracker.com', 'admin', '', '2026-06-14 17:04:20', '::1', '277fe37c4504aceb8d774074cc17fb831d3f25c6f09671f3cf93c30c4d75a940', 1, '2026-06-13 16:15:00'),
(3, 'user', '$2y$10$FaKqhFFCfYc4.nANWhx1yudfCwlIH0wiys9wlc3kXoVbnh6rJd4D6', 'Restu Timurawan', 'timurawan@yahoo.com', 'viewer', '', '2026-06-14 09:47:04', '192.168.204.195', NULL, 1, '2026-06-14 02:33:08'),
(4, 'manager', '$2y$10$ncArg.e6kiVNuZaddzLsWuL8yrXEVOuctjgrY18CVTJZaKvcs03AO', 'Iwan Manajer', 'manajer@iawan.com', 'manager', '', '2026-06-14 09:57:21', '192.168.204.195', NULL, 1, '2026-06-14 02:48:55');

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_daily_stats`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_daily_stats` (
`device_id` varchar(100)
,`tanggal` date
,`total_points` bigint(21)
,`first_location_time` datetime
,`last_location_time` datetime
,`avg_speed` decimal(12,6)
,`max_speed` decimal(8,2)
,`avg_battery` decimal(14,4)
,`min_battery` int(11)
,`unique_locations` bigint(21)
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_device_status`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_device_status` (
`device_id` varchar(100)
,`latitude` decimal(10,8)
,`longitude` decimal(11,8)
,`speed` decimal(8,2)
,`battery_level` int(11)
,`is_charging` tinyint(1)
,`last_update` datetime
,`seconds_ago` bigint(21)
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_latest_location`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_latest_location` (
`id` bigint(20)
,`device_id` varchar(100)
,`device_name` varchar(100)
,`latitude` decimal(10,8)
,`longitude` decimal(11,8)
,`speed` decimal(8,2)
,`bearing` decimal(6,2)
,`altitude` decimal(8,2)
,`accuracy` int(11)
,`provider` varchar(20)
,`satellites` int(11)
,`battery_level` int(11)
,`battery_status` varchar(20)
,`is_charging` tinyint(1)
,`network_type` varchar(20)
,`signal_strength` int(11)
,`device_timestamp` datetime
,`server_timestamp` timestamp
,`raw_data` text
);

-- --------------------------------------------------------

--
-- Struktur untuk view `v_daily_stats`
--
DROP TABLE IF EXISTS `v_daily_stats`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_daily_stats`  AS SELECT `gps_locations`.`device_id` AS `device_id`, cast(`gps_locations`.`device_timestamp` as date) AS `tanggal`, count(0) AS `total_points`, min(`gps_locations`.`device_timestamp`) AS `first_location_time`, max(`gps_locations`.`device_timestamp`) AS `last_location_time`, avg(`gps_locations`.`speed`) AS `avg_speed`, max(`gps_locations`.`speed`) AS `max_speed`, avg(`gps_locations`.`battery_level`) AS `avg_battery`, min(`gps_locations`.`battery_level`) AS `min_battery`, count(distinct concat(`gps_locations`.`latitude`,`gps_locations`.`longitude`)) AS `unique_locations` FROM `gps_locations` GROUP BY `gps_locations`.`device_id`, cast(`gps_locations`.`device_timestamp` as date) ;

-- --------------------------------------------------------

--
-- Struktur untuk view `v_device_status`
--
DROP TABLE IF EXISTS `v_device_status`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_device_status`  AS SELECT `l1`.`device_id` AS `device_id`, `l1`.`latitude` AS `latitude`, `l1`.`longitude` AS `longitude`, `l1`.`speed` AS `speed`, `l1`.`battery_level` AS `battery_level`, `l1`.`is_charging` AS `is_charging`, `l1`.`device_timestamp` AS `last_update`, timestampdiff(SECOND,`l1`.`device_timestamp`,current_timestamp()) AS `seconds_ago` FROM (`gps_locations` `l1` join (select `gps_locations`.`device_id` AS `device_id`,max(`gps_locations`.`device_timestamp`) AS `max_time` from `gps_locations` group by `gps_locations`.`device_id`) `l2` on(`l1`.`device_id` = `l2`.`device_id` and `l1`.`device_timestamp` = `l2`.`max_time`)) ;

-- --------------------------------------------------------

--
-- Struktur untuk view `v_latest_location`
--
DROP TABLE IF EXISTS `v_latest_location`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_latest_location`  AS SELECT `l1`.`id` AS `id`, `l1`.`device_id` AS `device_id`, `l1`.`device_name` AS `device_name`, `l1`.`latitude` AS `latitude`, `l1`.`longitude` AS `longitude`, `l1`.`speed` AS `speed`, `l1`.`bearing` AS `bearing`, `l1`.`altitude` AS `altitude`, `l1`.`accuracy` AS `accuracy`, `l1`.`provider` AS `provider`, `l1`.`satellites` AS `satellites`, `l1`.`battery_level` AS `battery_level`, `l1`.`battery_status` AS `battery_status`, `l1`.`is_charging` AS `is_charging`, `l1`.`network_type` AS `network_type`, `l1`.`signal_strength` AS `signal_strength`, `l1`.`device_timestamp` AS `device_timestamp`, `l1`.`server_timestamp` AS `server_timestamp`, `l1`.`raw_data` AS `raw_data` FROM (`gps_locations` `l1` join (select `gps_locations`.`device_id` AS `device_id`,max(`gps_locations`.`device_timestamp`) AS `max_timestamp` from `gps_locations` group by `gps_locations`.`device_id`) `l2` on(`l1`.`device_id` = `l2`.`device_id` and `l1`.`device_timestamp` = `l2`.`max_timestamp`)) ORDER BY `l1`.`device_timestamp` DESC ;

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `device_api_keys`
--
ALTER TABLE `device_api_keys`
  ADD PRIMARY KEY (`id`),
  ADD KEY `device_id` (`device_id`);

--
-- Indeks untuk tabel `geofences`
--
ALTER TABLE `geofences`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_is_active` (`is_active`);

--
-- Indeks untuk tabel `geofence_events`
--
ALTER TABLE `geofence_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_device_id` (`device_id`),
  ADD KEY `idx_geofence_id` (`geofence_id`),
  ADD KEY `idx_event_time` (`event_time`),
  ADD KEY `idx_event_type` (`event_type`);

--
-- Indeks untuk tabel `gps_locations`
--
ALTER TABLE `gps_locations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_device_id` (`device_id`),
  ADD KEY `idx_device_timestamp` (`device_timestamp`),
  ADD KEY `idx_latitude` (`latitude`),
  ADD KEY `idx_longitude` (`longitude`),
  ADD KEY `idx_server_timestamp` (`server_timestamp`),
  ADD KEY `idx_battery` (`battery_level`),
  ADD KEY `idx_device_time` (`device_id`,`device_timestamp`),
  ADD KEY `idx_lat_lon` (`latitude`,`longitude`),
  ADD KEY `idx_device_time_speed` (`device_id`,`device_timestamp`,`speed`),
  ADD KEY `idx_battery_time` (`battery_level`,`device_timestamp`);

--
-- Indeks untuk tabel `gps_locations_rejected`
--
ALTER TABLE `gps_locations_rejected`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_device_id` (`device_id`),
  ADD KEY `idx_device_timestamp` (`device_timestamp`);

--
-- Indeks untuk tabel `operational_hours`
--
ALTER TABLE `operational_hours`
  ADD PRIMARY KEY (`id`);

--
-- Indeks untuk tabel `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indeks untuk tabel `trip_summary`
--
ALTER TABLE `trip_summary`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_device_id` (`device_id`),
  ADD KEY `idx_trip_start` (`trip_start`),
  ADD KEY `idx_trip_end` (`trip_end`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `device_api_keys`
--
ALTER TABLE `device_api_keys`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT untuk tabel `geofences`
--
ALTER TABLE `geofences`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT untuk tabel `geofence_events`
--
ALTER TABLE `geofence_events`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `gps_locations`
--
ALTER TABLE `gps_locations`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3308;

--
-- AUTO_INCREMENT untuk tabel `gps_locations_rejected`
--
ALTER TABLE `gps_locations_rejected`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=74;

--
-- AUTO_INCREMENT untuk tabel `operational_hours`
--
ALTER TABLE `operational_hours`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=78;

--
-- AUTO_INCREMENT untuk tabel `system_settings`
--
ALTER TABLE `system_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT untuk tabel `trip_summary`
--
ALTER TABLE `trip_summary`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `geofence_events`
--
ALTER TABLE `geofence_events`
  ADD CONSTRAINT `geofence_events_ibfk_1` FOREIGN KEY (`geofence_id`) REFERENCES `geofences` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
