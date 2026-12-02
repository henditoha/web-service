<?php
// dashboard_affiliator.php

require_once APP_ROOT . '/config.php';
Session::start();

$errorMessage = '';
$successMessage = '';

// Generate CSRF Token untuk keamanan form update rekening
Csrf::token();

try {
    $pdo = getDbConnection();

    // PROSES LOGOUT
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout_affiliator') {
        if (!Csrf::validateRequest()) {
            http_response_code(403);
            exit('Permintaan logout tidak valid.');
        }
        unset($_SESSION['affiliator_id']);
        unset($_SESSION['affiliator_nama']);
        Session::regenerate();
        header("Location: dashboard_affiliator.php");
        exit();
    }

    // PROSES LOGIN AFILIATOR (VERIFIKASI PIN RAHASIA)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_affiliator'])) {
        if (!Csrf::validateRequest()) {
            $errorMessage = "Validasi token keamanan gagal. Silakan muat ulang halaman.";
        } else {
            $identifier = trim(filter_input(INPUT_POST, 'identifier', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
            $pinRahasia = is_string($_POST['pin_rahasia'] ?? null) ? trim($_POST['pin_rahasia']) : '';

            if (empty($identifier) || empty($pinRahasia)) {
                $errorMessage = "Email/No.WA dan PIN Rahasia wajib diisi.";
            } elseif (LoginRateLimiter::isBlocked('affiliate', strtolower($identifier))) {
                $errorMessage = "Terlalu banyak percobaan masuk. Silakan tunggu 15 menit.";
            } else {
                $waFormatted = AppFormatters::whatsappNumber($identifier);

                $affiliator = (new AffiliateRepository($pdo))->findForLogin($identifier, $waFormatted);

                $pinIsValid = $affiliator && password_verify($pinRahasia, $affiliator['pin_rahasia']);
                $legacyPin = htmlspecialchars($pinRahasia, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $legacyPinIsValid = !$pinIsValid && $affiliator
                    && password_verify($legacyPin, $affiliator['pin_rahasia']);

                if ($pinIsValid || $legacyPinIsValid) {
                    if ($legacyPinIsValid) {
                        (new AffiliateRepository($pdo))->updatePinHash(
                            (int)$affiliator['id'],
                            password_hash($pinRahasia, PASSWORD_DEFAULT)
                        );
                    }
                    LoginRateLimiter::clear('affiliate', strtolower($identifier));
                    Session::regenerate();
                    $_SESSION['affiliator_id'] = $affiliator['id'];
                    $_SESSION['affiliator_nama'] = $affiliator['nama_lengkap'];
                    header("Location: dashboard_affiliator.php");
                    exit();
                } else {
                    LoginRateLimiter::recordFailure('affiliate', strtolower($identifier));
                    $errorMessage = "Kredensial tidak valid. Periksa kembali Email/WA dan PIN Rahasia Anda.";
                }
            }
        }
    }

    // PROSES UPDATE REKENING AFILIATOR
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_rekening']) && isset($_SESSION['affiliator_id'])) {
        $csrfToken = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS);

        if (!$csrfToken || !Csrf::validate($csrfToken)) {
            $errorMessage = "Validasi token keamanan gagal. Silakan coba lagi.";
        } else {
            $namaBank = trim(filter_input(INPUT_POST, 'nama_bank', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
            $noRek = trim(filter_input(INPUT_POST, 'no_rek', FILTER_SANITIZE_FULL_SPECIAL_CHARS));
            $namaPemilik = trim(filter_input(INPUT_POST, 'nama_pemilik', FILTER_SANITIZE_FULL_SPECIAL_CHARS));

            if (empty($namaBank) || empty($noRek) || empty($namaPemilik)) {
                $errorMessage = "Semua kolom data rekening wajib diisi.";
            } else {
                (new AffiliateRepository($pdo))->updateBankDetails(
                    (int)$_SESSION['affiliator_id'],
                    $namaBank,
                    $noRek,
                    $namaPemilik
                );
                $successMessage = "Data rekening pencairan Anda berhasil diperbarui!";
            }
        }
    }

    // JIKA SUDAH LOGIN: AMBIL DATA DASBOR
    if (isset($_SESSION['affiliator_id'])) {
        $idAff = (int)$_SESSION['affiliator_id'];

        // Ambil Metrik Utama dan Data Rekening
        $affiliates = new AffiliateRepository($pdo);
        $stats = $affiliates->findDashboardStats($idAff);

        $totalKomisi = (int)($stats['total_komisi'] ?? 0);
        $totalDibayar = (int)($stats['total_dibayar'] ?? 0);
        $sisaSaldo = $totalKomisi - $totalDibayar;

        $readDashboardQuery = static function (string $key): string {
            $value = $_GET[$key] ?? '';

            return is_string($value) ? mb_substr(trim($value), 0, 100) : '';
        };
        $readDashboardPage = static function (string $key): int {
            $value = $_GET[$key] ?? null;
            $page = is_scalar($value) ? filter_var((string)$value, FILTER_VALIDATE_INT) : false;

            return $page === false ? 1 : max(1, $page);
        };
        $readDashboardPageSize = static function (string $key): int {
            $value = $_GET[$key] ?? null;
            $pageSize = is_scalar($value) ? filter_var((string)$value, FILTER_VALIDATE_INT) : false;

            return in_array($pageSize, [10, 25, 50, 100], true) ? $pageSize : 10;
        };

        $referralSearch = $readDashboardQuery('referral_search');
        $referralStatus = $readDashboardQuery('referral_status');
        if (!in_array($referralStatus, ['all', 'paid', 'pending'], true)) {
            $referralStatus = 'all';
        }
        $referralPageSize = $readDashboardPageSize('referral_size');
        $referralTotal = $affiliates->countParticipants($idAff, $referralSearch, $referralStatus);
        $referralPageCount = max(1, (int)ceil($referralTotal / $referralPageSize));
        $referralPage = min($readDashboardPage('referral_page'), $referralPageCount);
        $daftarPeserta = $affiliates->findParticipants(
            $idAff,
            $referralSearch,
            $referralStatus,
            $referralPageSize,
            ($referralPage - 1) * $referralPageSize
        );

        $payoutSearch = $readDashboardQuery('payout_search');
        $payoutProofFilter = $readDashboardQuery('payout_proof');
        if (!in_array($payoutProofFilter, ['all', 'available', 'missing'], true)) {
            $payoutProofFilter = 'all';
        }
        $payoutPageSize = $readDashboardPageSize('payout_size');
        $payoutTotal = $affiliates->countPayouts($idAff, $payoutSearch, $payoutProofFilter);
        $payoutPageCount = max(1, (int)ceil($payoutTotal / $payoutPageSize));
        $payoutPage = min($readDashboardPage('payout_page'), $payoutPageCount);
        $riwayatPencairan = $affiliates->findPayouts(
            $idAff,
            $payoutSearch,
            $payoutProofFilter,
            $payoutPageSize,
            ($payoutPage - 1) * $payoutPageSize
        );

        $queryKeys = [
            'referral_search', 'referral_status', 'referral_size', 'referral_page',
            'payout_search', 'payout_proof', 'payout_size', 'payout_page',
        ];
        $dashboardQuery = [];
        foreach ($queryKeys as $queryKey) {
            if (isset($_GET[$queryKey]) && is_scalar($_GET[$queryKey])) {
                $dashboardQuery[$queryKey] = (string)$_GET[$queryKey];
            }
        }
        $paginationUrl = static function (array $overrides) use ($dashboardQuery): string {
            return 'dashboard_affiliator.php?' . http_build_query(array_merge($dashboardQuery, $overrides));
        };

        $referralFirstItem = $referralTotal === 0 ? 0 : (($referralPage - 1) * $referralPageSize) + 1;
        $referralLastItem = min($referralPage * $referralPageSize, $referralTotal);
        $payoutFirstItem = $payoutTotal === 0 ? 0 : (($payoutPage - 1) * $payoutPageSize) + 1;
        $payoutLastItem = min($payoutPage * $payoutPageSize, $payoutTotal);
        $acaraAktif = $affiliates->findActiveEvents();

        $baseUrl = appBaseUrl();
    }

} catch (PDOException $e) {
    error_log("Kesalahan sistem afiliator: " . $e->getMessage());
    $errorMessage = "Sistem sedang mengalami gangguan teknis.";
}
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dasbor Afiliator | HPII Banten</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Library QR Code CDN -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Lora:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        .affiliate-dashboard { background: #f5f3ed; color: #1d2b37; font-family: 'DM Sans', sans-serif; }
        .affiliate-dashboard h1, .affiliate-dashboard h2, .affiliate-dashboard h3 { font-family: 'Lora', Georgia, serif; }
        .affiliate-dashboard .affiliate-site-nav { background: rgba(255,255,255,.95); border-color: #e4e1d8; box-shadow: none; }
        .affiliate-dashboard .affiliate-topbar { background: #fff; border-color: #e4e1d8; box-shadow: none; }
        .affiliate-dashboard .affiliate-login-card { border: 1px solid #e4e1d8; border-radius: 0; box-shadow: none; }
        .affiliate-sidebar { background: #f5f3ed; border-color: #e4e1d8; }
        .affiliate-sidebar .affiliate-menu-link { display: flex; align-items: center; gap: .75rem; border-left: 2px solid transparent; padding: .8rem .9rem; color: #53616b; font-size: .875rem; font-weight: 600; transition: background .18s ease, color .18s ease; }
        .affiliate-sidebar .affiliate-menu-link:hover { background: #fff; color: #1d2b37; }
        .affiliate-sidebar .affiliate-menu-link.active { background: #20394a; border-left-color: #bd3437; color: #fff; }
        .affiliate-topbar { z-index: 30; }
        .affiliate-footer { background: #fff; border-color: #e4e1d8; }
        #affiliate-content { background: #f5f3ed; }
        @media (max-width: 1023px) {
            #affiliate-main { min-height: 100vh; height: auto; overflow: visible; }
            #affiliate-content { overflow: visible; }
            .affiliate-app { min-height: 100vh; }
        }
        .affiliate-dashboard #tour-metrik > div,
        .affiliate-dashboard #tour-promo,
        .affiliate-dashboard #tour-rekening,
        .affiliate-dashboard #tour-riwayat > section { border-color: #e4e1d8; border-radius: 0; box-shadow: none; }
        .affiliate-dashboard #tour-promo > div:first-child,
        .affiliate-dashboard #tour-rekening > div:first-child,
        .affiliate-dashboard #tour-riwayat > section > div:first-child { background: #f5f3ed; border-color: #e4e1d8; }
        .affiliate-dashboard .bg-blue-600, .affiliate-dashboard .bg-blue-700,
        .affiliate-dashboard .bg-indigo-600, .affiliate-dashboard .bg-indigo-700 { background-color: #20394a; }
        .affiliate-dashboard .text-blue-600, .affiliate-dashboard .text-blue-700,
        .affiliate-dashboard .text-indigo-600, .affiliate-dashboard .text-indigo-700 { color: #17608a; }

        .tour-highlight {
            position: relative;
            z-index: 60 !important;
            background-color: white !important;
            border-radius: 0.75rem;
            box-shadow: 0 0 0 9999px rgba(15, 23, 42, 0.75), 0 0 15px rgba(255,255,255,0.5) !important;
            pointer-events: auto !important;
            transition: all 0.3s ease;
        }
    </style>
</head>
<body class="affiliate-dashboard text-slate-800 antialiased min-h-screen flex flex-col selection:bg-blue-200">

<?php if (!isset($_SESSION['affiliator_id'])): ?>

    <nav class="site-nav affiliate-site-nav sticky top-0 z-50 border-b border-slate-200 bg-white/95 backdrop-blur transition-colors">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-20">
                <a href="index.php" class="flex items-center space-x-3 hover:opacity-80 transition-opacity group">
                    <img src="assets/logo-hpii.png" alt="Logo HPII" class="h-11 w-auto">
                    <span class="font-extrabold text-lg tracking-tight text-slate-800">HPII <span class="font-semibold text-slate-500">Banten</span></span>
                </a>
                <div class="hidden items-center gap-5 text-sm font-semibold lg:flex xl:gap-7">
                    <a href="index.php#tentang-kami" class="text-slate-600 transition-colors hover:text-red-700">Tentang</a>
                    <a href="index.php#produk" class="text-slate-600 transition-colors hover:text-red-700">Produk</a>
                    <a href="index.php#solusi" class="text-slate-600 transition-colors hover:text-red-700">Solusi</a>
                    <a href="index.php#edukasi" class="text-slate-600 transition-colors hover:text-red-700">Publikasi</a>
                    <a href="acara_list.php" class="text-slate-600 transition-colors hover:text-red-700">Agenda</a>
                    <a href="affiliator_daftar.php" class="border-b-2 border-red-700 py-7 font-bold text-red-700" aria-current="page">Afiliasi</a>
                </div>
                <div class="hidden shrink-0 items-center gap-2 lg:flex">
                    <a href="membership_register.php" class="px-3 py-2 text-sm font-semibold text-slate-700 transition-colors hover:text-red-700">Keanggotaan</a>
                    <a href="login.php" class="bg-slate-800 px-5 py-3 text-sm font-bold text-white transition-colors hover:bg-red-800">Masuk Portal <span aria-hidden="true">&rarr;</span></a>
                </div>
                <div class="lg:hidden flex items-center">
                    <button id="menu-toggle" type="button" class="text-slate-600 transition-colors hover:text-red-700 focus:outline-none p-2" aria-label="Buka menu navigasi" aria-controls="mobile-menu" aria-expanded="false">
                        <svg id="menu-icon" class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path></svg>
                    </button>
                </div>
            </div>
            <div id="mobile-menu" class="overflow-hidden transition-all duration-300 lg:hidden max-h-0 opacity-0">
                <div class="flex flex-col gap-1 border-t border-slate-200 px-2 pb-5 pt-3">
                    <a href="index.php#tentang-kami" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Tentang</a>
                    <a href="index.php#produk" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Produk</a>
                    <a href="index.php#solusi" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Solusi</a>
                    <a href="index.php#edukasi" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Publikasi</a>
                    <a href="acara_list.php" class="py-2 text-sm font-semibold text-slate-600 hover:text-red-700">Agenda</a>
                    <a href="affiliator_daftar.php" class="py-2 text-sm font-bold text-red-700" aria-current="page">Afiliasi</a>
                    <div class="mt-2 grid grid-cols-2 gap-2 border-t border-slate-200 pt-4">
                        <a href="membership_register.php" class="border border-slate-300 px-3 py-3 text-center text-sm font-semibold text-slate-700">Keanggotaan</a>
                        <a href="login.php" class="bg-slate-800 px-3 py-3 text-center text-sm font-bold text-white">Masuk Portal</a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <main class="flex-grow flex items-center justify-center p-4 relative overflow-hidden py-10">
        <div class="affiliate-login-card bg-white w-full max-w-sm p-6 relative z-10">
            <div class="text-center mb-6">
                <img src="assets/logo-hpii.png" alt="Logo HPII Banten" class="h-12 w-auto mx-auto mb-3">
                <h1 class="text-xl font-extrabold text-slate-900">Portal Afiliator</h1>
                <p class="text-slate-500 text-xs mt-1">Masuk untuk melihat performa komisi Anda.</p>
            </div>

            <?php if (!empty($errorMessage)): ?>
                <div class="bg-red-50 text-red-600 p-3 rounded-lg text-xs mb-5 border border-red-100 text-center font-medium">
                    <?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form action="dashboard_affiliator.php" method="POST" class="space-y-4">
                <input type="hidden" name="login_affiliator" value="1">
               <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">
                <div>
                    <label for="identifier" class="block text-xs font-semibold text-slate-700 mb-1">Email / No. WhatsApp</label>
                    <input type="text" id="identifier" name="identifier" required class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none text-sm transition-all bg-slate-50 focus:bg-white" placeholder="Contoh: 0812xxx">
                </div>
                <div>
                    <label for="pin_rahasia" class="block text-xs font-semibold text-slate-700 mb-1">PIN Rahasia</label>
                    <div class="relative">
                        <input type="password" id="pin_rahasia" name="pin_rahasia" required class="w-full px-3 py-2 pr-10 rounded-lg border border-slate-200 focus:ring-2 focus:ring-blue-600 focus:border-blue-600 outline-none text-sm transition-all bg-slate-50 focus:bg-white tracking-widest" placeholder="••••••">
                        <button type="button" id="togglePin" class="absolute inset-y-0 right-0 flex items-center pr-3 text-slate-400 hover:text-blue-600 transition-colors focus:outline-none">
                            <svg id="eyeIcon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                            </svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="w-full bg-blue-600 text-white font-bold py-2.5 rounded-lg text-sm hover:bg-blue-700 transition-colors shadow-md mt-2">
                    Masuk Dasbor
                </button>
            </form>

            <div class="mt-6 pt-5 border-t border-slate-100 text-center flex flex-col space-y-3">
                <a href="affiliator_daftar.php" class="text-xs font-bold text-blue-600 hover:underline">Belum punya akun? Daftar Afiliator</a>
                <a href="index.php" class="text-xs text-slate-500 hover:text-slate-800">&larr; Kembali ke Beranda</a>
            </div>
        </div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Script untuk Toggle Password
            const pinInput = document.getElementById('pin_rahasia');
            const togglePinBtn = document.getElementById('togglePin');
            const eyeIcon = document.getElementById('eyeIcon');

            if (pinInput && togglePinBtn) {
                togglePinBtn.addEventListener('click', function() {
                    const type = pinInput.getAttribute('type') === 'password' ? 'text' : 'password';
                    pinInput.setAttribute('type', type);

                    if (type === 'text') {
                        eyeIcon.innerHTML = `
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path>
                        `;
                    } else {
                        eyeIcon.innerHTML = `
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                        `;
                    }
                });
            }

            const btn = document.getElementById('menu-toggle');
            const menu = document.getElementById('mobile-menu');
            const icon = document.getElementById('menu-icon');
            if (btn && menu && icon) {
                btn.addEventListener('click', () => {
                    menu.classList.toggle('max-h-0');
                    menu.classList.toggle('opacity-0');
                    menu.classList.toggle('max-h-[500px]');
                    menu.classList.toggle('opacity-100');
                    const isExpanded = !menu.classList.contains('max-h-0');
                    btn.setAttribute('aria-expanded', String(isExpanded));
                    icon.innerHTML = isExpanded
                        ? '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>'
                        : '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16m-7 6h7"></path>';
                });
            }
        });
    </script>

<?php else: ?>

    <div class="affiliate-app flex min-h-screen">
        <div id="affiliate-sidebar-overlay" class="fixed inset-0 z-40 hidden bg-slate-950/50 lg:hidden"></div>
        <aside id="affiliate-sidebar" class="affiliate-sidebar fixed inset-y-0 left-0 z-50 flex h-screen w-64 -translate-x-full flex-col border-r transition-transform duration-200 lg:sticky lg:top-0 lg:translate-x-0">
            <div class="flex h-20 shrink-0 items-center gap-3 border-b border-slate-200 px-5">
                <img src="assets/logo-hpii.png" alt="Logo HPII Banten" class="h-10 w-10 object-contain">
                <div>
                    <p class="font-bold text-slate-800">HPII Banten</p>
                    <p class="text-xs text-slate-500">Portal Afiliator</p>
                </div>
            </div>
            <nav class="flex-1 space-y-1 overflow-y-auto p-3" aria-label="Menu afiliator">
                <a href="#tour-metrik" class="affiliate-menu-link active" data-affiliate-nav>
                    <span aria-hidden="true">01</span> Ringkasan
                </a>
                <a href="#tour-promo" class="affiliate-menu-link" data-affiliate-nav>
                    <span aria-hidden="true">02</span> Kode &amp; promosi
                </a>
                <a href="#tour-rekening" class="affiliate-menu-link" data-affiliate-nav>
                    <span aria-hidden="true">03</span> Rekening
                </a>
                <a href="#tour-riwayat" class="affiliate-menu-link" data-affiliate-nav>
                    <span aria-hidden="true">04</span> Riwayat
                </a>
            </nav>
            <div class="shrink-0 border-t border-slate-200 p-4">
                <p class="truncate text-sm font-semibold text-slate-800"><?= htmlspecialchars($_SESSION['affiliator_nama'], ENT_QUOTES, 'UTF-8') ?></p>
                <p class="mb-3 text-xs text-slate-500">Mitra afiliator</p>
                <form action="dashboard_affiliator.php" method="post" onsubmit="return confirm('Yakin ingin keluar?');">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="logout_affiliator">
                    <button type="submit" class="block w-full border border-slate-300 px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-white">Keluar</button>
                </form>
                <p class="mt-4 text-[10px] text-slate-500">&copy; <?= date('Y') ?> HPII Banten</p>
            </div>
        </aside>

        <div id="affiliate-main" class="min-w-0 flex-1 flex h-screen flex-col overflow-hidden">
            <header id="affiliate-top" class="affiliate-topbar sticky top-0 flex h-20 shrink-0 items-center justify-between border-b px-4 sm:px-6 lg:px-8">
                <div class="flex items-center gap-3">
                    <button id="affiliate-sidebar-toggle" type="button" class="border border-slate-300 p-2 text-slate-600 hover:bg-slate-50 lg:hidden" aria-label="Buka menu afiliator" aria-controls="affiliate-sidebar" aria-expanded="false">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                    </button>
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-[.13em] text-red-700">Area Mitra HPII</p>
                        <h1 class="text-lg font-bold text-slate-800">Dasbor Afiliator</h1>
                    </div>
                </div>
                <div class="hidden text-right sm:block">
                    <p class="text-sm font-bold text-slate-800"><?= htmlspecialchars($_SESSION['affiliator_nama'], ENT_QUOTES, 'UTF-8') ?></p>
                    <p class="text-xs text-slate-500">Afiliator resmi</p>
                </div>
            </header>

            <main id="affiliate-content" class="flex-1 overflow-y-auto">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 w-full space-y-5">

        <?php if (!empty($successMessage)): ?>
            <div class="bg-green-50 text-green-700 p-3 rounded-lg text-sm border border-green-200 flex items-center shadow-sm">
                <svg class="w-4 h-4 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                <span class="font-medium"><?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($errorMessage)): ?>
            <div class="bg-red-50 text-red-700 p-3 rounded-lg text-sm border border-red-200 flex items-center shadow-sm">
                <svg class="w-4 h-4 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                <span class="font-medium"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endif; ?>

        <div class="flex flex-col sm:flex-row sm:justify-between sm:items-end gap-4 mb-2">
            <div>
                <p class="text-[10px] font-bold uppercase tracking-[.13em] text-red-700 mb-2">Area Mitra HPII</p>
                <h1 class="text-2xl font-bold text-slate-900">Selamat datang, <?= htmlspecialchars(explode(' ', $_SESSION['affiliator_nama'])[0], ENT_QUOTES, 'UTF-8') ?>.</h1>
                <p class="text-sm text-slate-500 mt-2">Pantau referral, tautan acara, dan komisi Anda dari sini.</p>
            </div>
            <button onclick="window.startTour()" class="flex items-center text-xs bg-white text-slate-700 border border-slate-300 px-3 py-2 font-bold hover:bg-slate-50 transition-colors w-full sm:w-auto justify-center">
                <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Panduan Dasbor
            </button>
        </div>

        <div id="tour-metrik" class="grid grid-cols-2 lg:grid-cols-4 gap-4 p-1">
            <div class="bg-white p-4 rounded-xl shadow-sm border border-slate-200 flex justify-between items-center">
                <div>
                    <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-0.5">Trafik / Klik</p>
                    <h3 class="text-xl font-extrabold text-slate-800"><?= number_format($stats['total_klik'] ?? 0, 0, ',', '.') ?></h3>
                </div>
                <div class="p-2 bg-indigo-50 text-indigo-600 rounded-lg">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                </div>
            </div>

            <div class="bg-white p-4 rounded-xl shadow-sm border border-slate-200 flex justify-between items-center">
                <div>
                    <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-0.5">Pendaftar</p>
                    <h3 class="text-xl font-extrabold text-slate-800"><?= number_format($stats['total_pendaftar'] ?? 0, 0, ',', '.') ?></h3>
                </div>
                <div class="p-2 bg-blue-50 text-blue-600 rounded-lg">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                </div>
            </div>

            <div class="bg-white p-4 rounded-xl shadow-sm border border-slate-200 flex justify-between items-center">
                <div>
                    <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-0.5">Tiket Lunas</p>
                    <h3 class="text-xl font-extrabold text-green-600"><?= number_format($stats['pendaftar_lunas'] ?? 0, 0, ',', '.') ?></h3>
                </div>
                <div class="p-2 bg-green-50 text-green-600 rounded-lg">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </div>
            </div>

            <div class="bg-white p-4 rounded-xl shadow-sm border border-blue-300 relative overflow-hidden flex justify-between items-center">
                <div class="absolute -right-2 -bottom-2 w-16 h-16 bg-blue-50 rounded-full z-0"></div>
                <div class="relative z-10">
                    <p class="text-[10px] font-bold text-blue-600 uppercase tracking-wider mb-0.5">Sisa Saldo Komisi</p>
                    <h3 class="text-xl font-extrabold text-slate-900">Rp <?= number_format($sisaSaldo, 0, ',', '.') ?></h3>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

            <div id="tour-promo" class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden flex flex-col">
                <div class="px-5 py-3.5 border-b border-slate-100 bg-slate-50/50">
                    <h2 class="text-sm font-bold text-slate-800">Kode & Link Promosi</h2>
                </div>
                <div class="p-5 flex-grow space-y-4">
                    <div class="flex items-center justify-between bg-slate-50 p-3 rounded-lg border border-slate-200">
                        <div>
                            <span class="text-[10px] text-slate-500 font-bold block uppercase mb-0.5">Kode Referal</span>
                            <span class="text-indigo-700 font-extrabold text-lg tracking-widest"><?= htmlspecialchars($stats['kode_referral'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <button type="button" onclick="copyToClipboard('<?= htmlspecialchars($stats['kode_referral'], ENT_QUOTES, 'UTF-8') ?>', this)" class="bg-white hover:bg-slate-100 text-slate-700 font-bold py-1.5 px-3 rounded-md text-xs transition-colors border border-slate-200 shadow-sm shrink-0">
                            Salin Kode
                        </button>
                    </div>

                    <div>
                        <p class="text-xs font-bold text-slate-700 mb-2">Tautan Pendaftaran Acara Aktif:</p>
                        <?php if(empty($acaraAktif)): ?>
                            <p class="text-xs text-slate-500 italic">Belum ada agenda aktif.</p>
                        <?php else: ?>
                            <div class="space-y-4">
                            <?php foreach($acaraAktif as $ak):
                                $linkAcara = $baseUrl . "/peserta_daftar.php/" . urlencode($ak['kode_acara']) . "/" . urlencode($stats['kode_referral']);
                                $qrId = "qr-" . preg_replace('/[^a-zA-Z0-9]/', '', $ak['kode_acara']);
                            ?>
                                <div class="border border-slate-200 rounded-lg p-3 relative bg-white">
                                    <p class="font-bold text-slate-800 text-xs mb-2 pr-20 line-clamp-1" title="<?= htmlspecialchars($ak['nama_acara'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?= htmlspecialchars($ak['nama_acara'], ENT_QUOTES, 'UTF-8') ?>
                                    </p>

                                    <!-- Bagian Input URL & Tombol Salin -->
                                    <div class="flex gap-2 mb-3">
                                        <input type="text" readonly value="<?= htmlspecialchars($linkAcara, ENT_QUOTES, 'UTF-8') ?>" class="text-[11px] w-full bg-slate-50 border border-slate-200 rounded px-2 py-1.5 text-slate-500 outline-none">
                                        <button type="button" onclick="copyToClipboard('<?= htmlspecialchars($linkAcara, ENT_QUOTES, 'UTF-8') ?>', this)" class="bg-blue-50 hover:bg-blue-100 text-blue-700 font-bold py-1.5 px-3 rounded text-[11px] border border-blue-200 shrink-0 transition-colors">
                                            Salin
                                        </button>
                                    </div>

                                    <!-- Bagian Download QR Code -->
                                    <div class="flex items-center space-x-3 p-2 bg-slate-50/70 border border-slate-100 rounded-lg">
                                        <div id="<?= htmlspecialchars($qrId, ENT_QUOTES, 'UTF-8') ?>" class="p-1 bg-white border border-slate-200 rounded shadow-sm shrink-0" data-link="<?= htmlspecialchars($linkAcara, ENT_QUOTES, 'UTF-8') ?>"></div>
                                        <div>
                                            <p class="text-[11px] font-bold text-slate-700 mb-0.5">QR Code Acara</p>
                                            <p class="text-[9px] text-slate-500 mb-2 leading-snug">Gunakan untuk materi promosi offline atau slide presentasi.</p>
                                            <button type="button" onclick="downloadQR('<?= htmlspecialchars($qrId, ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($ak['kode_acara'], ENT_QUOTES, 'UTF-8') ?>')" class="text-[10px] bg-white text-indigo-600 hover:bg-indigo-50 font-bold py-1 px-2.5 rounded border border-indigo-200 transition-colors flex items-center shadow-sm">
                                                <svg class="w-3 h-3 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                                Download QR
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div id="tour-rekening" class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden flex flex-col">
                <div class="px-5 py-3.5 border-b border-slate-100 bg-slate-50/50 flex justify-between items-center">
                    <h2 class="text-sm font-bold text-slate-800">Informasi Pencairan</h2>
                    <?php if(empty($stats['nama_bank']) || empty($stats['no_rek']) || empty($stats['nama_pemilik'])): ?>
                        <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[9px] font-bold uppercase tracking-wider border border-amber-200">Belum Lengkap</span>
                    <?php else: ?>
                        <span class="px-2 py-0.5 rounded bg-green-100 text-green-800 text-[9px] font-bold uppercase tracking-wider border border-green-200">Sudah Lengkap</span>
                    <?php endif; ?>
                </div>
                <div class="p-5 flex-grow relative">
                    <form action="dashboard_affiliator.php" method="POST" class="h-full flex flex-col space-y-4 relative z-10" id="formRekening">
                        <input type="hidden" name="update_rekening" value="1">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8'); ?>">

                        <div>
                            <label for="nama_bank" class="block text-[11px] font-bold text-slate-500 mb-1 uppercase">Bank / E-Wallet *</label>
                            <input type="text" id="nama_bank" name="nama_bank" value="<?= htmlspecialchars($stats['nama_bank'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required readonly class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none text-sm transition-all read-only:bg-slate-50 read-only:text-slate-600 read-only:border-transparent read-only:focus:ring-0">
                        </div>
                        <div>
                            <label for="no_rek" class="block text-[11px] font-bold text-slate-500 mb-1 uppercase">Nomor Rekening / HP *</label>
                            <input type="text" id="no_rek" name="no_rek" value="<?= htmlspecialchars($stats['no_rek'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required readonly class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none text-sm transition-all read-only:bg-slate-50 read-only:text-slate-600 read-only:border-transparent read-only:focus:ring-0">
                        </div>
                        <div>
                            <label for="nama_pemilik" class="block text-[11px] font-bold text-slate-500 mb-1 uppercase">Nama Pemilik *</label>
                            <input type="text" id="nama_pemilik" name="nama_pemilik" value="<?= htmlspecialchars($stats['nama_pemilik'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required readonly class="w-full px-3 py-2 rounded-lg border border-slate-200 focus:ring-2 focus:ring-blue-600 outline-none text-sm transition-all read-only:bg-slate-50 read-only:text-slate-600 read-only:border-transparent read-only:focus:ring-0">
                        </div>

                        <div class="mt-auto pt-2 flex justify-end">
                            <button type="button" id="btnEditRekening" class="bg-indigo-50 text-indigo-700 border border-indigo-200 font-bold py-2 px-4 rounded-lg text-xs hover:bg-indigo-100 transition-colors w-full sm:w-auto">
                                Edit Rekening
                            </button>

                            <div id="actionSimpan" class="hidden flex items-center space-x-2 w-full sm:w-auto">
                                <button type="button" id="btnBatalEdit" class="bg-slate-200 text-slate-700 font-bold py-2 px-4 rounded-lg text-xs hover:bg-slate-300 transition-colors flex-1 sm:flex-none">
                                    Batal
                                </button>
                                <button type="submit" id="btnSimpanRekening" class="bg-blue-600 text-white font-bold py-2 px-4 rounded-lg text-xs hover:bg-blue-700 transition-colors shadow-sm flex-1 sm:flex-none">
                                    Simpan Perubahan
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div id="tour-riwayat" class="space-y-5">
            <section class="bg-white border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/50">
                    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-[.13em] text-red-700 mb-1">Aktivitas</p>
                            <h2 class="text-base font-bold text-slate-800">Riwayat Referral</h2>
                        </div>
                        <p class="text-xs text-slate-500">Cari peserta, acara, dan status pembayaran.</p>
                    </div>
                </div>
                <form id="referral-filters" action="dashboard_affiliator.php" method="get" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-3 p-4 border-b border-slate-100">
                    <input type="hidden" name="payout_search" value="<?= htmlspecialchars($payoutSearch, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="payout_proof" value="<?= htmlspecialchars($payoutProofFilter, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="payout_size" value="<?= $payoutPageSize ?>">
                    <input type="hidden" name="payout_page" value="<?= $payoutPage ?>">
                    <label class="text-[11px] font-bold text-slate-600">
                        Cari peserta / acara
                        <input type="search" name="referral_search" value="<?= htmlspecialchars($referralSearch, ENT_QUOTES, 'UTF-8') ?>" maxlength="100" placeholder="Ketik nama atau acara" class="mt-1 w-full border border-slate-200 bg-white px-3 py-2 text-sm font-normal outline-none focus:border-blue-700">
                    </label>
                    <label class="text-[11px] font-bold text-slate-600">
                        Status pembayaran
                        <select name="referral_status" class="mt-1 w-full border border-slate-200 bg-white px-3 py-2 text-sm font-normal outline-none focus:border-blue-700">
                            <option value="all" <?= $referralStatus === 'all' ? 'selected' : '' ?>>Semua status</option>
                            <option value="paid" <?= $referralStatus === 'paid' ? 'selected' : '' ?>>Lunas</option>
                            <option value="pending" <?= $referralStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                        </select>
                    </label>
                    <label class="text-[11px] font-bold text-slate-600">
                        Data per halaman
                        <select name="referral_size" class="mt-1 w-full border border-slate-200 bg-white px-3 py-2 text-sm font-normal outline-none focus:border-blue-700">
                            <?php foreach ([10, 25, 50, 100] as $pageSizeOption): ?>
                                <option value="<?= $pageSizeOption ?>" <?= $referralPageSize === $pageSizeOption ? 'selected' : '' ?>><?= $pageSizeOption ?> baris</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="text-[11px] font-bold text-slate-600">
                        Lompat ke halaman
                        <input type="number" name="referral_page" min="1" max="<?= $referralPageCount ?>" value="<?= $referralPage ?>" class="mt-1 w-full border border-slate-200 bg-white px-3 py-2 text-sm font-normal outline-none focus:border-blue-700">
                    </label>
                    <button type="submit" class="self-end bg-slate-800 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-900">Terapkan</button>
                </form>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px] text-left border-collapse">
                        <thead>
                            <tr class="bg-white text-slate-500 text-[10px] uppercase tracking-wider border-b border-slate-100">
                                <th class="px-4 py-3 font-bold whitespace-nowrap">Tanggal</th>
                                <th class="px-4 py-3 font-bold">Peserta &amp; acara</th>
                                <th class="px-4 py-3 font-bold text-center">Status</th>
                                <th class="px-4 py-3 font-bold text-right">Komisi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            <?php if (empty($daftarPeserta)): ?>
                                <tr>
                                    <td colspan="4" class="p-8 text-center text-slate-500">
                                        <?= $referralTotal === 0 && ($referralSearch !== '' || $referralStatus !== 'all') ? 'Tidak ada referral yang sesuai dengan pencarian.' : 'Belum ada peserta referral.' ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($daftarPeserta as $ps): ?>
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-3 align-middle whitespace-nowrap text-slate-500">
                                            <?= date('d M Y', strtotime($ps['created_at'])) ?>
                                        </td>
                                        <td class="px-4 py-3 align-middle min-w-[180px]">
                                            <p class="font-bold text-slate-800"><?= htmlspecialchars($ps['nama_peserta'], ENT_QUOTES, 'UTF-8') ?></p>
                                            <p class="text-[10px] text-slate-500 truncate max-w-[280px]"><?= htmlspecialchars($ps['nama_acara'], ENT_QUOTES, 'UTF-8') ?></p>
                                        </td>
                                        <td class="px-4 py-3 align-middle text-center whitespace-nowrap">
                                            <?php if ($ps['status_pembayaran'] === 'sudah'): ?>
                                                <span class="text-green-700 font-bold">Lunas</span>
                                                <?php if ($ps['status_pencairan_afiliator'] === 'Sudah Cair'): ?>
                                                    <span class="block text-[9px] text-green-600 mt-0.5">Komisi cair</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-amber-700 font-bold">Pending</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3 align-middle text-right whitespace-nowrap">
                                            <p class="font-bold <?= $ps['status_pembayaran'] === 'sudah' ? 'text-green-700' : 'text-slate-500' ?>">
                                                Rp <?= number_format($ps['fee_afiliator_final'], 0, ',', '.') ?>
                                            </p>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-slate-100 px-4 py-3">
                    <p class="text-xs text-slate-500">Menampilkan <?= $referralFirstItem ?>–<?= $referralLastItem ?> dari <?= $referralTotal ?> referral</p>
                    <div class="flex items-center gap-2">
                        <?php if ($referralPage > 1): ?>
                            <a href="<?= htmlspecialchars($paginationUrl(['referral_page' => $referralPage - 1]), ENT_QUOTES, 'UTF-8') ?>" class="border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Sebelumnya</a>
                        <?php else: ?>
                            <span class="border border-slate-200 px-3 py-2 text-xs text-slate-400">Sebelumnya</span>
                        <?php endif; ?>
                        <span class="text-xs text-slate-600">Halaman <?= $referralPage ?> / <?= $referralPageCount ?></span>
                        <?php if ($referralPage < $referralPageCount): ?>
                            <a href="<?= htmlspecialchars($paginationUrl(['referral_page' => $referralPage + 1]), ENT_QUOTES, 'UTF-8') ?>" class="border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Berikutnya</a>
                        <?php else: ?>
                            <span class="border border-slate-200 px-3 py-2 text-xs text-slate-400">Berikutnya</span>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="bg-white border border-slate-200 overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-100 bg-slate-50/50">
                    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-[.13em] text-red-700 mb-1">Pembayaran</p>
                            <h2 class="text-base font-bold text-slate-800">Riwayat Pencairan</h2>
                        </div>
                        <p class="text-xs text-slate-500">Telusuri nominal dan bukti pencairan.</p>
                    </div>
                </div>
                <form id="payout-filters" action="dashboard_affiliator.php" method="get" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-3 p-4 border-b border-slate-100">
                    <input type="hidden" name="referral_search" value="<?= htmlspecialchars($referralSearch, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="referral_status" value="<?= htmlspecialchars($referralStatus, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="referral_size" value="<?= $referralPageSize ?>">
                    <input type="hidden" name="referral_page" value="<?= $referralPage ?>">
                    <label class="text-[11px] font-bold text-slate-600">
                        Cari tanggal / nominal
                        <input type="search" name="payout_search" value="<?= htmlspecialchars($payoutSearch, ENT_QUOTES, 'UTF-8') ?>" maxlength="100" placeholder="Contoh: 2026 atau 150000" class="mt-1 w-full border border-slate-200 bg-white px-3 py-2 text-sm font-normal outline-none focus:border-blue-700">
                    </label>
                    <label class="text-[11px] font-bold text-slate-600">
                        Bukti transfer
                        <select name="payout_proof" class="mt-1 w-full border border-slate-200 bg-white px-3 py-2 text-sm font-normal outline-none focus:border-blue-700">
                            <option value="all" <?= $payoutProofFilter === 'all' ? 'selected' : '' ?>>Semua bukti</option>
                            <option value="available" <?= $payoutProofFilter === 'available' ? 'selected' : '' ?>>Tersedia</option>
                            <option value="missing" <?= $payoutProofFilter === 'missing' ? 'selected' : '' ?>>Belum tersedia</option>
                        </select>
                    </label>
                    <label class="text-[11px] font-bold text-slate-600">
                        Data per halaman
                        <select name="payout_size" class="mt-1 w-full border border-slate-200 bg-white px-3 py-2 text-sm font-normal outline-none focus:border-blue-700">
                            <?php foreach ([10, 25, 50, 100] as $pageSizeOption): ?>
                                <option value="<?= $pageSizeOption ?>" <?= $payoutPageSize === $pageSizeOption ? 'selected' : '' ?>><?= $pageSizeOption ?> baris</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="text-[11px] font-bold text-slate-600">
                        Lompat ke halaman
                        <input type="number" name="payout_page" min="1" max="<?= $payoutPageCount ?>" value="<?= $payoutPage ?>" class="mt-1 w-full border border-slate-200 bg-white px-3 py-2 text-sm font-normal outline-none focus:border-blue-700">
                    </label>
                    <button type="submit" class="self-end bg-slate-800 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-900">Terapkan</button>
                </form>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[520px] text-left border-collapse">
                        <thead>
                            <tr class="bg-white text-slate-500 text-[10px] uppercase tracking-wider border-b border-slate-100">
                                <th class="px-4 py-3 font-bold whitespace-nowrap">Tanggal pencairan</th>
                                <th class="px-4 py-3 font-bold text-right">Nominal</th>
                                <th class="px-4 py-3 font-bold text-right">Bukti transfer</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            <?php if (empty($riwayatPencairan)): ?>
                                <tr>
                                    <td colspan="3" class="p-8 text-center text-slate-500">
                                        <?= $payoutTotal === 0 && ($payoutSearch !== '' || $payoutProofFilter !== 'all') ? 'Tidak ada pencairan yang sesuai dengan pencarian.' : 'Belum ada pencairan komisi.' ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($riwayatPencairan as $rw): ?>
                                    <tr class="hover:bg-slate-50">
                                        <td class="px-4 py-3 whitespace-nowrap text-slate-600"><?= date('d M Y', strtotime($rw['tanggal_pencairan'])) ?></td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap font-bold text-slate-800">Rp <?= number_format($rw['nominal'], 0, ',', '.') ?></td>
                                        <td class="px-4 py-3 text-right whitespace-nowrap">
                                            <?php if (!empty($rw['bukti_transfer'])): ?>
                                                <button type="button" onclick="showBukti('proof.php?type=payout&amp;id=<?= (int)$rw['id'] ?>', <?= PrivateFiles::isImage((string)$rw['bukti_transfer']) ? 'true' : 'false' ?>)" class="text-xs font-bold text-blue-800 hover:text-red-700">Lihat bukti &rarr;</button>
                                            <?php else: ?>
                                                <span class="text-slate-400">Tidak tersedia</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-t border-slate-100 px-4 py-3">
                    <p class="text-xs text-slate-500">Menampilkan <?= $payoutFirstItem ?>–<?= $payoutLastItem ?> dari <?= $payoutTotal ?> pencairan</p>
                    <div class="flex items-center gap-2">
                        <?php if ($payoutPage > 1): ?>
                            <a href="<?= htmlspecialchars($paginationUrl(['payout_page' => $payoutPage - 1]), ENT_QUOTES, 'UTF-8') ?>" class="border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Sebelumnya</a>
                        <?php else: ?>
                            <span class="border border-slate-200 px-3 py-2 text-xs text-slate-400">Sebelumnya</span>
                        <?php endif; ?>
                        <span class="text-xs text-slate-600">Halaman <?= $payoutPage ?> / <?= $payoutPageCount ?></span>
                        <?php if ($payoutPage < $payoutPageCount): ?>
                            <a href="<?= htmlspecialchars($paginationUrl(['payout_page' => $payoutPage + 1]), ENT_QUOTES, 'UTF-8') ?>" class="border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Berikutnya</a>
                        <?php else: ?>
                            <span class="border border-slate-200 px-3 py-2 text-xs text-slate-400">Berikutnya</span>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
                </div>
            </main>
            <footer class="affiliate-footer shrink-0 border-t px-4 py-4 sm:px-6 lg:px-8">
                <div class="mx-auto flex max-w-7xl flex-col gap-1 text-xs text-slate-500 sm:flex-row sm:items-center sm:justify-between">
                    <span>Himpunan Perawat Informatika Indonesia Provinsi Banten</span>
                    <span>&copy; <?= date('Y') ?> HPII Banten</span>
                </div>
            </footer>
        </div>
    </div>

    <div id="tourOverlay" class="fixed inset-0 bg-slate-900/80 z-50 hidden transition-opacity duration-300 opacity-0 pointer-events-none"></div>

    <div id="tourDialog" class="fixed bottom-6 left-1/2 transform -translate-x-1/2 z-[70] w-[90%] max-w-sm bg-white rounded-2xl shadow-2xl p-5 hidden flex-col transition-all duration-500 opacity-0 translate-y-8">
        <div class="flex items-center mb-3">
            <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center mr-3 shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            </div>
            <h3 id="tourTitle" class="font-extrabold text-slate-800 text-base leading-tight">Selamat Datang!</h3>
        </div>
        <p id="tourText" class="text-sm text-slate-600 mb-5 leading-relaxed">Mari kita keliling sejenak untuk melihat fitur dasbor afiliator Anda.</p>

        <div class="flex justify-between items-center mt-auto pt-4 border-t border-slate-100">
            <button id="tourSkip" class="text-xs font-bold text-slate-400 hover:text-slate-600 transition-colors">Lewati</button>
            <div class="flex space-x-2">
                <span id="tourProgress" class="text-xs font-bold text-slate-300 self-center mr-2">1/4</span>
                <button id="tourPrev" class="text-xs font-bold bg-slate-100 text-slate-600 px-3 py-2 rounded-lg hover:bg-slate-200 transition-colors hidden">Kembali</button>
                <button id="tourNext" class="text-xs font-bold bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 shadow-md shadow-blue-200 transition-colors">Mulai &rarr;</button>
            </div>
        </div>
    </div>

    <div id="buktiModal" class="fixed inset-0 z-[100] hidden bg-slate-900/60 backdrop-blur-sm items-center justify-center p-4 transition-opacity">
        <div class="bg-white rounded-2xl w-full max-w-sm mx-auto overflow-hidden shadow-2xl flex flex-col max-h-[85vh]">
            <div class="flex justify-between items-center p-3 border-b border-slate-100 bg-slate-50">
                <h3 class="font-bold text-slate-800 text-xs">Bukti Transfer</h3>
                <button type="button" onclick="closeBukti()" class="text-slate-400 hover:text-red-500 p-1 rounded-md bg-white border border-slate-200">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <div class="p-3 bg-slate-100 flex-1 overflow-hidden flex justify-center items-center relative min-h-[40vh]">
                <img id="buktiImg" src="" alt="Bukti Transfer" class="hidden w-full h-[50vh] object-contain rounded">
                <iframe id="buktiFrame" src="" class="hidden w-full h-[50vh] rounded border border-slate-200 bg-white" title="Bukti"></iframe>
            </div>
        </div>
    </div>

    <script>
        // IDENTITAS AFILIATOR UNTUK LOCALSTORAGE
        const affId = <?= isset($_SESSION['affiliator_id']) ? (int)$_SESSION['affiliator_id'] : 0 ?>;

        document.addEventListener('DOMContentLoaded', function() {
            const affiliateSidebar = document.getElementById('affiliate-sidebar');
            const sidebarOverlay = document.getElementById('affiliate-sidebar-overlay');
            const sidebarToggle = document.getElementById('affiliate-sidebar-toggle');
            const affiliateMenuLinks = document.querySelectorAll('[data-affiliate-nav]');

            if (affiliateSidebar && sidebarOverlay && sidebarToggle) {
                const closeAffiliateSidebar = function() {
                    affiliateSidebar.classList.add('-translate-x-full');
                    sidebarOverlay.classList.add('hidden');
                    sidebarToggle.setAttribute('aria-expanded', 'false');
                };

                sidebarToggle.setAttribute('aria-expanded', 'false');
                sidebarToggle.addEventListener('click', function() {
                    const isOpen = !affiliateSidebar.classList.contains('-translate-x-full');
                    affiliateSidebar.classList.toggle('-translate-x-full', isOpen);
                    sidebarOverlay.classList.toggle('hidden', isOpen);
                    sidebarToggle.setAttribute('aria-expanded', String(!isOpen));
                });
                sidebarOverlay.addEventListener('click', closeAffiliateSidebar);
                document.addEventListener('keydown', function(event) {
                    if (event.key === 'Escape') closeAffiliateSidebar();
                });

                affiliateMenuLinks.forEach(function(link) {
                    link.addEventListener('click', function() {
                        affiliateMenuLinks.forEach(function(menuLink) {
                            menuLink.classList.remove('active');
                        });
                        link.classList.add('active');
                        if (window.innerWidth < 1024) closeAffiliateSidebar();
                    });
                });
            }

            // 1. Script Fungsi Copy Link / Teks
            window.copyToClipboard = function(text, btnElement) {
                navigator.clipboard.writeText(text).then(function() {
                    const originalText = btnElement.innerText;

                    btnElement.innerText = 'Disalin!';
                    btnElement.classList.add('bg-green-500', 'text-white', 'border-green-600');
                    btnElement.classList.remove('bg-blue-50', 'text-blue-700', 'bg-white', 'text-slate-700');

                    setTimeout(function() {
                        btnElement.innerText = originalText;
                        btnElement.classList.remove('bg-green-500', 'text-white', 'border-green-600');

                        if (originalText.includes('Kode')) {
                            btnElement.classList.add('bg-white', 'text-slate-700');
                        } else {
                            btnElement.classList.add('bg-blue-50', 'text-blue-700');
                        }
                    }, 2000);
                });
            };

            // 2. Script Render & Download QR Code
            if (typeof QRCode !== 'undefined') {
                const qrContainers = document.querySelectorAll('[id^="qr-"]');
                qrContainers.forEach(container => {
                    const link = container.getAttribute('data-link');
                    if (link) {
                        new QRCode(container, {
                            text: link,
                            width: 100, // Ukuran QR Code 100x100
                            height: 100,
                            colorDark : "#0f172a", // Warna Slate-900 Tailwind
                            colorLight : "#ffffff",
                            correctLevel : QRCode.CorrectLevel.H // Resolusi tinggi (H)
                        });
                    }
                });
            }

            window.downloadQR = function(containerId, kodeAcara) {
                const container = document.getElementById(containerId);
                if (!container) return;

                const canvas = container.querySelector('canvas');
                const img = container.querySelector('img');

                let dataUrl = '';
                // Cek canvas terlebih dahulu (browser modern)
                if (canvas && canvas.width > 0) {
                    dataUrl = canvas.toDataURL("image/png");
                }
                // Fallback ke elemen image (browser lawas)
                else if (img && img.src) {
                    dataUrl = img.src;
                }

                if (dataUrl) {
                    const a = document.createElement('a');
                    a.href = dataUrl;
                    a.download = 'QR_Pendaftaran_' + kodeAcara + '.png';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                } else {
                    alert("Sistem sedang memproses QR Code. Silakan coba klik lagi dalam beberapa detik.");
                }
            };

            // 3. Script Modal Bukti Transfer
            window.showBukti = function(url, isImage) {
                const buktiModal = document.getElementById('buktiModal');
                const img = document.getElementById('buktiImg');
                const frame = document.getElementById('buktiFrame');
                if (buktiModal && img && frame) {
                    const timestampedUrl = url + (url.includes('?') ? '&' : '?') + 't=' + new Date().getTime();

                    if (isImage) {
                        img.src = timestampedUrl;
                        img.classList.remove('hidden');
                        frame.classList.add('hidden');
                    } else {
                        frame.src = timestampedUrl;
                        frame.classList.remove('hidden');
                        img.classList.add('hidden');
                    }

                    buktiModal.classList.replace('hidden', 'flex');
                }
            };

            window.closeBukti = function() {
                const buktiModal = document.getElementById('buktiModal');
                const img = document.getElementById('buktiImg');
                const frame = document.getElementById('buktiFrame');
                if (buktiModal && img && frame) {
                    img.src = '';
                    frame.src = '';
                    buktiModal.classList.replace('flex', 'hidden');
                }
            };

            // 4. Script Interaksi Form Edit Rekening
            const btnEdit = document.getElementById('btnEditRekening');
            const actionSimpan = document.getElementById('actionSimpan');
            const btnBatal = document.getElementById('btnBatalEdit');

            const inputBank = document.getElementById('nama_bank');
            const inputRek = document.getElementById('no_rek');
            const inputPemilik = document.getElementById('nama_pemilik');

            if (btnEdit && actionSimpan) {
                let originalBank = inputBank.value;
                let originalRek = inputRek.value;
                let originalPemilik = inputPemilik.value;

                btnEdit.addEventListener('click', function() {
                    inputBank.removeAttribute('readonly');
                    inputRek.removeAttribute('readonly');
                    inputPemilik.removeAttribute('readonly');

                    [inputBank, inputRek, inputPemilik].forEach(el => {
                        el.classList.remove('read-only:border-transparent', 'read-only:bg-slate-50');
                    });

                    btnEdit.classList.add('hidden');
                    actionSimpan.classList.remove('hidden');
                    inputBank.focus();
                });

                btnBatal.addEventListener('click', function() {
                    inputBank.value = originalBank;
                    inputRek.value = originalRek;
                    inputPemilik.value = originalPemilik;

                    inputBank.setAttribute('readonly', true);
                    inputRek.setAttribute('readonly', true);
                    inputPemilik.setAttribute('readonly', true);

                    [inputBank, inputRek, inputPemilik].forEach(el => {
                        el.classList.add('read-only:border-transparent', 'read-only:bg-slate-50');
                    });

                    btnEdit.classList.remove('hidden');
                    actionSimpan.classList.add('hidden');
                });
            }

            // 5. SCRIPT ONBOARDING TOUR (NATIVE)
            window.startTour = function() {
                const overlay = document.getElementById('tourOverlay');
                const dialog = document.getElementById('tourDialog');
                const tTitle = document.getElementById('tourTitle');
                const tText = document.getElementById('tourText');
                const tProgress = document.getElementById('tourProgress');
                const btnNext = document.getElementById('tourNext');
                const btnPrev = document.getElementById('tourPrev');
                const btnSkip = document.getElementById('tourSkip');

                if (!overlay || !dialog) return;

                const tourSteps = [
                    {
                        id: 'tour-metrik',
                        title: 'Metrik Utama',
                        text: 'Di sini Anda bisa memantau jumlah klik tautan, peserta yang mendaftar, tiket yang lunas, dan sisa komisi Anda.'
                    },
                    {
                        id: 'tour-promo',
                        title: 'Kode & Link Anda',
                        text: 'Ini senjata utama Anda! Salin Tautan Pendaftaran di sini dan sebarkan ke grup-grup WhatsApp. Komisi akan otomatis masuk.'
                    },
                    {
                        id: 'tour-rekening',
                        title: 'Informasi Rekening',
                        text: 'Sangat Penting: Klik tombol "Edit Rekening" untuk memasukkan data Bank/E-Wallet agar admin mudah mencairkan dana Anda.'
                    },
                    {
                        id: 'tour-riwayat',
                        title: 'Riwayat Referral',
                        text: 'Cari dan telusuri riwayat pendaftaran serta pencairan komisi menggunakan filter dan navigasi halaman.'
                    }
                ];

                let currentStep = -1;
                const tourKey = 'hpii_tour_done_' + affId;

                function updateDialogUI() {
                    tTitle.innerText = tourSteps[currentStep].title;
                    tText.innerText = tourSteps[currentStep].text;
                    tProgress.innerText = (currentStep + 1) + '/' + tourSteps.length;

                    if (currentStep === 0) {
                        btnPrev.classList.add('hidden');
                        btnNext.innerHTML = 'Lanjut &rarr;';
                    } else if (currentStep === tourSteps.length - 1) {
                        btnPrev.classList.remove('hidden');
                        btnNext.innerHTML = 'Selesai ✓';
                        btnNext.classList.replace('bg-blue-600', 'bg-green-600');
                        btnNext.classList.replace('hover:bg-blue-700', 'hover:bg-green-700');
                        btnNext.classList.replace('shadow-blue-200', 'shadow-green-200');
                    } else {
                        btnPrev.classList.remove('hidden');
                        btnNext.innerHTML = 'Lanjut &rarr;';
                        btnNext.classList.replace('bg-green-600', 'bg-blue-600');
                        btnNext.classList.replace('hover:bg-green-700', 'hover:bg-blue-700');
                        btnNext.classList.replace('shadow-green-200', 'shadow-blue-200');
                    }
                }

                function addHighlight() {
                    const target = document.getElementById(tourSteps[currentStep].id);
                    if (target) {
                        target.classList.add('tour-highlight');
                        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                }

                function removeHighlight() {
                    if (currentStep >= 0 && currentStep < tourSteps.length) {
                        const target = document.getElementById(tourSteps[currentStep].id);
                        if (target) {
                            target.classList.remove('tour-highlight');
                        }
                    }
                }

                function endTour() {
                    removeHighlight();
                    overlay.classList.add('opacity-0');
                    dialog.classList.add('opacity-0', 'translate-y-8');

                    setTimeout(() => {
                        overlay.classList.add('hidden');
                        dialog.classList.add('hidden');
                    }, 500);

                    localStorage.setItem(tourKey, 'true');

                    btnNext.removeEventListener('click', nextStep);
                    btnPrev.removeEventListener('click', prevStep);
                    btnSkip.removeEventListener('click', endTour);
                }

                function nextStep() {
                    removeHighlight();
                    currentStep++;

                    if (currentStep >= tourSteps.length) {
                        endTour();
                        return;
                    }
                    updateDialogUI();
                    addHighlight();
                }

                function prevStep() {
                    if (currentStep > 0) {
                        removeHighlight();
                        currentStep--;
                        updateDialogUI();
                        addHighlight();
                    }
                }

                btnNext.addEventListener('click', nextStep);
                btnPrev.addEventListener('click', prevStep);
                btnSkip.addEventListener('click', endTour);

                overlay.classList.remove('hidden');
                dialog.classList.remove('hidden');
                setTimeout(() => {
                    overlay.classList.remove('opacity-0');
                    dialog.classList.remove('opacity-0', 'translate-y-8');
                }, 50);
                nextStep();
            };

            const tourKey = 'hpii_tour_done_' + affId;
            if (affId > 0 && !localStorage.getItem(tourKey)) {
                setTimeout(window.startTour, 1000);
            }
        });
    </script>
<?php endif; ?>

</body>
</html>
