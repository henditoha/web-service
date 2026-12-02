<?php

declare(strict_types=1);

$root = dirname(__DIR__);
define('APP_ROOT', $root);

require_once $root . '/app/Env.php';
require_once $root . '/app/Validator.php';
require_once $root . '/app/Formatters.php';
require_once $root . '/app/Csrf.php';
require_once $root . '/app/router.php';
require_once $root . '/app/Upload.php';
require_once $root . '/app/services/PrivateFiles.php';
require_once $root . '/app/services/HtmlSanitizer.php';
foreach ([
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_NAME' => 'test',
    'DB_USER' => 'test',
    'DB_PASS' => '',
    'USER_API' => 'test',
    'PASSWORD_API' => 'test',
    'APP_ENCRYPTION_KEY' => 'unit-test-key',
    'SMTP_HOST' => 'localhost',
    'SMTP_PORT' => '25',
    'SMTP_USER' => 'test',
    'SMTP_PASS' => 'test',
    'SMTP_FROM' => 'test@example.com',
    'SMTP_NAME' => 'Test',
] as $name => $value) {
    putenv($name . '=' . $value);
}
require_once $root . '/app/config.php';

$failed = 0;

function test(string $name, bool $condition): void
{
    global $failed;

    if (!$condition) {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name}\n");
        return;
    }

    fwrite(STDOUT, "[PASS] {$name}\n");
}

test('NIK harus 16 digit', Validator::nik('3201234567890123'));
test('NIK menolak nilai pendek', !Validator::nik('320123'));
test('Email valid diterima', Validator::email('peserta@example.com'));
test('Email invalid ditolak', !Validator::email('bukan-email'));
test('Password kuat memenuhi panjang dan karakter', Validator::strongPassword('Pass@123'));
test('Password lemah ditolak', !Validator::strongPassword('password8'));
test('Password tanpa huruf kapital ditolak', !Validator::strongPassword('pass@123'));
test('Password tanpa huruf kecil ditolak', !Validator::strongPassword('PASSWORD@8'));
test('Password tanpa karakter khusus ditolak', !Validator::strongPassword('Password8'));
test('Password terlalu pendek ditolak', !Validator::strongPassword('Aa@1234'));
test('Password dengan panjang tidak terbatas ditolak', !Validator::strongPassword(str_repeat('A', 130) . 'a@'));
test('WhatsApp valid diterima', Validator::whatsapp('081234567890'));
test('WhatsApp invalid ditolak', !Validator::whatsapp('abc'));
test('Text wajib tidak boleh kosong', !Validator::requiredText('   ', 255));
test('Tanggal ISO valid diterima', Validator::date('2026-11-25'));
test('Tanggal kalender invalid ditolak', !Validator::date('2026-02-30'));
test(
    'Tanggal Indonesia memakai nama hari dan bulan lokal',
    AppFormatters::indonesianDate('2026-12-02', true) === 'Rabu, 02 Desember 2026'
);
test(
    'Nomor WhatsApp lokal dikonversi ke kode negara',
    AppFormatters::whatsappNumber('0812-3456-7890') === '6281234567890'
);
test('Jam valid diterima', Validator::time('23:59'));
test('Jam di luar rentang ditolak', !Validator::time('24:00'));
test('Tautan anchor internal diterima', Validator::productLink('#solusi') === '#solusi');
test('Tautan HTTPS diterima', Validator::productLink('https://example.com') === 'https://example.com');
test('Skema javascript ditolak', Validator::productLink('javascript:alert(1)') === null);
test('Integer valid dikonversi', Validator::integer('12', 0) === 12);
test('Integer invalid ditolak', Validator::integer('abc', 0) === null);

$_SESSION = [];
$token = Csrf::token();
test('CSRF token valid diterima', Csrf::validate($token));
test('CSRF token tidak valid ditolak', !Csrf::validate('invalid'));
test('CSRF token dengan input array ditolak', !Csrf::validate(['invalid']));
test(
    'Upload menolak data file yang tidak valid',
    Upload::save(['error' => UPLOAD_ERR_NO_FILE], $root . '/uploads/test') === [
        'ok' => false,
        'error' => 'File gagal diunggah.',
    ]
);
test(
    'Penghapusan upload menolak path di luar uploads',
    !Upload::deleteStored('../config.php', $root . '/uploads')
);
test(
    'Bukti transaksi hanya boleh diakses melalui lokasi terkelola',
    PrivateFiles::absolutePath('uploads/bukti_peserta/../../config.php') === null
);
test('Preview mengenali bukti WebP', PrivateFiles::isImage('storage/private/event-proofs/bukti.webp'));
test('Preview tidak memperlakukan PDF sebagai gambar', !PrivateFiles::isImage('storage/private/event-proofs/bukti.pdf'));
$sanitizedHtml = HtmlSanitizer::sanitize(
    '<p>Aman</p><script>alert(1)</script><a href="javascript:alert(1)">tautan</a>'
);
test(
    'Konten artikel menghapus script dan skema URL berbahaya',
    strpos($sanitizedHtml, 'Aman') !== false
        && strpos($sanitizedHtml, '<script') === false
        && strpos($sanitizedHtml, 'javascript:') === false
);
$encryptedId = encryptId(123);
test('ID terenkripsi dapat dibuka kembali', decryptId($encryptedId) === 123);
$tamperedId = 'v2.' . (substr($encryptedId, 3, 1) === 'A' ? 'B' : 'A') . substr($encryptedId, 4);
test('Token ID yang dimodifikasi ditolak', decryptId($tamperedId) === null);
$legacyIv = random_bytes(openssl_cipher_iv_length('AES-256-CBC'));
$legacyCiphertext = openssl_encrypt(
    '123',
    'AES-256-CBC',
    hash('sha256', APP_ENCRYPTION_KEY, true),
    OPENSSL_RAW_DATA,
    $legacyIv
);
$legacyToken = rtrim(strtr(base64_encode($legacyIv . $legacyCiphertext), '+/', '-_'), '=');
test('Token CBC lama ditolak untuk data privat', decryptId($legacyToken) === null);
test('Token CBC lama tetap kompatibel hanya untuk konten publik', decryptId($legacyToken, true) === 123);

$routeCalled = false;
$router = new Router();
$router->get('/health', static function () use (&$routeCalled): void {
    $routeCalled = true;
});
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/health';
ob_start();
$router->dispatch();
ob_end_clean();
test('Router memanggil handler untuk route terdaftar', $routeCalled);

exit($failed > 0 ? 1 : 0);
