<?php
require_once 'config.php';
if (!empty($_SESSION['user'])) log_action('Đăng xuất','Đăng xuất hệ thống');
$_SESSION=[];
session_destroy();
header('Location: login.php');
exit;
