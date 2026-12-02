<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

$participants = new ParticipantRepository(getDbConnection());
$expiredProofs = $participants->findExpiredProofs();
$cleared = 0;

foreach ($expiredProofs as $proof) {
    $path = $proof['bukti_transfer'] ?? null;
    if (is_string($path) && $path !== '' && !PrivateFiles::delete($path)) {
        error_log('Gagal menghapus bukti transaksi kedaluwarsa untuk ID peserta ' . (int)$proof['id']);
    }

    $participants->clearProof((int)$proof['id']);
    $cleared++;
}

fwrite(STDOUT, "Bukti transaksi kedaluwarsa dibersihkan: {$cleared}\n");
