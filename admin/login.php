<?php
session_start();
include("connection.php");

if (isset($_POST["login"])) {
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $role = trim($_POST["role"] ?? "");

    $stmt = $conn->prepare("SELECT userid, username, password, role FROM users WHERE username = ? AND LOWER(role) = LOWER(?) LIMIT 1");
    $stmt->bind_param("ss", $username, $role);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $passwordMatches = false;
    if ($row) {
        $stored = (string) $row['password'];
        $passwordMatches = password_verify($password, $stored) || hash_equals($stored, $password);
    }

    if ($row && $passwordMatches) {
        session_regenerate_id(true);
        $roleKey = strtolower($row['role']);

        if ($roleKey === 'customer') {
            $_SESSION["username"] = $row['username'];
            $_SESSION["customer_id"] = (int) $row['userid'];
            header("Location: ../user/index.php");
            exit();
        } elseif ($roleKey === 'admin') {
            $_SESSION["adminname"] = $row['username'];
            $_SESSION["admin_id"] = (int) $row['userid'];
            header("Location: ../admin/admin.php");
            exit();
        } elseif ($roleKey === 'seller') {
            $_SESSION["username"] = $row['username'];
            $_SESSION["seller_id"] = (int) $row['userid'];
            header("Location: ../seller/seller_dashboard.php");
            exit();
        }
    }

    echo '<script>
        alert("Login failed. Please check your username, password, and role.");
        window.location.href = "signin_up.php";
    </script>';
    exit();
} else {
    header("Location: signin_up.php");
    exit();
}
?>

