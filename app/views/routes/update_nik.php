<?php
// update_nik.php (Halaman Publik untuk Peserta)

require_once APP_ROOT . '/config.php';
Session::start();

// Inisialisasi awal untuk mencegah Undefined Variable (SonarQube requirement)
$step = 1;
$errorMessage = '';
$successMessage = '';
$pesertaData = null;

$inputInvoice = '';
$inputEmail = '';

// Generate CSRF Token
Csrf::token();

try {
    $pdo = getDbConnection();
    $participants = new ParticipantRepository($pdo);

    // --- 1. PENANGANAN REQUEST POST (Pencarian Manual & Update NIK) ---
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $csrfToken = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';

        // Validasi CSRF Token dengan Timing Attack safe string comparison
        if (empty($csrfToken) || !Csrf::validate($csrfToken)) {
            $errorMessage = "Sesi tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman.";
        } else {
            if ($action === 'verify') {
                // TAHAP 1 (MANUAL): Cari dan Verifikasi Peserta
                $rawInvoice = filter_input(INPUT_POST, 'invoice', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
                $inputEmail = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL) ?? '';
                $inputInvoice = $rawInvoice;

                // Bersihkan input invoice (misal user mengetik 'INV-00123' menjadi '123')
                $idPesertaLacak = (int) preg_replace('/\D/', '', $rawInvoice);

                if (empty($idPesertaLacak) || empty($inputEmail)) {
                    $errorMessage = "ID Invoice dan Email wajib diisi.";
                } elseif (LoginRateLimiter::isBlocked('nik-update', $idPesertaLacak . ':' . strtolower($inputEmail))) {
                    $errorMessage = "Terlalu banyak percobaan verifikasi. Silakan tunggu 15 menit.";
                } else {
                    // Penambahan kondisi status_pembayaran = 'sudah' dan JOIN tb_acara
                    $pesertaData = $participants->findForNikVerification($idPesertaLacak, $inputEmail);

                    if ($pesertaData) {
                        LoginRateLimiter::clear('nik-update', $idPesertaLacak . ':' . strtolower($inputEmail));
                        Session::regenerate();
                        $_SESSION['nik_update_verified'] = [
                            'participant_id' => (int)$pesertaData['id'],
                            'email' => $inputEmail,
                            'verified_at' => time(),
                        ];
                        $step = 2; // Lanjut ke form update
                    } else {
                        LoginRateLimiter::recordFailure('nik-update', $idPesertaLacak . ':' . strtolower($inputEmail));
                        $errorMessage = "Data tidak ditemukan atau Status Pembayaran belum Lunas. Pastikan ID Invoice dan Email sesuai.";
                    }
                }
            } elseif ($action === 'update_nik') {
                // TAHAP 2: Proses Update NIK
                $idPesertaUpdate = filter_input(INPUT_POST, 'id_peserta', FILTER_VALIDATE_INT);
                $nikBaru = filter_input(INPUT_POST, 'nik_baru', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
                $verification = $_SESSION['nik_update_verified'] ?? null;
                $verificationIsValid = is_array($verification)
                    && isset($verification['participant_id'], $verification['email'], $verification['verified_at'])
                    && (int)$verification['participant_id'] > 0
                    && is_string($verification['email'])
                    && (int)$verification['verified_at'] >= time() - 900;

                // Bersihkan NIK dari karakter selain angka
                $nikBaruClean = preg_replace('/\D/', '', $nikBaru);

                if (!$verificationIsValid || !$idPesertaUpdate || (int)$verification['participant_id'] !== $idPesertaUpdate) {
                    unset($_SESSION['nik_update_verified']);
                    $errorMessage = "Verifikasi tidak valid atau telah kedaluwarsa. Silakan verifikasi ulang.";
                } elseif (strlen($nikBaruClean) !== 16) {
                    $errorMessage = "Format NIK tidak valid. NIK harus terdiri dari tepat 16 digit angka.";
                    $step = 2; // Kembali ke step 2 agar bisa diisi ulang
                    
                    $pesertaData = $participants->findForNikVerification($idPesertaUpdate, $verification['email']);
                    if (!$pesertaData) {
                        unset($_SESSION['nik_update_verified']);
                        $step = 1;
                        $errorMessage = "Data peserta tidak lagi memenuhi syarat untuk memperbarui NIK.";
                    }
                } else {
                    // Update NIK dan ubah is_sync menjadi 0 agar ditarik ulang oleh cron/scheduler
                    if ($participants->updateNik($idPesertaUpdate, $verification['email'], $nikBaruClean)) {
                        $successMessage = "Berhasil! NIK Anda telah diperbarui menjadi {$nikBaruClean}.";
                        unset($_SESSION['nik_update_verified']);
                        $step = 1; // Kembali ke tampilan awal
                        $inputInvoice = '';
                        $inputEmail = '';
                    } else {
                        $errorMessage = "Gagal memperbarui NIK. Pastikan status tiket Anda adalah Lunas.";
                    }
                }
            }
        }
    }
} catch (PDOException $e) {
    error_log("DB Error pada update_nik.php: " . $e->getMessage());
    $errorMessage = "Terjadi gangguan sistem. Silakan coba beberapa saat lagi.";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update NIK Peserta | Portal HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: #f8fafc; }
        /* Animasi Ringan */
        .fade-in { animation: fadeIn 0.4s ease-in-out; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body class="flex items-center justify-center min-h-screen p-4">

    <div class="bg-white w-full max-w-lg rounded-2xl shadow-xl border border-slate-200 overflow-hidden fade-in">
        
        <div class="bg-white px-6 py-6 text-center border-b-[6px] border-red-600 relative overflow-hidden">
            <div class="absolute top-0 left-0 w-full h-2 bg-blue-700"></div>
            
            <img src="/assets/logo-hpii.png" alt="Logo HPII Banten" class="h-16 mx-auto mb-3 object-contain" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI2NCIgaGVpZ2h0PSI2NCIgdmlld0JveD0iMCAwIDI0IDI0IiBmaWxsPSJub25lIiBzdHJva2U9IiMyNTYzRUIiIHN0cm9rZS13aWR0aD0iMiIgc3Ryb2tlLWxpbmVjYXA9InJvdW5kIiBzdHJva2UtbGluZWpvaW49InJvdW5kIj48cGF0aCBkPSJNMTIgMmwyIDQgNGgtMnY2aC0ydjRsLTQgMmgtMnYtNGgtMnYtNmgtMmw0LTR6Ii8+PC9zdmc+'">
            <h1 class="text-xl font-extrabold text-blue-800 tracking-wide uppercase">Portal HPII Banten</h1>
            <p class="text-slate-500 text-sm font-medium mt-1">Layanan Perbaikan Data Sertifikat & SATUSEHAT</p>
        </div>

        <div class="p-6 sm:p-8">
            
            <?php if (!empty($errorMessage)): ?>
                <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm flex items-start shadow-sm">
                    <svg class="w-5 h-5 mr-2.5 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span class="font-medium leading-relaxed"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($successMessage)): ?>
                <div class="mb-6 p-4 rounded-xl bg-green-50 border border-green-200 text-green-700 text-sm flex items-start shadow-sm">
                    <svg class="w-5 h-5 mr-2.5 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <span class="font-medium leading-relaxed"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($step === 1): ?>
                <div class="text-center mb-6">
                    <h2 class="text-lg font-bold text-slate-800">Perbarui Nomor KTP (NIK)</h2>
                    <p class="text-sm text-slate-500 mt-1">Verifikasi data pendaftaran dengan nomor invoice dan email.</p>
                </div>

                <form method="POST" action="<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="action" value="verify">

                    <div class="mb-5">
                        <label for="invoice" class="block text-sm font-bold text-slate-700 mb-2">No Invoice / ID Peserta</label>
                        <input type="text" id="invoice" name="invoice" value="<?= htmlspecialchars($inputInvoice, ENT_QUOTES, 'UTF-8'); ?>" required placeholder="Contoh: INV-00123" class="w-full px-4 py-3 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all shadow-sm">
                    </div>

                    <div class="mb-6">
                        <label for="email" class="block text-sm font-bold text-slate-700 mb-2">Email Pendaftaran</label>
                        <input type="email" id="email" name="email" value="<?= htmlspecialchars($inputEmail, ENT_QUOTES, 'UTF-8'); ?>" required placeholder="email@contoh.com" class="w-full px-4 py-3 border border-slate-300 rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none transition-all shadow-sm">
                    </div>

                    <button type="submit" class="w-full bg-blue-700 hover:bg-blue-800 text-white font-bold py-3.5 rounded-xl text-sm transition-colors shadow-md focus:ring-4 focus:ring-blue-100 uppercase tracking-wide">
                        Cari Tiket Saya
                    </button>
                </form>

            <?php elseif ($step === 2 && $pesertaData): ?>
                <div class="text-center mb-6">
                    <h2 class="text-lg font-bold text-slate-800">Perbarui Nomor KTP (NIK)</h2>
                    <p class="text-sm text-slate-500 mt-1">NIK diperlukan untuk penerbitan SKP & integrasi SATUSEHAT.</p>
                </div>

                <div class="bg-blue-50/50 border border-blue-100 rounded-xl p-5 mb-6 text-sm shadow-sm">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-2 mb-2">
                        <span class="text-slate-500 font-semibold">Nama Peserta</span>
                        <span class="sm:col-span-2 font-bold text-slate-900"><?= htmlspecialchars($pesertaData['nama_peserta'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-2 mb-2">
                        <span class="text-slate-500 font-semibold">No. Invoice</span>
                        <span class="sm:col-span-2 font-bold text-blue-700">INV-<?= str_pad((string)$pesertaData['id'], 5, '0', STR_PAD_LEFT); ?></span>
                    </div>
                    
                    <hr class="border-blue-100 my-3">
                    
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-2 mb-2">
                        <span class="text-slate-500 font-semibold">Kode Acara</span>
                        <span class="sm:col-span-2 font-semibold text-slate-800"><?= htmlspecialchars($pesertaData['kode_acara'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-2 mb-2">
                        <span class="text-slate-500 font-semibold">Agenda</span>
                        <span class="sm:col-span-2 font-semibold text-slate-800 leading-snug"><?= htmlspecialchars($pesertaData['nama_acara'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-1 sm:gap-2">
                        <span class="text-slate-500 font-semibold">Tanggal</span>
                        <span class="sm:col-span-2 font-semibold text-slate-800"><?= AppFormatters::indonesianDate((string)$pesertaData['tanggal_acara'], true); ?></span>
                    </div>
                </div>

                <form method="POST" action="<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'); ?>" id="formUpdateNik">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="action" value="update_nik">
                    <input type="hidden" name="id_peserta" value="<?= (int)$pesertaData['id']; ?>">

                    <div class="mb-5">
                        <label for="nik_baru" class="block text-sm font-extrabold text-slate-800 mb-2">Masukkan 16 Digit NIK KTP</label>
                        <input type="text" id="nik_baru" name="nik_baru" value="<?= htmlspecialchars($pesertaData['nik'], ENT_QUOTES, 'UTF-8'); ?>" required minlength="16" maxlength="16" pattern="[0-9]{16}" oninput="this.value = this.value.replace(/[^0-9]/g, '')" placeholder="Contoh: 3671012345678901" class="w-full px-4 py-4 border-2 border-slate-300 rounded-xl text-lg font-bold text-slate-900 focus:ring-0 focus:border-blue-600 outline-none transition-all shadow-inner tracking-[0.2em] text-center bg-slate-50 focus:bg-white placeholder:font-normal placeholder:tracking-normal">
                    </div>

                    <div class="mb-6 bg-red-50 p-4 rounded-xl border border-red-200">
                        <label class="flex items-start gap-3 cursor-pointer group">
                            <div class="flex-shrink-0 pt-0.5">
                                <input type="checkbox" id="validasi_kebenaran" required class="w-5 h-5 text-red-600 border-red-300 rounded cursor-pointer focus:ring-red-500 transition-colors">
                            </div>
                            <div class="text-sm text-red-900 font-medium leading-snug select-none group-hover:text-red-700 transition-colors">
                                Saya menyatakan bahwa NIK yang saya ketikkan di atas sudah <strong class="text-red-700">BENAR</strong> dan sesuai KTP. Kesalahan penulisan NIK akan mengakibatkan sertifikat tidak dapat diterbitkan oleh Kemenkes.
                            </div>
                        </label>
                    </div>

                    <div class="flex flex-col sm:flex-row gap-3">
                        <a href="<?= htmlspecialchars($_SERVER['SCRIPT_NAME'], ENT_QUOTES, 'UTF-8'); ?>" class="sm:w-1/3 flex justify-center items-center bg-white border-2 border-slate-200 text-slate-600 hover:bg-slate-50 hover:text-slate-800 hover:border-slate-300 font-bold py-3.5 rounded-xl text-sm transition-all text-center">
                            Batal
                        </a>
                        
                        <button type="submit" id="btn_submit_nik" disabled class="sm:w-2/3 bg-red-600 hover:bg-red-700 text-white font-bold py-3.5 rounded-xl text-sm transition-all shadow-md focus:ring-4 focus:ring-red-200 opacity-50 cursor-not-allowed uppercase tracking-wide">
                            Simpan NIK Saya
                        </button>
                    </div>
                </form>
            <?php endif; ?>

        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const checkboxValidasi = document.getElementById('validasi_kebenaran');
            const btnSubmit = document.getElementById('btn_submit_nik');

            if (checkboxValidasi && btnSubmit) {
                checkboxValidasi.addEventListener('change', function() {
                    if (this.checked) {
                        btnSubmit.disabled = false;
                        btnSubmit.classList.remove('opacity-50', 'cursor-not-allowed');
                        btnSubmit.classList.add('hover:shadow-lg', 'transform', 'active:scale-95');
                    } else {
                        btnSubmit.disabled = true;
                        btnSubmit.classList.add('opacity-50', 'cursor-not-allowed');
                        btnSubmit.classList.remove('hover:shadow-lg', 'transform', 'active:scale-95');
                    }
                });
            }
        });
    </script>
</body>
</html>