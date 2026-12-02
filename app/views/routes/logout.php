<?php
// logout.php

require_once APP_ROOT . '/config.php';
Session::start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Metode permintaan tidak diizinkan.');
}
if (!Csrf::validateRequest()) {
    http_response_code(403);
    exit('Permintaan logout tidak valid.');
}

// Hapus semua data sesi
$_SESSION = [];

// Hapus cookie sesi jika ada
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $params['path'],
        'domain' => $params['domain'],
        'secure' => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'] ?? 'Lax',
    ]);
}

// Hancurkan sesi secara sistem
session_destroy();

// Redirect ke halaman login
header("Location: login.php");
exit();
