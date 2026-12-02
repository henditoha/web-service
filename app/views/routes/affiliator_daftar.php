<?php
// affiliator_daftar.php

require_once APP_ROOT . '/config.php';
Session::start();

Csrf::token();

// Inisialisasi awal semua variabel untuk menghindari "Undefined variable"
$successMessage = '';
$errorMessage = '';
$referralLink = '';
$kodeReferral = '';
$waLink = '';
$contohLinkAcara = '';

// Fungsi pembantu untuk memvalidasi format nomor WA
function isValidWaFormat(string $nomor): bool {
    $cleanNomor = preg_replace('/\D/', '', $nomor);
    $panjang = strlen($cleanNomor);
    
    return preg_match('/^(08|628)/', $cleanNomor) && $panjang >= 10 && $panjang <= 15;
}

// Fungsi pembantu untuk memvalidasi server domain email dan typo
function checkEmailDomain(string $email): string {
    $status = "valid";
    $strrchrResult = strrchr($email, "@");

    if ($strrchrResult === false) {
        $status = "invalid_format";
    } else {
        $domain = strtolower(substr($strrchrResult, 1));
        $typoDomains = ['gmail.co', 'gmai.com', 'gamil.com', 'yahho.com', 'yaho.com', 'gmail.con', 'gmail.com.co'];

        if (in_array($domain, $typoDomains, true)) {
            $status = "typo";
        } elseif (!checkdnsrr($domain, "MX") && !checkdnsrr($domain, "A")) {
            $status = "unreachable";
        }
    }

    return $status;
}

