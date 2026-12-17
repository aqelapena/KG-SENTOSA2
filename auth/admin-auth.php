<?php
session_start();
require_once __DIR__ . '/../config/database.php'; // Include database connection

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ================= SIGNUP =================
    if (isset($_POST['action']) && $_POST['action'] === 'signup') {
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($username) || empty($email) || empty($password)) {
            echo "<script>alert('All fields are required!'); window.location.href = 'admin-login.php';</script>";
            exit;
        }

        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $sql  = "INSERT INTO myadmin (username, email, password) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $username, $email, $hashed_password);

        try {
            $stmt->execute();
            echo "<script>alert('Signup successful!'); window.location.href = 'admin-login.php';</script>";
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() == 1062) { // 1062 = duplicate entry
                echo "<script>alert('Username or email already exists.'); window.location.href = 'admin-login.php';</script>";
            } else {
                echo "<script>alert('Signup failed. Please try again.'); window.location.href = 'admin-login.php';</script>";
            }
        }
        $stmt->close();
        exit;
    }

    // ================= LOGIN =================
    elseif (isset($_POST['action']) && $_POST['action'] === 'login') {
        $email    = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($email) || empty($password)) {
            echo "<script>alert('All fields are required!'); window.location.href = 'admin-login.php';</script>";
            exit;
        }

        $sql  = "SELECT * FROM myadmin WHERE email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);

        try {
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();
                if (password_verify($password, $user['password'])) {
                    session_regenerate_id(true);
                    $_SESSION = [];
                    $_SESSION['admin_id'] = (int)$user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['email']    = $user['email'];
                    echo "<script>alert('Login successful!'); window.location.href = '../admin/dashboard.php';</script>";
                } else {
                    echo "<script>alert('Invalid password.'); window.location.href = 'admin-login.php';</script>";
                }
            } else {
                echo "<script>alert('User not found.'); window.location.href = 'admin-login.php';</script>";
            }
        } catch (mysqli_sql_exception $e) {
            echo "<script>alert('Login failed. Please try again.'); window.location.href = 'admin-login.php';</script>";
        }
        $stmt->close();
        exit;
    }
}

// Kalau buka auth.php terus tanpa POST, hantar balik ke page login
header("Location: admin-login.php");
exit;
?>
