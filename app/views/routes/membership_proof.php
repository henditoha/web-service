<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);

$paymentId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$paymentId) {
    http_response_code(400);
    exit('Permintaan tidak valid.');
}
$proofPath = (new MembershipRepository(getDbConnection()))->findProofPath((int)$paymentId);
$absolutePath = $proofPath === null ? null : MembershipFiles::absolutePath($proofPath);
if ($absolutePath === null) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($absolutePath);
if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
    http_response_code(415);
    exit('Format file tidak didukung.');
}
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="bukti-pembayaran"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . (string)filesize($absolutePath));
readfile($absolutePath);
