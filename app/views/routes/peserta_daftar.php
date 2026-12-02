<?php
// peserta_daftar.php

require_once APP_ROOT . '/config.php';
Session::start();
Csrf::token();

$successMessage = '';
$errorMessage = '';
$daftarAcara = [];
$acaraTerkunci = null;
$linkStatus = '';
$waLink = '';

// Menentukan Base URL dari konfigurasi server, bukan header Host milik klien.
$baseUrl = appBaseUrl();

// Menangkap parameter dari URL (PATH_INFO)
$pathInfo = isset($_SERVER['PATH_INFO']) ? $_SERVER['PATH_INFO'] : '';
$pathSegments = explode('/', trim($pathInfo, '/'));

$urlKodeAcara = isset($pathSegments[0]) && $pathSegments[0] !== '' ? filter_var($pathSegments[0], FILTER_SANITIZE_FULL_SPECIAL_CHARS) : null;
$urlKodeAfiliator = isset($pathSegments[1]) && $pathSegments[1] !== '' ? filter_var($pathSegments[1], FILTER_SANITIZE_FULL_SPECIAL_CHARS) : null;

// Nilai default untuk mempertahankan isian form jika terjadi error
$readPostText = static function (string $key): string {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
};
$valNik = $readPostText('nik');
$valNamaPeserta = $readPostText('nama_peserta');
$valEmail = $readPostText('email');
$valNoWhatsapp = $readPostText('no_whatsapp');
$valInstitusi = $readPostText('institusi');
$valTujuan = $readPostText('tujuan');
$valKodeAfiliator = $readPostText('kode_afiliator') ?: ($urlKodeAfiliator ?? '');
$valIdAcaraPost = $_POST['id_acara'] ?? '';

