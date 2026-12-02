<?php

declare(strict_types=1);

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
Session::remove('membership_member_id');
Session::regenerate();
header('Location: membership_login.php');
exit();