// Proses form jika ada request POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validasi CSRF Token
    $submittedToken = $_POST['csrf_token'] ?? null;
    if (!Csrf::validate($submittedToken)) {
        $errorMessage = "Sesi tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman demi keamanan.";
    } else {
        $namaLengkap = trim(filter_input(INPUT_POST, 'nama_lengkap', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));
        $noWhatsapp = trim(filter_input(INPUT_POST, 'no_whatsapp', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        $pinRahasia = is_string($_POST['pin_rahasia'] ?? null) ? trim($_POST['pin_rahasia']) : '';

        if (empty($namaLengkap) || empty($email) || empty($noWhatsapp) || empty($pinRahasia)) {
            $errorMessage = "Semua kolom wajib diisi, termasuk PIN Rahasia.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = "Format email tidak valid.";
        } elseif (strlen($pinRahasia) < 6 || strlen($pinRahasia) > 128) {
            $errorMessage = "PIN Rahasia harus terdiri dari 6 hingga 128 karakter.";
        } else {
            $emailStatus = checkEmailDomain($email);
            if ($emailStatus === "typo") {
                $errorMessage = "Sepertinya ada salah ketik pada domain email Anda. Apakah maksud Anda @gmail.com atau @yahoo.com?";
            } elseif ($emailStatus === "unreachable") {
                $errorMessage = "Domain email tidak valid atau tidak dapat menerima pesan.";
            } elseif (!isValidWaFormat($noWhatsapp)) {
                $errorMessage = "Format nomor WhatsApp tidak valid (harus diawali 08 atau 628, dan berisi 10-15 angka).";
            } else {
                try {
                    $pdo = getDbConnection();

                    $affiliates = new AffiliateRepository($pdo);
                    $existingUser = $affiliates->findByEmail($email);
                    
                    if ($existingUser) {
                        $errorMessage = "Alamat email ini sudah terdaftar sebagai afiliator. Silakan gunakan email lain.";
                    } else {
                        $cleanName = preg_replace('/[^a-zA-Z]/', '', $namaLengkap);
                        if (empty($cleanName)) {
                            $cleanName = "HPI";
                        }
                        
                        $prefix = strtoupper(substr($cleanName, 0, 3));
                        // Menggunakan random_int untuk kriptografi yang lebih aman (SonarQube requirement)
                        $kodeReferral = $prefix . random_int(1000, 9999);
                        
                        // Enkripsi PIN Rahasia menggunakan standar keamanan PHP (Bcrypt)
                        $hashedPin = password_hash($pinRahasia, PASSWORD_DEFAULT);

                        $affiliates->register($namaLengkap, $email, $noWhatsapp, $kodeReferral, $hashedPin);

                        $successMessage = "Pendaftaran berhasil! Silakan simpan detail afiliasi Anda.";
                        
                        $baseUrl = appBaseUrl();
                        $referralLink = $baseUrl . "/r.php?c=" . urlencode($kodeReferral);
                        $contohLinkAcara = $baseUrl . "/peserta_daftar.php/[KODE_ACARA]/" . urlencode($kodeReferral);

                        // Perbaikan penulisan string (String Concatenation fix) untuk menghindari syntax error
                        $teksWa = "Halo! Ini adalah data Afiliasi HPII Banten saya:\n\n";
                        $teksWa .= "*Kode Afiliator:* " . $kodeReferral . "\n";
                        $teksWa .= "*Format Link Acara:* " . $contohLinkAcara . "\n\n";
                        $teksWa .= "Ganti [KODE_ACARA] sesuai kode yang tertera di web " . $baseUrl . "/acara_list.php\n";
                        $teksWa .= "Silakan simpan pesan ini secara aman.";
                        
                        $nomorWaFormatted = AppFormatters::whatsappNumber($noWhatsapp);
                        $waLink = "https://wa.me/" . $nomorWaFormatted . "?text=" . rawurlencode($teksWa);
                    }
                } catch (PDOException $e) {
                    error_log("Kesalahan pendaftaran afiliator: " . $e->getMessage());
                    $errorMessage = "Terjadi kesalahan pada sistem database. Silakan coba beberapa saat lagi.";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Afiliator - HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .site-nav { font-family: 'DM Sans', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 min-h-screen flex flex-col antialiased text-slate-800 selection:bg-blue-200">

    <?php $currentPublicPage = 'afiliasi'; include APP_ROOT . '/app/views/partials/public_nav.php'; ?>

    <main class="flex-grow flex items-center justify-center p-4 py-12">
        <div class="bg-white w-full max-w-md rounded-3xl shadow-xl border border-slate-100 p-8">
            <div class="text-center mb-8">
                <img src="assets/logo-hpii.png" alt="Logo HPII" class="h-16 w-auto mx-auto mb-4">
                <h1 class="text-2xl font-extrabold text-slate-900">Program Afiliasi</h1>
                <p class="text-slate-500 text-sm mt-2">Daftar untuk mendapatkan kode promo Anda</p>
            </div>

            <?php if (!empty($errorMessage)): ?>
                <div class="bg-red-50 text-red-600 p-4 rounded-xl text-sm mb-6 border border-red-100">
                    <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($successMessage)): ?>
                <div class="bg-green-50 text-green-700 p-6 rounded-2xl mb-6 border border-green-200 text-center">
                    <p class="font-bold mb-4"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></p>
                    
                    <p class="text-sm mb-1 text-slate-600">Kode Afiliator Anda:</p>
                    <div class="bg-white border border-green-300 px-6 py-3 rounded-xl flex items-center justify-between mb-4 shadow-sm gap-4">
                        <span class="text-2xl font-extrabold text-green-700 tracking-widest" id="teksKode"><?= htmlspecialchars($kodeReferral, ENT_QUOTES, 'UTF-8') ?></span>
                        <button type="button" onclick="salinTeks('teksKode', this)" class="text-xs bg-green-100 hover:bg-green-200 text-green-800 font-bold py-1.5 px-3 rounded-lg transition-colors border border-green-300">
                            Salin
                        </button>
                    </div>
                    
                    <p class="text-sm mb-2 text-slate-600 font-semibold text-left">2. Link Khusus Acara</p>
                    <div class="bg-green-100 p-3 rounded-lg border border-green-200 mb-6">
                        <p class="text-[11px] text-green-800 mb-2 leading-relaxed text-left">Anda bisa menyisipkan kode Anda langsung ke link pendaftaran acara (Ganti KODE-ACARA dengan kode acara yang valid):</p>
                        <div class="flex items-center justify-between gap-2">
                            <code class="text-[11px] text-green-900 bg-green-200 px-2 py-1.5 rounded block break-all shadow-inner text-left flex-1" id="teksLinkAcara"><?= htmlspecialchars($contohLinkAcara, ENT_QUOTES, 'UTF-8') ?></code>
                            <button type="button" onclick="salinTeks('teksLinkAcara', this)" class="text-xs bg-green-200 hover:bg-green-300 text-green-900 font-bold py-1.5 px-3 rounded-lg transition-colors border border-green-400 shrink-0">
                                Salin
                            </button>
                        </div>
                    </div>

                    <a href="<?= htmlspecialchars($waLink, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="w-full flex items-center justify-center gap-2 bg-[#25D366] text-white font-bold py-3.5 rounded-xl hover:bg-[#128C7E] transition-colors shadow-lg shadow-green-200 mt-2">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51a12.8 12.8 0 0 0-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>
                        Kirim ke WhatsApp Saya
                    </a>

                    <a href="acara_list.php" class="mt-6 inline-block text-sm text-green-700 font-bold hover:underline transition-all">Lihat list acara</a>
                </div>
            <?php else: ?>
                <form action="affiliator_daftar.php" method="POST" class="space-y-5" id="formAfiliator">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                    
                    <div>
                        <label for="nama_lengkap" class="block text-sm font-semibold text-slate-700 mb-1">Nama Lengkap</label>
                        <input type="text" id="nama_lengkap" name="nama_lengkap" required class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition-all" placeholder="Masukkan nama Anda">
                    </div>
                    <div>
                        <label for="email" class="block text-sm font-semibold text-slate-700 mb-1">Alamat Email</label>
                        <input type="email" id="email" name="email" required class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition-all" placeholder="email@contoh.com">
                        <p id="error_email" class="text-red-500 text-xs mt-1.5 font-medium hidden"></p>
                    </div>
                    <div>
                        <label for="no_whatsapp" class="block text-sm font-semibold text-slate-700 mb-1">Nomor WhatsApp Aktif</label>
                        <input type="text" id="no_whatsapp" name="no_whatsapp" required placeholder="0812xxxxxx" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition-all">
                        <p id="error_wa" class="text-red-500 text-xs mt-1.5 font-medium hidden"></p>
                    </div>
                    <div>
                        <label for="pin_rahasia" class="block text-sm font-semibold text-slate-700 mb-1">PIN Rahasia (Untuk Login)</label>
                        <input type="password" id="pin_rahasia" name="pin_rahasia" required minlength="6" placeholder="Minimal 6 karakter" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none transition-all">
                        <p class="text-[11px] text-slate-500 mt-1">Gunakan PIN ini nanti untuk masuk ke Dasbor Afiliator Anda.</p>
                    </div>
                    
                    <button type="submit" id="btnSubmit" class="w-full bg-blue-600 text-white font-bold py-3.5 rounded-xl hover:bg-blue-700 transition-colors shadow-lg shadow-blue-200 mt-4 disabled:opacity-50 disabled:cursor-not-allowed">
                        Daftar Sebagai Afiliator
                    </button>
                </form>
            <?php endif; ?>
            
            <div class="mt-8 pt-6 border-t border-slate-100 text-center flex flex-col space-y-4">
                <a href="dashboard_affiliator.php" class="text-sm font-bold text-blue-600 hover:text-blue-800 transition-colors">
                    Sudah Terdaftar? Masuk Dashboard &rarr;
                </a>
                <?php if (empty($successMessage)): ?>
                <a href="index.php" class="text-sm text-slate-500 hover:text-slate-800 transition-colors font-semibold">&larr; Kembali ke Beranda Utama</a>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const btn = document.getElementById('menu-toggle');
            const menu = document.getElementById('mobile-menu');
            const icon = document.getElementById('menu-icon');

            if (btn && menu && icon) {
                btn.addEventListener('click', () => {
                    if (menu.classList.contains('max-h-0')) {
                        menu.classList.remove('max-h-0', 'opacity-0');
                        menu.classList.add('max-h-[500px]', 'opacity-100');
                        icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>';
                        btn.setAttribute('aria-expanded', 'true');
                    } else {
                        menu.classList.add('max-h-0', 'opacity-0');
                        menu.classList.remove('max-h-[500px]', 'opacity-100');
                        icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path>';
                        btn.setAttribute('aria-expanded', 'false');
                    }
                });
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            const emailInput = document.getElementById('email');
            const waInput = document.getElementById('no_whatsapp');
            const pinInput = document.getElementById('pin_rahasia');
            const submitBtn = document.getElementById('btnSubmit');

            if (!emailInput || !waInput || !pinInput || !submitBtn) return;

            const emailError = document.getElementById('error_email');
            const waError = document.getElementById('error_wa');
            const typoDomains = ['gmail.co', 'gmai.com', 'gamil.com', 'yahho.com', 'yaho.com', 'gmail.con', 'gmail.com.co'];

            function showError(inputEl, errorEl, msg) {
                inputEl.classList.remove('border-slate-200', 'focus:ring-blue-600', 'focus:border-blue-600');
                inputEl.classList.add('border-red-500', 'focus:ring-red-500', 'focus:border-red-500');
                errorEl.textContent = msg;
                errorEl.classList.remove('hidden');
            }

            function clearError(inputEl, errorEl) {
                inputEl.classList.remove('border-red-500', 'focus:ring-red-500', 'focus:border-red-500');
                inputEl.classList.add('border-slate-200', 'focus:ring-blue-600', 'focus:border-blue-600');
                errorEl.classList.add('hidden');
                errorEl.textContent = '';
            }

            function validateEmail() {
                let val = emailInput.value.trim();
                if (val === '') {
                    clearError(emailInput, emailError);
                    return false;
                }
                
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(val)) {
                    showError(emailInput, emailError, 'Format email tidak valid.');
                    return false;
                }

                const parts = val.split('@');
                if (parts.length === 2) {
                    const domain = parts[1].toLowerCase();
                    if (typoDomains.includes(domain)) {
                        showError(emailInput, emailError, 'Sepertinya ada salah ketik. Maksud Anda @gmail.com atau @yahoo.com?');
                        return false;
                    }
                }

                clearError(emailInput, emailError);
                return true;
            }

            function validateWa() {
                let val = waInput.value.trim();
                if (val === '') {
                    clearError(waInput, waError);
                    return false;
                }

                let cleanVal = val.replace(/\D/g, '');
                if (!/^(08|628)/.test(cleanVal)) {
                    showError(waInput, waError, 'Nomor harus diawali 08 atau 628.');
                    return false;
                }
                
                if (cleanVal.length < 10 || cleanVal.length > 15) {
                    showError(waInput, waError, 'Panjang nomor harus 10-15 angka.');
                    return false;
                }

                clearError(waInput, waError);
                return true;
            }
            
            function validatePin() {
                return pinInput.value.trim().length >= 6;
            }

            function checkFormValidity() {
                const isEmailFilledAndValid = emailInput.value.trim() !== '' && validateEmail();
                const isWaFilledAndValid = waInput.value.trim() !== '' && validateWa();
                const isPinValid = validatePin();
                
                if (isEmailFilledAndValid && isWaFilledAndValid && isPinValid) {
                    submitBtn.disabled = false;
                } else {
                    submitBtn.disabled = true;
                }
            }

            emailInput.addEventListener('input', checkFormValidity);
            waInput.addEventListener('input', checkFormValidity);
            pinInput.addEventListener('input', checkFormValidity);
            checkFormValidity();
        });

        function salinTeks(elementId, btnElement) {
            const teksYangAkanDisalin = document.getElementById(elementId).innerText;
            
            navigator.clipboard.writeText(teksYangAkanDisalin).then(function() {
                const teksAsli = btnElement.innerText;
                btnElement.innerText = 'Tersalin!';
                btnElement.classList.add('bg-blue-500', 'text-white', 'border-blue-600');
                btnElement.classList.remove('bg-green-100', 'text-green-800', 'bg-slate-100', 'text-slate-700', 'bg-green-200', 'text-green-900');
                
                setTimeout(function() {
                    btnElement.innerText = teksAsli;
                    btnElement.classList.remove('bg-blue-500', 'text-white', 'border-blue-600');
                    if (elementId === 'teksKode') {
                        btnElement.classList.add('bg-green-100', 'text-green-800');
                    } else if (elementId === 'teksLinkGlobal') {
                        btnElement.classList.add('bg-slate-100', 'text-slate-700');
                    } else {
                        btnElement.classList.add('bg-green-200', 'text-green-900');
                    }
                }, 2000);
            }).catch(function(err) {
                console.error('Gagal menyalin teks: ', err);
                alert('Gagal menyalin. Silakan salin secara manual.');
            });
        }
    </script>
</body>
</html>