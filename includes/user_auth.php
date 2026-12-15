<?php
// Mulakan session kalau belum
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Jangan bagi browser simpan cache page
// (supaya tekan Back lepas logout tak tunjuk page lama)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Kalau belum login sebagai user, hantar ke page login
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

// ID user yang sedang login (digunakan untuk tapis report)
$current_user_id = (int) $_SESSION['user_id'];