<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/session.php';

$database = new Database();
$db = $database->getConnection();
$auth = new Auth($db);

$auth->logout();
header('Location: /login.php');
exit();
?>