<?php
/**
 * KEYGEN FRONTEND PORTAL - HPII BANTEN
 * Format: Beautiful Interactive Web Form (Strict Direct URL Multi-Event Mode)
 * URL yang diharapkan: https://hpiibanten.org/keygen.php/[kode_acara]/[no_whatsapp_atau_email]
 */
// SAMAKAN TIMEZONE DENGAN WIB AGAR OUTPUT SAMA DENGAN PYTHON LOKAL
date_default_timezone_set('Asia/Jakarta');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
// ==============================================================================
// FUNGSI MASKING UNTUK MELINDUNGI PRIVASI DATA PESERTA (GDPR / UU PDP)
// ==============================================================================
/**
 * Memask nomor HP / WhatsApp agar aman ditampilkan ke publik.
 * Contoh: 081286536909 -> 0812******09
 */
function mask_whatsapp($number) {
    if (empty($number)) return '-';
    $number = trim($number);
    $len = strlen($number);
    if ($len <= 7) {
        return str_repeat('*', $len);
    }
    // Tampilkan 4 digit pertama, sensor tengahnya, sisakan 2 digit terakhir
    return substr($number, 0, 4) . str_repeat('*', $len - 6) . substr($number, -2);
}
/**
 * Memask NIK / Nomor KTP (16 Digit) agar aman.
 * Contoh: 3201234567890123 -> 320123******0123
 */
