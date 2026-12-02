<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();
if (!Session::has('membership_member_id')) {
    header('Location: membership_login.php');
    exit();
}

$repository = new MembershipRepository(getDbConnection());
$memberId = (int)Session::get('membership_member_id');
if (!$repository->isMemberActive($memberId)) {
    http_response_code(403);
    exit('Unduhan hanya tersedia untuk anggota aktif.');
}
$appId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$app = $appId ? $repository->findApp((int)$appId) : null;
$absolutePath = $app === null ? null : MembershipFiles::absolutePath((string)$app['file_path']);
if ($absolutePath === null) {
    http_response_code(404);
    exit('File aplikasi belum tersedia.');
}
$downloadName = str_replace(["\r", "\n", '"'], '', basename((string)$app['original_name']));
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . addcslashes($downloadName, '\\') . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
header('Content-Length: ' . (string)filesize($absolutePath));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($absolutePath);
