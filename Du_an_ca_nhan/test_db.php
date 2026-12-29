
<?php

require_once 'config.php';

try {
    $pdo = db();

    $stmt = $pdo->query("
        SELECT
            DB_NAME() AS database_name,
            @@SERVERNAME AS server_name
    ");

    $result = $stmt->fetch();

    echo '<h2 style="color:green">Kết nối SQL Server thành công!</h2>';

    echo 'Server: ' . htmlspecialchars($result['server_name']) . '<br>';
    echo 'Database: ' . htmlspecialchars($result['database_name']);

} catch (PDOException $e) {
    echo '<h2 style="color:red">Kết nối thất bại!</h2>';
    echo '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>';
}
