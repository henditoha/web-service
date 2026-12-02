<?php
// cek_status.php

require_once APP_ROOT . '/config.php';
Session::start();
Csrf::token();

$errorMessage = '';
$successMessage = '';
$dataPeserta = null;

// Ambil kode invoice dari URL
$inv = filter_input(INPUT_GET, 'inv', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$idPeserta = decryptId($inv);

try {
    $pdo = getDbConnection();
    $participants = new ParticipantRepository($pdo);

    // Jika ID berhasil dideskripsi dan valid, ambil data peserta dan acara
    if ($idPeserta !== null) {
        $dataPeserta = $participants->findStatusById((int)$idPeserta);

        if (!$dataPeserta) {
            $errorMessage = "Data pendaftaran tidak ditemukan atau kode invoice tidak valid.";
        }
    } else {
        $errorMessage = "Tautan tidak valid. Pastikan Anda menyalin tautan dengan benar.";
    }

    // Proses unggah bukti transfer
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !Csrf::validateRequest()) {
        $errorMessage = "Sesi formulir tidak valid. Silakan muat ulang halaman.";
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['bukti_transfer']) && $dataPeserta) {
        $file = $_FILES['bukti_transfer'];
        
        // Cek jika status pendaftaran adalah 'batal'
        if ($dataPeserta['status_pembayaran'] !== 'belum') {
            $errorMessage = "Bukti transfer hanya dapat diunggah untuk pendaftaran yang belum lunas.";
        } 
        elseif (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errCode = $file['error'];
            if ($errCode == UPLOAD_ERR_INI_SIZE || $errCode == UPLOAD_ERR_FORM_SIZE) {
                $errorMessage = "Sistem menolak: Ukuran file terlalu besar. Mohon perkecil file Anda (Maks 3MB).";
            } elseif ($errCode == UPLOAD_ERR_NO_FILE) {
                $errorMessage = "Anda belum memilih file untuk diunggah.";
            } else {
                $errorMessage = "Gagal mengunggah file. Kode Error Sistem: " . $errCode;
            }
        } else {
            try {
                $tujuanPath = PrivateFiles::saveProof($file, 'event-proofs');

                try {
                    $proofUpdated = $participants->updateProof((int)$idPeserta, $tujuanPath);
                } catch (PDOException $e) {
                    if (!PrivateFiles::delete($tujuanPath)) {
                        error_log('Gagal menghapus bukti upload setelah pembaruan status gagal: ' . $tujuanPath);
                    }
                    throw $e;
                }

                if (!$proofUpdated) {
                    if (!PrivateFiles::delete($tujuanPath)) {
                        error_log('Gagal menghapus bukti upload yang ditolak setelah status berubah: ' . $tujuanPath);
                    }
                    $errorMessage = "Status pendaftaran telah berubah. Bukti transfer tidak dapat diperbarui.";
                } else {
                    if (!empty($dataPeserta['bukti_transfer'])) {
                        PrivateFiles::delete($dataPeserta['bukti_transfer']);
                    }

                    $dataPeserta['bukti_transfer'] = $tujuanPath;
                    $successMessage = "Bukti transfer berhasil diunggah! Tim kami akan segera memverifikasinya.";
                }
            } catch (RuntimeException $exception) {
                $errorMessage = $exception->getMessage();
            }
        }
    }

} catch (PDOException $e) {
    error_log("Kesalahan pada cek_status.php: " . $e->getMessage());
    $errorMessage = "Sistem database sedang mengalami gangguan.";
}

// Penentuan Status UI
$statusWarna = 'bg-amber-100 text-amber-800 border-amber-200';
$statusLabel = 'Menunggu Pembayaran';