function mask_nik($nik) {
    if (empty($nik)) return '-';
    $nik = trim($nik);
    $len = strlen($nik);
    if ($len <= 10) {
        return str_repeat('*', $len);
    }
    // Tampilkan 6 digit pertama (kode wilayah), sensor tengah, sisakan 4 digit terakhir
    return substr($nik, 0, 6) . str_repeat('*', $len - 10) . substr($nik, -4);
}
// 1. Memuat bootstrap dan koneksi database terpusat
require_once APP_ROOT . '/config.php';
Session::start();
Csrf::token();
try {
    $keygenRepository = new KeygenRepository(getDbConnection());
} catch (Throwable $exception) {
    error_log('Koneksi database keygen gagal: ' . $exception->getMessage());
    http_response_code(500);
    exit("
    <div style='background:#0b132b; color:#fff; font-family:sans-serif; text-align:center; padding:50px; min-height:100vh; display:flex; align-items:center; justify-content:center; flex-direction:column;'>
        <h2 style='color:#ff6b6b;'>Koneksi Database Gagal</h2>
        <p style='color:#ccc;'>Sistem sedang dalam pemeliharaan berkala. Silakan coba beberapa saat lagi.</p>
    </div>
    ");
}
// 3. AMBIL PARAMETER KODE ACARA & PENGANAL PESERTA DARI URL
$parameter_kode = '';
$parameter_user = '';
if (isset($_SERVER['PATH_INFO'])) {
    $parts = explode('/', trim($_SERVER['PATH_INFO'], '/'));
    if (count($parts) >= 2) {
        $parameter_kode = trim($parts[0]);
        $parameter_user = trim($parts[1]);
    }
}
// Fallback untuk Query Parameter GET standar (misal: keygen.php?kode=KRED01&param=081286536909)
if (empty($parameter_kode) && isset($_GET['kode'])) {
    $parameter_kode = trim($_GET['kode']);
}
if (empty($parameter_user) && isset($_GET['param'])) {
    $parameter_user = trim($_GET['param']);
}
$peserta = null;
$keygen_config = null;
$error_message = '';
$success_license = '';
$duration_code = '100D';
$duration_label = '100 Hari (Akses Kelas Standar)';
// 4. VALIDASI PESERTA & KONFIGURASI KEYGEN BERDASARKAN MULTI-ACARA
if (!empty($parameter_kode) && !empty($parameter_user)) {
    $lookupIdentity = strtolower($parameter_kode . ':' . $parameter_user);
    if (LoginRateLimiter::isBlocked('keygen-lookup', $lookupIdentity)) {
        $error_message = 'Terlalu banyak percobaan verifikasi. Silakan tunggu 15 menit.';
    } else {
        try {
            $peserta = $keygenRepository->findPaidParticipant($parameter_user, $parameter_kode);
            if (!$peserta) {
                LoginRateLimiter::recordFailure('keygen-lookup', $lookupIdentity);
                $error_message = "Akses ditolak. Kode acara atau identitas WhatsApp/Email tidak sesuai, atau pembayaran belum lunas.";
            } else {
                LoginRateLimiter::clear('keygen-lookup', $lookupIdentity);
                // Ambil konfigurasi salt dan durasi lisensi khusus acara ini di tb_keygen
                $keygen_config = $keygenRepository->findEventConfiguration((int)$peserta['id_acara']);
                if (!$keygen_config) {
                    $error_message = "Sistem belum mendeteksi konfigurasi kunci lisensi (salt) untuk Acara ini. Hubungi Administrator.";
                }
            }
        } catch (PDOException $e) {
            error_log('Query keygen gagal: ' . $e->getMessage());
            $error_message = "Terjadi gangguan sistem. Silakan coba beberapa saat lagi.";
        }
    }
} else {
    $error_message = "Akses Ditolak. Parameter URL tidak lengkap.";
}
// 5. PROSES GENERASI KUNCI LISENSI & LOG KE tb_keygen_peserta
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validateRequest()) {
        $error_message = 'Sesi tidak valid. Muat ulang halaman dan coba kembali.';
    } elseif ($peserta && $keygen_config) {
        if (LoginRateLimiter::isBlocked('keygen', (string)$peserta['id'])) {
            $error_message = 'Terlalu banyak permintaan pembuatan lisensi. Silakan tunggu 15 menit.';
        } else {
            LoginRateLimiter::recordAttempt('keygen', (string)$peserta['id']);
            $rawHardwareId = $_POST['hw_id'] ?? null;
            $hw_id = is_string($rawHardwareId) ? strtoupper(trim($rawHardwareId)) : '';
        }

        if ($error_message !== '') {
            // A rate-limit message is already set.
        } elseif (preg_match('/\A[A-Z0-9._:-]{8,128}\z/', $hw_id) !== 1) {
            $error_message = 'Hardware ID harus berisi 8–128 karakter: huruf, angka, titik, garis bawah, titik dua, atau tanda hubung.';
        } else {
        // Membaca jenis durasi presisi dari tabel tb_keygen
        $dur_type = strtolower(trim($keygen_config['duration_type']));
        $days = 100;
        if ($dur_type === '1_tahun') {
            $days = 365;
            $duration_code = '1Y';
            $duration_label = "1 Tahun (Akses Premium)";
        } elseif ($dur_type === 'lifetime') {
            $duration_code = 'Lifetime';
            $duration_label = "Lifetime (Akses Permanen)";
        } else {
            $days = 100;
            $duration_code = '100D';
            $duration_label = "100 Hari (Akses Kelas Standar)";
        }
        // Kalkulasi tanggal kedaluwarsa
        if ($duration_code === 'Lifetime') {
            $expiry_str = "99991231";
        } else {
            $expiry_date = new DateTime();
            $expiry_date->modify("+$days days");
            $expiry_str = $expiry_date->format('Ymd');
        }
        // Jalankan kalkulasi Hash SHA256 lisensi
        $raw_string = "{$hw_id}_{$expiry_str}_{$keygen_config['salt']}";
        $license_hash = strtoupper(hash('sha256', $raw_string));
        $success_license = "{$expiry_str}-{$license_hash}";
        // Simpan log transaksi ke tb_keygen_peserta
        try {
            $keygenRepository->logGeneratedLicense([
                'event_id' => $peserta['id_acara'],
                'event_code' => $parameter_kode,
                'phone' => $peserta['no_whatsapp'],
                'email' => $peserta['email'],
                'machine_id' => $hw_id,
                'license_key' => $success_license,
                'duration' => $duration_code,
            ]);
        } catch (PDOException $e) {
            error_log('Gagal mencatat lisensi keygen: ' . $e->getMessage());
            $success_license = '';
            $error_message = 'Lisensi gagal disimpan. Silakan coba kembali.';
        }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aktivasi Mandiri Lisensi | HPII Banten</title>
    
    <!-- Google Fonts & Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        :root {
            --primary-bg: #070b19;
            --secondary-bg: #0f172a;
            --accent-color: #38bdf8;
            --accent-glow: rgba(56, 189, 248, 0.4);
            --card-bg: rgba(15, 23, 42, 0.6);
        }
        body {
            font-family: 'Outfit', sans-serif;
            background-color: var(--primary-bg);
            background-image: radial-gradient(circle at 10% 20%, rgba(14, 116, 144, 0.2) 0%, transparent 40%),
                              radial-gradient(circle at 90% 80%, rgba(30, 41, 59, 0.4) 0%, transparent 50%);
            color: #ffffff;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow-x: hidden;
            position: relative;
            padding: 40px 20px;
        }
        .orb {
            position: absolute;
            width: 300px;
            height: 300px;
            border-radius: 50%;
            filter: blur(80px);
            z-index: 0;
            opacity: 0.5;
        }
        .orb-1 { background: #0ea5e9; top: -50px; left: -50px; }
        .orb-2 { background: #6366f1; bottom: -50px; right: -50px; }
        .glass-card {
            background: var(--card-bg);
            backdrop-filter: blur(25px);
            -webkit-backdrop-filter: blur(25px);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 28px;
            padding: 45px 40px;
            width: 100%;
            max-width: 540px;
            box-shadow: 0 30px 60px rgba(0, 0, 0, 0.4);
            z-index: 10;
        }
        .brand-icon {
            font-size: 3rem;
            color: var(--accent-color);
            text-shadow: 0 0 25px var(--accent-glow);
            animation: pulse 2.5s infinite alternate;
        }
        @keyframes pulse {
            0% { transform: scale(1); }
            100% { transform: scale(1.05); }
        }
        .form-control {
            background-color: rgba(15, 23, 42, 0.8);
            border: 1px solid rgba(255, 255, 255, 0.15);
            color: #ffffff;
            padding: 14px 16px;
            border-radius: 12px;
            transition: all 0.3s ease;
        }
        .form-control:focus {
            background-color: rgba(15, 23, 42, 0.9);
            border-color: var(--accent-color);
            box-shadow: 0 0 15px var(--accent-glow);
            color: #ffffff;
        }
        .btn-action {
            background: linear-gradient(135deg, var(--accent-color) 0%, #0284c7 100%);
            color: #070b19;
            font-weight: 700;
            border: none;
            border-radius: 12px;
            padding: 14px;
            transition: all 0.3s ease;
        }
        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px var(--accent-glow);
            color: #070b19;
        }
        .badge-status {
            background-color: rgba(16, 185, 129, 0.15);
            color: #10b981;
            border: 1px solid rgba(16, 185, 129, 0.25);
            font-weight: 600;
            font-size: 0.8rem;
            padding: 6px 14px;
            border-radius: 50px;
        }
        .info-table {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.06);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
        }
        .license-display-box {
            background: rgba(56, 189, 248, 0.07);
            border: 1px dashed var(--accent-color);
            border-radius: 14px;
            padding: 20px;
            font-family: 'Courier New', Courier, monospace;
            font-size: 1.15rem;
            font-weight: 700;
            color: var(--accent-color);
            letter-spacing: 1px;
            word-break: break-all;
            text-shadow: 0 0 10px rgba(56, 189, 248, 0.3);
        }
    </style>
</head>
<body>
<div class="orb orb-1"></div>
<div class="orb orb-2"></div>
<div class="glass-card">
    <div class="text-center mb-4">
        <div class="brand-icon"><i class="fa-solid fa-key"></i></div>
        <h3 class="fw-bold mt-2">Aktivasi Kunci Lisensi</h3>
        <p class="text-white-50 small mb-0">Portal Mandiri Layanan Peserta HPII Banten</p>
    </div>
    <!-- TAMPILAN 1: TAMPILAN ERROR JIKA KREDENSIAL TIDAK LENGKAP ATAU ERROR QUERY -->
    <?php if (!empty($error_message) && (!$peserta || !$keygen_config)): ?>
        <div class="alert alert-danger border-0 text-start small mb-0" style="background-color: rgba(239, 68, 68, 0.15); color: #f87171; word-break: break-word;">
            <div class="d-flex align-items-center gap-2 mb-2">
                <i class="fa-solid fa-triangle-exclamation fs-5"></i>
                <strong class="fs-6">Akses Ditolak / Masalah Sistem</strong>
            </div>
            <?php echo htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <!-- TAMPILAN 2: JIKA DATA PESERTA BERHASIL DIVERIFIKASI -->
    <?php else: ?>
        <div class="text-start">
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-danger border-0 text-start small mb-3" style="background-color: rgba(239, 68, 68, 0.15); color: #f87171;">
                    <?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="small text-white-50"><i class="fa-solid fa-hashtag text-info me-1"></i> Kode Acara: <?php echo htmlspecialchars($parameter_kode); ?></span>
                <span class="badge-status"><i class="fa-solid fa-circle-check me-1"></i> Terverifikasi Lunas</span>
            </div>
            <!-- Tabel Informasi Detail Peserta -->
            <div class="info-table">
                <table class="table table-borderless text-white mb-0 small">
                    <tr>
                        <td width="35%" class="text-white-50">Nama Lengkap</td>
                        <td width="5%">:</td>
                        <td class="fw-semibold"><?php echo htmlspecialchars($peserta['nama_peserta']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-white-50">WhatsApp / NIK</td>
                        <td>:</td>
                        <td><?php echo htmlspecialchars(mask_whatsapp($peserta['no_whatsapp']) . ' / ' . mask_nik($peserta['nik'])); ?></td>
                    </tr>
                    <tr>
                        <td class="text-white-50">Nama Acara</td>
                        <td>:</td>
                        <td class="text-info"><?php echo htmlspecialchars($peserta['nama_acara']); ?></td>
                    </tr>
                </table>
            </div>
            <!-- TAMPILAN 2.1: LISENSI SUDAH BERHASIL DIGENERATE -->
            <?php if (!empty($success_license)): ?>
                <div class="alert alert-success border-0 text-start small mb-4 text-white" style="background-color: rgba(16, 185, 129, 0.15)">
                    <i class="fa-solid fa-check-double me-2" style="color: #10b981;"></i> Lisensi berhasil dibuat dan didaftarkan ke sistem!
                </div>
                <div class="mb-3">
                    <span class="text-white-50 small">Lisensi Kategori: <strong><?php echo $duration_label; ?> (<?php echo $duration_code; ?>)</strong></span>
                    <div class="license-display-box text-center mt-2 position-relative">
                        <span id="licenseKey"><?php echo htmlspecialchars($success_license, ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                </div>
                <button onclick="copyLicense()" class="btn btn-action w-100 mb-2">
                    <i class="fa-solid fa-copy me-2"></i> SALIN KUNCI LISENSI
                </button>
            <!-- TAMPILAN 2.2: FORM INPUT HARDWARE ID OLEH PESERTA -->
            <?php else: ?>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="mb-4">
                        <label for="hw_id" class="form-label small text-white-50">Masukkan Hardware ID Aplikasi Anda:</label>
                        <div class="input-group">
                            <span class="input-group-text bg-dark border-secondary text-white-50"><i class="fa-solid fa-desktop"></i></span>
                            <input type="text" name="hw_id" id="hw_id" class="form-control" placeholder="Contoh: C02F5ABC1234" required autocomplete="off">
                        </div>
                        <div class="form-text text-white-50 small mt-2">
                            * Buka menu <strong>"Aktivasi / Input Lisensi"</strong> di aplikasi Anda untuk melihat Hardware ID komputer Anda.
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-action w-100">
                        GENERATE LISENSI SAYA <i class="fa-solid fa-key ms-2"></i>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<script>
function copyLicense() {
    var copyText = document.getElementById("licenseKey").innerText;
    navigator.clipboard.writeText(copyText).then(function() {
        alert("Kunci lisensi berhasil disalin ke clipboard!");
    }, function(err) {
        alert("Gagal menyalin secara otomatis, silakan salin manual teks tersebut.");
    });
}
</script>
</body>
</html>