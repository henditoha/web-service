<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();

$type = filter_input(INPUT_GET, 'type', FILTER_UNSAFE_RAW);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$role = (string)Session::get('role', '');
$isStaff = in_array($role, ['admin', 'staff'], true);

if (!$id || $id < 1) {
    http_response_code(404);
    exit;
}

$proofPath = null;
if ($type === 'participant' && $isStaff) {
    $proofPath = (new ParticipantRepository(getDbConnection()))->findProofPath($id);
} elseif ($type === 'payout') {
    $payout = (new CommissionRepository(getDbConnection()))->findPayoutProof($id);
    $isOwner = is_array($payout)
        && (int)Session::get('affiliator_id', 0) === (int)$payout['id_affiliator'];
    if ($isStaff || $isOwner) {
        $proofPath = is_array($payout) ? $payout['bukti_transfer'] : null;
    }
}

if (!is_string($proofPath) || ($absolutePath = PrivateFiles::absolutePath($proofPath)) === null) {
    http_response_code(404);
    exit;
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($absolutePath);
$allowedMimes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'application/pdf' => 'pdf',
];
if (!is_string($mime) || !isset($allowedMimes[$mime])) {
    http_response_code(415);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="proof.' . $allowedMimes[$mime] . '"');
header('Content-Length: ' . (string)filesize($absolutePath));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($absolutePath);