if ($dataPeserta) {
    if ($dataPeserta['status_pembayaran'] === 'batal') {
        $statusWarna = 'bg-red-100 text-red-800 border-red-200';
        $statusLabel = 'Dibatalkan / Kadaluarsa';
    } elseif ($dataPeserta['status_pembayaran'] === 'sudah') {
        $statusWarna = 'bg-green-100 text-green-800 border-green-200';
        $statusLabel = 'Lunas / Berhasil';
    } elseif (!empty($dataPeserta['bukti_transfer'])) {
        $statusWarna = 'bg-blue-100 text-blue-800 border-blue-200';
        $statusLabel = 'Sedang Diverifikasi Admin';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Pendaftaran - HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }</style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 py-12">

    <div class="bg-white w-full max-w-lg rounded-3xl shadow-xl border border-slate-100 p-6 md:p-8 relative overflow-hidden">
        <div class="absolute top-0 left-0 w-full h-32 bg-gradient-to-b from-blue-50 to-white z-0"></div>
        
        <div class="text-center mb-8 relative z-10">
            <img src="assets/logo-hpii.png" alt="Logo HPII Banten" class="h-16 w-auto mx-auto mb-4">
            <h1 class="text-2xl font-extrabold text-slate-900">Status Pendaftaran</h1>
            <p class="text-slate-500 text-sm mt-2">Cek tagihan dan unggah ulang bukti pembayaran Anda</p>
        </div>

        <?php if (!empty($errorMessage)): ?>
            <div class="bg-red-50 text-red-600 p-4 rounded-xl text-sm mb-6 border border-red-100 font-medium relative z-10 flex items-start">
                <svg class="w-5 h-5 mr-2 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <div class="flex flex-col">
                    <span><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if (!$dataPeserta): ?>
                        <a href="index.php" class="text-red-700 font-bold hover:underline mt-3 inline-flex items-center">
                            Kembali ke Beranda <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if ($dataPeserta): ?>

            <?php if (!empty($successMessage)): ?>
                <div class="bg-green-50 text-green-700 p-4 rounded-xl text-sm mb-6 border border-green-200 text-center font-bold relative z-10 flex items-center justify-center">
                    <svg class="w-5 h-5 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <div class="mb-8 space-y-4 relative z-10">
                <div class="flex justify-between items-start border-b border-slate-100 pb-4">
                    <div>
                        <p class="text-[10px] text-slate-500 font-bold uppercase tracking-wider mb-1.5">Status Tiket</p>
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold border shadow-sm <?= $statusWarna ?>">
                            <?= $statusLabel ?>
                        </span>
                    </div>
                    <div class="text-right">
                        <p class="text-[10px] text-slate-500 font-bold uppercase tracking-wider mb-1.5">Invoice ID</p>
                        <p class="text-sm font-extrabold text-slate-800 tracking-wider">#INV-<?= str_pad((string)$dataPeserta['id'], 5, '0', STR_PAD_LEFT) ?></p>
                    </div>
                </div>

                <div class="bg-slate-50 p-4 rounded-xl border border-slate-200">
                    <p class="text-[10px] text-slate-500 font-bold uppercase tracking-wider mb-1.5">Detail Acara</p>
                    <p class="text-base font-bold text-slate-900 leading-tight mb-2"><?= htmlspecialchars($dataPeserta['nama_acara'], ENT_QUOTES, 'UTF-8') ?></p>
                    
                    <div class="flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 mt-2 pt-2 border-t border-slate-200/60">
                        <div class="flex items-center text-xs text-slate-600 font-medium">
                            <svg class="w-4 h-4 mr-1.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            <?= AppFormatters::indonesianDate((string)$dataPeserta['tanggal_acara']) ?>
                        </div>
                        <?php if (!empty($dataPeserta['jam_mulai'])): ?>
                            <div class="flex items-center text-xs text-slate-600 font-medium">
                                <svg class="w-4 h-4 mr-1.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <?= date('H:i', strtotime($dataPeserta['jam_mulai'])) ?> 
                                <?= !empty($dataPeserta['jam_selesai']) ? '- ' . date('H:i', strtotime($dataPeserta['jam_selesai'])) : 'WIB' ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex justify-between items-end mt-4">
                    <div>
                        <p class="text-[10px] text-slate-500 font-bold uppercase tracking-wider mb-1">Nama Pendaftar</p>
                        <p class="text-sm font-bold text-slate-900"><?= htmlspecialchars($dataPeserta['nama_peserta'], ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                    <div class="text-right">
                        <p class="text-[10px] text-slate-500 font-bold uppercase tracking-wider mb-1">Total Tagihan</p>
                        <p class="text-xl font-extrabold text-blue-600">Rp <?= number_format($dataPeserta['total'], 0, ',', '.') ?></p>
                    </div>
                </div>
            </div>

            <?php if ($dataPeserta['status_pembayaran'] === 'batal'): ?>
                <div class="bg-red-50 p-6 rounded-2xl border border-red-200 text-center relative z-10 shadow-sm">
                    <svg class="w-12 h-12 text-red-500 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <h3 class="text-lg font-extrabold text-slate-900 mb-2">Tiket Dibatalkan</h3>
                    <p class="text-sm text-slate-600 font-medium">Pendaftaran ini telah dibatalkan oleh Admin atau sistem karena melewati batas waktu pembayaran. Silakan mendaftar ulang jika acara masih tersedia.</p>
                </div>
            <?php elseif ($dataPeserta['status_pembayaran'] === 'sudah'): ?>
                <div class="bg-green-50 p-6 rounded-2xl border border-green-200 text-center relative z-10 shadow-sm">
                    <svg class="w-16 h-16 text-green-500 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <h3 class="text-xl font-extrabold text-slate-900 mb-2">Pembayaran Berhasil!</h3>
                    <p class="text-sm text-slate-600 font-medium">Tiket Anda telah aktif. Simpan halaman ini sebagai bukti. Panitia akan menghubungi Anda menjelang hari pelaksanaan. Terima kasih!</p>
                </div>
            <?php elseif (!empty($dataPeserta['bukti_transfer'])): ?>
                <div class="bg-blue-50 p-6 rounded-2xl border border-blue-200 text-center relative z-10 shadow-sm">
                    <svg class="w-16 h-16 text-blue-500 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <h3 class="text-lg font-extrabold text-slate-900 mb-2">Sedang Diverifikasi Admin</h3>
                    <p class="text-sm text-slate-600 font-medium mb-4">Bukti transfer Anda sudah kami terima dan sedang dalam proses pengecekan. Harap tunggu beberapa saat.</p>
                    
                    <button type="button" onclick="document.getElementById('formUploadUlang').classList.toggle('hidden')" class="text-xs font-bold text-blue-700 bg-white border border-blue-200 px-4 py-2 rounded-lg shadow-sm hover:bg-blue-100 transition-colors">
                        Upload Ulang Bukti Transfer
                    </button>
                    
                    <form id="formUploadUlang" action="<?= htmlspecialchars($_SERVER['REQUEST_URI'], ENT_QUOTES, 'UTF-8') ?>" method="POST" enctype="multipart/form-data" class="hidden mt-6 text-left border-t border-blue-100 pt-4">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                        <label for="bukti_transfer_ulang" class="block text-xs font-semibold text-slate-600 mb-2">Pilih file struk baru (Hanya JPG/PNG/PDF)</label>
                        <input type="file" id="bukti_transfer_ulang" name="bukti_transfer" accept=".jpg,.jpeg,.png,.webp,.pdf" required class="block w-full text-sm text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-bold file:bg-blue-100 file:text-blue-700 hover:file:bg-blue-200 cursor-pointer border border-slate-200 rounded-xl bg-white p-1 shadow-sm mb-3">
                        <button type="submit" class="w-full bg-blue-600 text-white font-bold py-3 rounded-xl hover:bg-blue-700 transition-colors shadow-md">
                            Kirim Ulang Bukti
                        </button>
                    </form>
                </div>
            <?php else: ?>
                <div class="border-t border-slate-100 pt-6 relative z-10">
                    <div class="bg-indigo-50 border border-indigo-100 p-4 rounded-xl mb-5 flex items-start">
                        <svg class="w-5 h-5 text-indigo-600 shrink-0 mt-0.5 mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <p class="text-xs text-indigo-900 font-medium">Pembayaran Anda belum diverifikasi. Silakan unggah bukti transfer / struk pembayaran Anda di bawah ini agar pendaftaran dapat diproses.</p>
                    </div>
                    
                    <form action="<?= htmlspecialchars($_SERVER['REQUEST_URI'], ENT_QUOTES, 'UTF-8') ?>" method="POST" enctype="multipart/form-data" class="space-y-4">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                        <div>
                            <label for="bukti_transfer" class="block text-[11px] font-bold text-slate-700 mb-2 uppercase tracking-wider">Upload Bukti Transfer</label>
                            <input type="file" id="bukti_transfer" name="bukti_transfer" accept=".jpg,.jpeg,.png,.webp,.pdf" required class="block w-full text-sm text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-sm file:font-bold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer border border-slate-200 rounded-xl bg-white p-1 shadow-sm outline-none focus:ring-2 focus:ring-blue-500">
                            <p class="text-[10px] text-slate-400 mt-2 font-medium">Format: JPG, PNG, WEBP, atau PDF. Maksimal 3MB.</p>
                        </div>
                        <button type="submit" class="w-full bg-slate-900 text-white font-extrabold py-3.5 rounded-xl hover:bg-slate-800 transition-colors shadow-lg shadow-slate-200 flex items-center justify-center">
                            Kirim Bukti Pembayaran
                            <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                        </button>
                    </form>
                </div>
            <?php endif; ?>

            <div class="mt-8 text-center border-t border-slate-100 pt-6 relative z-10">
                <a href="index.php" class="text-sm font-bold text-slate-400 hover:text-slate-600 transition-colors inline-flex items-center">
                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                    Kembali ke Beranda
                </a>
            </div>

        <?php endif; ?>
        
    </div>

</body>
</html>