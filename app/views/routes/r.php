<?php
// r.php (File Tracker Referral)

require_once APP_ROOT . '/config.php';

// Ambil kode referral dari URL parameter 'c'
$kode = filter_input(INPUT_GET, 'c', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

if (!empty($kode)) {
    try {
        $pdo = getDbConnection();
        
        if ((new AffiliateRepository($pdo))->incrementReferralClicks($kode)) {
            // Jika valid, tambahkan angka total_klik + 1
            // Tanamkan Cookie di browser pengunjung (Berlaku selama 30 Hari)
            // Penting agar saat mereka mendaftar/membeli besoknya, afiliator tetap dapat komisi
            $cookieDuration = time() + (86400 * 30);
            setcookie('referral_aktif', $kode, [
                'expires' => $cookieDuration,
                'path' => '/',
                'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    } catch (PDOException $e) {
        // Log error secara diam-diam agar pengunjung tidak melihat pesan error database
        error_log("Kesalahan pada tracking r.php: " . $e->getMessage());
    }
}

// Apapun yang terjadi, arahkan kembali ke halaman utama
header("Location: index.php");
exit;
