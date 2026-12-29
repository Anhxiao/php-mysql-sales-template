<?php
session_start();

// ========================================
// KẾT NỐI SQL SERVER
// ========================================

const DB_SERVER = 'LAPTOP-ABSG9LHO\MAY1';
const DB_NAME = 'warehouse_management';

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'sqlsrv:Server=' . DB_SERVER
            . ';Database=' . DB_NAME
            . ';Encrypt=1;TrustServerCertificate=1';

        $pdo = new PDO($dsn, '', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    return $pdo;
}

// ========================================
// CÁC HÀM HỖ TRỢ
// ========================================

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url = 'index.php'): void
{
    header('Location: ' . $url);
    exit;
}

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function require_login(): void
{
    if (empty($_SESSION['user'])) {
        redirect('login.php');
    }
}

function current_user(): array
{
    return $_SESSION['user'] ?? [];
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'ADMIN';
}

function require_admin(): void
{
    if (!is_admin()) {
        http_response_code(403);
        exit('Bạn không có quyền thực hiện chức năng này.');
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    if (
        $_SERVER['REQUEST_METHOD'] === 'POST'
        && !hash_equals(csrf_token(), $_POST['_csrf'] ?? '')
    ) {
        http_response_code(419);
        exit('Phiên biểu mẫu không hợp lệ. Vui lòng tải lại trang.');
    }
}

function log_action(string $action, string $detail = ''): void
{
    if (!empty($_SESSION['user']['user_id'])) {
        $sql = 'INSERT INTO activity_logs (user_id, action, detail)
                VALUES (?, ?, ?)';

        $stmt = db()->prepare($sql);

        $stmt->execute([
            $_SESSION['user']['user_id'],
            $action,
            $detail
        ]);
    }
}

function money($n): string
{
    return number_format((float)$n, 0, ',', '.') . ' đ';
}

function page_title(string $key): string
{
    $names = [
        'dashboard' => 'Tổng quan',
        'categories' => 'Danh mục',
        'products' => 'Sản phẩm',
        'suppliers' => 'Nhà cung cấp',
        'customers' => 'Khách hàng',
        'warehouses' => 'Kho hàng',
        'receipts' => 'Phiếu nhập',
        'issues' => 'Phiếu xuất',
        'inventory' => 'Tồn kho',
        'stocktake' => 'Kiểm kê',
        'logs' => 'Nhật ký'
    ];

    return $names[$key] ?? 'Quản lý kho';
}