try {
    $pdo = getDbConnection();
    $events = new EventRepository($pdo);
    $participants = new ParticipantRepository($pdo);
    $affiliates = new AffiliateRepository($pdo);

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && $urlKodeAfiliator !== null) {
        $affiliates->incrementReferralClicks($urlKodeAfiliator);
    }
    
    if ($urlKodeAcara !== null) {
        $acaraTerkunci = $events->findActiveByCode($urlKodeAcara);
        
        if (!$acaraTerkunci) {
            $errorMessage = "Acara dengan kode " . htmlspecialchars($urlKodeAcara, ENT_QUOTES, 'UTF-8') . " tidak ditemukan atau sudah ditutup.";
        }
    } else {
        $daftarAcara = $events->findAllActiveForRegistration();
    }
} catch (PDOException $e) {
    error_log("Kesalahan mengambil data acara: " . $e->getMessage());
    $errorMessage = "Sistem database mengalami gangguan.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !Csrf::validateRequest()) {
    $errorMessage = "Sesi formulir tidak valid. Silakan muat ulang halaman.";
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idAcaraPost = filter_input(INPUT_POST, 'id_acara', FILTER_VALIDATE_INT);
    $nik = $readPostText('nik');
    $namaPeserta = $readPostText('nama_peserta');
    $email = $readPostText('email');
    $noWhatsapp = $readPostText('no_whatsapp');
    $institusi = $readPostText('institusi');
    $tujuan = $readPostText('tujuan');
    $inputKodeAfiliator = $readPostText('kode_afiliator');

    // Validasi NIK 16 Karakter
    if (empty($idAcaraPost) || !Validator::requiredText($namaPeserta, 150) || !Validator::requiredText($institusi, 150) || !Validator::requiredText($tujuan, 255)) {
        $errorMessage = "Semua kolom dengan tanda bintang (*) wajib diisi.";
    } elseif (!Validator::nik($nik)) {
        $errorMessage = "Nomor NIK harus berjumlah tepat 16 digit.";
    } elseif (!Validator::email($email)) {
        $errorMessage = "Format email tidak valid.";
    } elseif (!Validator::whatsapp($noWhatsapp)) {
        $errorMessage = "Nomor WhatsApp tidak valid.";
    } else {
        try {
            // Cek Duplikasi (NIK, Email atau No WA)
            if ($participants->hasDuplicateRegistration((int)$idAcaraPost, $nik, $email, $noWhatsapp)) {
                $errorMessage = "Pendaftaran sudah diterima (NIK/Email/WA sudah terdaftar), silakan menunggu verifikasi Admin.";
            } else {
                $acaraTerpilih = $events->findActiveById((int)$idAcaraPost);

                if (!$acaraTerpilih) {
                    $errorMessage = "Acara tidak valid atau sudah ditutup.";
                } else {
                    $namaAcaraFinal = $acaraTerpilih['nama_acara'];
                    $hargaFinal = (int)$acaraTerpilih['harga'];
                    $feeBase = (int)$acaraTerpilih['fee_afiliator'];
                    $rekeningFinal = $acaraTerpilih['rekening'];
                    
                    $buktiPath = null;
                    
                    // Upload Handling
                    if ($hargaFinal > 0) {
                        if (!isset($_FILES['bukti_transfer']) || ($_FILES['bukti_transfer']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                            $errorMessage = "Bukti transfer wajib diunggah untuk acara berbayar.";
                        } else {
                            try {
                                $buktiPath = PrivateFiles::saveProof($_FILES['bukti_transfer'], 'event-proofs');
                            } catch (RuntimeException $exception) {
                                $errorMessage = $exception->getMessage();
                            }
                        }
                    }

                    if (empty($errorMessage)) {
                        $idAffiliator = null;
                        $feeAfiliatorFinal = 0;
                        $kodeReferralTarget = !empty($inputKodeAfiliator) ? $inputKodeAfiliator : ($urlKodeAfiliator ?? filter_input(INPUT_COOKIE, 'referral_aktif', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
                        
                        if ($kodeReferralTarget) {
                            $idAffiliator = $participants->findAffiliateIdByCode($kodeReferralTarget);
                            if ($idAffiliator !== null) {
                                $feeAfiliatorFinal = $feeBase;
                            }
                        }

                        try {
                            $pesertaId = $participants->register([
                                'event_id' => (int)$idAcaraPost,
                                'nik' => $nik,
                                'name' => $namaPeserta,
                                'email' => $email,
                                'phone' => $noWhatsapp,
                                'institution' => $institusi,
                                'purpose' => $tujuan,
                                'affiliate_id' => $idAffiliator,
                                'price' => $hargaFinal,
                                'fee' => $feeAfiliatorFinal,
                                'total' => $hargaFinal,
                                'proof' => $buktiPath,
                            ]);
                        } catch (PDOException $exception) {
                            if ($buktiPath !== null && !PrivateFiles::delete($buktiPath)) {
                                error_log('Gagal menghapus bukti upload setelah registrasi gagal: ' . $buktiPath);
                            }
                            throw $exception;
                        }
                        $kodeInvoice = encryptId($pesertaId); 
                        $linkStatus = $baseUrl . "/cek_status.php?inv=" . urlencode($kodeInvoice);

                        $teksWa = "Halo! Ini detail pendaftaran acara HPII Banten saya:\n\n";
                        $teksWa .= "*Acara:* " . $namaAcaraFinal . "\n*Nama:* " . $namaPeserta . "\n*NIK:* " . $nik . "\n";
                        if ($hargaFinal > 0) {
                            $teksWa .= "*Total Harga:* Rp " . number_format($hargaFinal, 0, ',', '.') . "\n";
                            $teksWa .= "*Instruksi Pembayaran:*\n" . $rekeningFinal . "\n\n*(Bukti transfer dilampirkan)*\n\n";
                        } else {
                            $teksWa .= "*Status:* Pendaftaran Gratis\n\n";
                        }
                        $teksWa .= "*Link Status / Tiket:*\n" . $linkStatus . "\n\nTerima kasih.";
                        
                        $waLink = "https://wa.me/" . AppFormatters::whatsappNumber($noWhatsapp) . "?text=" . rawurlencode($teksWa);
                        $successMessage = "Pendaftaran berhasil! Data Anda sedang kami proses.";
                        
                        // Bersihkan form
                        $valNik = ''; $valNamaPeserta = ''; $valEmail = ''; $valNoWhatsapp = ''; $valInstitusi = ''; $valTujuan = ''; $valKodeAfiliator = '';
                    }
                }
            }
        } catch (PDOException $e) {
            $errorMessage = "Terjadi kesalahan sistem saat menyimpan data.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran - HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; background-color: #f8fafc; }</style>
</head>
<body class="min-h-screen flex items-center justify-center p-4 py-12">

    <div class="bg-white w-full max-w-xl rounded-3xl shadow-xl border border-slate-100 p-6 md:p-8 relative overflow-hidden">
        <div class="absolute top-0 left-0 w-full h-32 bg-gradient-to-b from-blue-50 to-white z-0"></div>
        
        <div class="text-center mb-8 relative z-10">
            <img src="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/assets/logo-hpii.png" alt="Logo" class="h-16 w-auto mx-auto mb-4">
            <h1 class="text-2xl font-extrabold text-slate-900">Form Pendaftaran</h1>
            <p class="text-slate-500 text-sm mt-1">Gunakan data yang sesuai dengan <b>Plataran Sehat</b></p>
        </div>

        <?php if (!empty($errorMessage)): ?>
            <div class="bg-red-50 text-red-600 p-4 rounded-xl text-sm mb-6 border border-red-100 font-medium relative z-10 flex items-start">
                <svg class="w-5 h-5 mr-2 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($successMessage)): ?>
            <div class="bg-green-50 text-green-700 p-6 rounded-2xl mb-6 border border-green-200 text-center relative z-10">
                <div class="w-16 h-16 bg-green-100 text-green-600 rounded-full flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <p class="font-extrabold text-lg text-green-800 mb-2">Pendaftaran Berhasil!</p>
                <p class="text-sm font-medium mb-6"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></p>
                
                <div class="space-y-3">
                    <a href="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="w-full flex items-center justify-center gap-2 bg-[#25D366] text-white font-bold py-3.5 rounded-xl hover:bg-[#128C7E] transition-colors shadow-lg">
                        Kirim Rekap ke WhatsApp
                    </a>
                </div>
            </div>
        <?php else: ?>
            <form action="<?= htmlspecialchars($_SERVER['REQUEST_URI'], ENT_QUOTES, 'UTF-8') ?>" method="POST" enctype="multipart/form-data" class="space-y-4 relative z-10">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                
                <?php if ($acaraTerkunci): ?>
                    <div class="bg-blue-50 p-4 rounded-xl border border-blue-200 mb-2">
                        <p class="text-[10px] text-blue-600 font-extrabold uppercase mb-1 tracking-wider">Acara Terpilih:</p>
                        <p class="font-extrabold text-slate-900 text-base leading-tight"><?= htmlspecialchars($acaraTerkunci['nama_acara'], ENT_QUOTES, 'UTF-8') ?></p>
                        <input type="hidden" name="id_acara" value="<?= (int)$acaraTerkunci['id'] ?>" data-harga="<?= (int)$acaraTerkunci['harga'] ?>" data-rek="<?= htmlspecialchars($acaraTerkunci['rekening'], ENT_QUOTES, 'UTF-8') ?>">
                    </div>
                <?php else: ?>
                    <div>
                        <select id="id_acara" name="id_acara" required class="w-full px-4 py-3.5 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none bg-slate-50 text-sm font-semibold text-slate-700">
                            <option value="" data-harga="-1">-- Silakan Pilih Acara --</option>
                            <?php foreach ($daftarAcara as $acara): ?>
                                <option value="<?= (int)$acara['id'] ?>" data-harga="<?= (int)$acara['harga'] ?>" data-rek="<?= htmlspecialchars($acara['rekening'], ENT_QUOTES, 'UTF-8') ?>" <?= ($valIdAcaraPost == $acara['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($acara['nama_acara'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">NIK (Sesuai KTP) <span class="text-red-500">*</span></label>
                        <input type="text" id="nik" name="nik" value="<?= htmlspecialchars($valNik, ENT_QUOTES, 'UTF-8') ?>" required maxlength="16" minlength="16" placeholder="16 Digit NIK" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none bg-slate-50 text-sm transition-all duration-300" oninput="this.value = this.value.replace(/[^0-9]/g, '');">
                        <p id="nik_error" class="text-[10px] mt-1.5 font-bold hidden"></p>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Nama Lengkap & Gelar <span class="text-red-500">*</span></label>
                        <input type="text" name="nama_peserta" value="<?= htmlspecialchars($valNamaPeserta, ENT_QUOTES, 'UTF-8') ?>" required placeholder="Contoh: Ns. Hendi, S.Kep" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none bg-slate-50 text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Email <span class="text-red-500">*</span> <span class="text-blue-500 font-normal italic">(Wajib sama dengan Akun Plataran Sehat)</span></label>
                    <input type="email" name="email" value="<?= htmlspecialchars($valEmail, ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none bg-slate-50 text-sm" placeholder="email@plataransehat.com">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Nomor WhatsApp <span class="text-red-500">*</span></label>
                    <input type="text" name="no_whatsapp" value="<?= htmlspecialchars($valNoWhatsapp, ENT_QUOTES, 'UTF-8') ?>" required placeholder="0812xxxxxx" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none bg-slate-50 text-sm">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Asal Institusi <span class="text-red-500">*</span></label>
                    <input type="text" name="institusi" value="<?= htmlspecialchars($valInstitusi, ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none bg-slate-50 text-sm" placeholder="Contoh: RSUD Banten">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Tujuan Mengikuti Acara <span class="text-red-500">*</span></label>
                    <textarea name="tujuan" required rows="2" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none bg-slate-50 text-sm resize-none" placeholder="Alasan mengikuti kegiatan..."><?= htmlspecialchars($valTujuan, ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

                <div id="panel_pembayaran" class="hidden mt-6 border-2 border-dashed border-indigo-200 rounded-2xl p-5 bg-[#f8faff]">
                    <p class="text-[10px] text-indigo-700 font-extrabold uppercase mb-2">Informasi Pembayaran:</p>
                    <p class="text-2xl font-extrabold text-slate-900 mb-3" id="teks_harga">Rp 0</p>
                    <div class="bg-white border border-slate-200 p-3 rounded-xl text-xs font-bold text-slate-800 whitespace-pre-line mb-4 shadow-sm" id="teks_rekening"></div>
                    <label class="block text-[11px] font-bold text-slate-800 mb-2 flex items-center">
                        <svg class="w-3.5 h-3.5 mr-1 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                        Upload Bukti Transfer <span class="text-red-500 ml-1">*</span>
                    </label>
                    <input type="file" id="bukti_transfer" name="bukti_transfer" accept=".jpg,.jpeg,.png,.pdf" class="block w-full text-xs text-slate-500 border border-slate-200 rounded-lg bg-white file:mr-3 file:py-2 file:px-4 file:rounded-l-lg file:border-0 file:text-xs file:font-bold file:bg-blue-50 file:text-blue-700">
                </div>

                <button type="submit" id="btnSubmit" class="w-full bg-[#1e40af] text-white font-extrabold py-4 rounded-xl hover:bg-[#1e3a8a] transition-all shadow-lg text-base tracking-widest mt-2">
                    SUBMIT
                </button>
            </form>
        <?php endif; ?>
        
        <div class="mt-6 text-center">
            <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/index.php" class="text-xs font-bold text-slate-400 hover:text-slate-600 transition-colors inline-flex items-center">
                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                Kembali ke Beranda
            </a>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const selectAcara = document.getElementById('id_acara');
            const hiddenAcara = document.querySelector('input[name="id_acara"][type="hidden"]');
            const panelPembayaran = document.getElementById('panel_pembayaran');
            const teksHarga = document.getElementById('teks_harga');
            const teksRekening = document.getElementById('teks_rekening');
            const inputBukti = document.getElementById('bukti_transfer');
            
            // Elemen untuk validasi NIK
            const inputNik = document.getElementById('nik');
            const nikError = document.getElementById('nik_error');
            const btnSubmit = document.getElementById('btnSubmit');

            // Logika Frontend Validasi NIK
            if (inputNik) {
                inputNik.addEventListener('input', function() {
                    const nikValue = this.value;
                    
                    if (nikValue.length === 0) {
                        nikError.classList.add('hidden');
                        this.classList.remove('border-red-500', 'border-green-500');
                        btnSubmit.disabled = false;
                        btnSubmit.classList.remove('opacity-50', 'cursor-not-allowed');
                    } else if (nikValue.length < 16) {
                        nikError.innerText = "❌ NIK harus 16 digit (Kurang " + (16 - nikValue.length) + " digit)";
                        nikError.classList.remove('hidden', 'text-green-600');
                        nikError.classList.add('text-red-600');
                        this.classList.add('border-red-500');
                        this.classList.remove('border-green-500');
                        
                        // Disable tombol submit
                        btnSubmit.disabled = true;
                        btnSubmit.classList.add('opacity-50', 'cursor-not-allowed');
                    } else {
                        nikError.innerText = "✅ NIK Valid (16 Digit)";
                        nikError.classList.remove('hidden', 'text-red-600');
                        nikError.classList.add('text-green-600');
                        this.classList.remove('border-red-500');
                        this.classList.add('border-green-500');
                        
                        // Enable tombol submit
                        btnSubmit.disabled = false;
                        btnSubmit.classList.remove('opacity-50', 'cursor-not-allowed');
                    }
                });
            }

            function updatePembayaranPanel(harga, rekening) {
                if (harga > 0) {
                    panelPembayaran.classList.remove('hidden');
                    teksHarga.innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(harga);
                    teksRekening.innerText = rekening || 'Rekening belum diatur.';
                    if(inputBukti) inputBukti.setAttribute('required', 'true');
                } else {
                    panelPembayaran.classList.add('hidden');
                    if(inputBukti) inputBukti.removeAttribute('required');
                }
            }

            if (selectAcara) {
                selectAcara.addEventListener('change', function() {
                    const option = this.options[this.selectedIndex];
                    updatePembayaranPanel(parseInt(option.getAttribute('data-harga')), option.getAttribute('data-rek'));
                });
                if(selectAcara.value) {
                    const option = selectAcara.options[selectAcara.selectedIndex];
                    updatePembayaranPanel(parseInt(option.getAttribute('data-harga')), option.getAttribute('data-rek'));
                }
            }
            if (hiddenAcara) {
                updatePembayaranPanel(parseInt(hiddenAcara.getAttribute('data-harga')), hiddenAcara.getAttribute('data-rek'));
            }
        });
    </script>
</body>
</html>