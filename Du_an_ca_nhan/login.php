
<?php
require_once 'config.php';

if (!empty($_SESSION['user'])) {
    redirect();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    // Truy vấn theo cú pháp SQL Server
    $stmt = db()->prepare("
        SELECT TOP (1) *
        FROM users
        WHERE username = ? AND status = 1
    ");

    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'user_id' => $user['user_id'],
            'username' => $user['username'],
            'full_name' => $user['full_name'],
            'role' => $user['role']
        ];

        log_action('Đăng nhập', 'Đăng nhập hệ thống');

        redirect();
    }

    $error = 'Tên đăng nhập hoặc mật khẩu không chính xác.';
}
?>

<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập - Quản lý kho</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/style.css" rel="stylesheet">
</head>

<body class="login-bg">

<div class="login-card">

    <div class="text-center mb-4">
        <div class="brand-icon mx-auto mb-3">WH</div>
        <h3 class="fw-bold">QUẢN LÝ KHO HÀNG</h3>
        <p class="text-secondary">Khoa Công nghệ Thông tin</p>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger">
            <?= e($error) ?>
        </div>
    <?php endif; ?>

    <form method="post">

        <input
            type="hidden"
            name="_csrf"
            value="<?= e(csrf_token()) ?>"
        >

        <div class="mb-3">
            <label class="form-label">Tên đăng nhập</label>
            <input
                class="form-control form-control-lg"
                name="username"
                required
                autofocus
            >
        </div>

        <div class="mb-4">
            <label class="form-label">Mật khẩu</label>
            <input
                class="form-control form-control-lg"
                type="password"
                name="password"
                required
            >
        </div>

        <button class="btn btn-primary btn-lg w-100">
            Đăng nhập
        </button>

    </form>

    <div class="small text-secondary mt-4 text-center">
        Tài khoản mẫu: <b>admin</b> / <b>password</b>
    </div>

</div>

</body>
</html>
