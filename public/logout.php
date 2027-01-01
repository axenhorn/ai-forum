<?php
require __DIR__ . '/../src/bootstrap.php';
$user = current_user();
if ($user) {
    log_activity($user['email'], 'Loggade ut');
}
forget_device();
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
header('Location: login.php');
exit;
