<?php
// Copy this file to config/database.php and update with your local credentials.

$db_host = 'localhost';
$db_user = 'root';
$db_pass = 'root';
$db_name = 'kg_sentosa';

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error);
}

$conn->set_charset('utf8mb4');
