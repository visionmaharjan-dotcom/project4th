<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/connection.php';

if (!isset($_SESSION['admin_id']) || !isset($_SESSION['adminname'])) {
    header('Location: signin_up.php');
    exit();
}

$admin_id = (int) $_SESSION['admin_id'];

$stmtAdmin = $conn->prepare('SELECT userid, username, role, firstname, lastname FROM users WHERE userid = ? LIMIT 1');
if (!$stmtAdmin) {
    die('Database error: ' . $conn->error);
}
$stmtAdmin->bind_param('i', $admin_id);
$stmtAdmin->execute();
$adminUser = $stmtAdmin->get_result()->fetch_assoc();
$stmtAdmin->close();

if (!$adminUser || strtolower($adminUser['role']) !== 'admin') {
    $_SESSION = [];
    session_destroy();
    header('Location: signin_up.php');
    exit();
}

$admin_username = $adminUser['username'];

function admin_h($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function admin_csrf_token(): string
{
    if (empty($_SESSION['admin_csrf_token'])) {
        $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf_token'];
}

function admin_verify_csrf(): bool
{
    $posted = $_POST['csrf_token'] ?? '';
    return isset($_SESSION['admin_csrf_token']) && is_string($posted) && hash_equals($_SESSION['admin_csrf_token'], $posted);
}

function admin_set_flash(string $type, string $message): void
{
    $_SESSION['admin_flash'] = ['type' => $type, 'message' => $message];
}

function admin_get_flash(): ?array
{
    if (empty($_SESSION['admin_flash'])) {
        return null;
    }
    $flash = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
    return $flash;
}

function admin_table_exists(mysqli $conn, string $table): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $exists;
}

function admin_column_exists(mysqli $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1');
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $exists = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $exists;
}

$hasCategoriesTable = admin_table_exists($conn, 'categories');
$hasProductCategoryCol = admin_column_exists($conn, 'product', 'category_id');
$hasProductStatusCol = admin_column_exists($conn, 'product', 'status');
$adminSchemaReady = $hasCategoriesTable && $hasProductCategoryCol && $hasProductStatusCol;
?>
