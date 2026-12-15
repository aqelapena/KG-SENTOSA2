<?php
require __DIR__ . '/../includes/user_auth.php';
require_once __DIR__ . '/../config/database.php';

if (!isset($_GET['id']) || !ctype_digit((string)$_GET['id'])) {
    exit('Invalid request!');
}

$id = (int) $_GET['id'];

$stmt = $conn->prepare("DELETE FROM issues WHERE id = ? AND user_id = ?");
$stmt->bind_param("ii", $id, $current_user_id);
$stmt->execute();
$stmt->close();
$conn->close();

header("Location: issues.php");
exit;